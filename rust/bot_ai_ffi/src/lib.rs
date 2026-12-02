//! # Bot AI FFI (`tract-onnx`)
//!
//! Pure-Rust ONNX inference engine for OGameX Bot AI v6.
//! Loads `bot_brain.onnx` once per worker process via `OnceLock` and runs
//! zero-allocation-return C ABI predictions:
//! `float[72] -> macro_probs[48] + raid_score + batch_scale + strategy[4]`.

use std::ffi::CStr;
use std::os::raw::c_char;
use std::panic::{catch_unwind, AssertUnwindSafe};
use std::path::Path;
use std::slice;
use std::sync::{Arc, Mutex, OnceLock};
use tract_onnx::prelude::*;

pub const FEATURE_DIM: usize = 72;
pub const MACRO_ACTION_DIM: usize = 48;
pub const STRATEGY_DIM: usize = 4;
pub const ABI_VERSION: u32 = 2;

type BrainPlan = Arc<TypedRunnableModel>;

struct LoadedBrain {
    model_path: String,
    plan: BrainPlan,
}

static BRAIN_STATE: OnceLock<Mutex<Option<LoadedBrain>>> = OnceLock::new();

fn state_mutex() -> &'static Mutex<Option<LoadedBrain>> {
    BRAIN_STATE.get_or_init(|| Mutex::new(None))
}

fn load_model_plan(path: &Path) -> TractResult<BrainPlan> {
    let model = tract_onnx::onnx()
        .model_for_path(path)?
        .with_input_fact(0, InferenceFact::dt_shape(f32::datum_type(), tvec!(1, FEATURE_DIM)))?
        .into_optimized()?
        .into_runnable()?;
    Ok(model)
}

fn softmax_into(logits: &[f32], out: &mut [f32]) {
    if logits.is_empty() || out.len() != logits.len() {
        return;
    }
    let max_val = logits
        .iter()
        .copied()
        .filter(|v| v.is_finite())
        .fold(f32::NEG_INFINITY, f32::max);

    if !max_val.is_finite() {
        let uniform = 1.0 / (out.len() as f32);
        out.fill(uniform);
        return;
    }

    let mut sum = 0.0_f32;
    for (i, &v) in logits.iter().enumerate() {
        let exp_v = if v.is_finite() { (v - max_val).exp() } else { 0.0 };
        out[i] = exp_v;
        sum += exp_v;
    }

    if sum > 0.0 && sum.is_finite() {
        for v in out.iter_mut() {
            *v /= sum;
        }
    } else {
        let uniform = 1.0 / (out.len() as f32);
        out.fill(uniform);
    }
}

fn read_scalar_output(outputs: &[TValue], idx: usize, min_v: f32, max_v: f32, default_v: f32) -> f32 {
    if let Some(tensor) = outputs.get(idx) {
        if let Ok(view) = tensor.to_plain_array_view::<f32>() {
            if let Some(v) = view.iter().next().copied() {
                if v.is_finite() {
                    return v.clamp(min_v, max_v);
                }
            }
        }
    }
    default_v
}

fn run_inference_raw(
    input_slice: &[f32],
) -> Result<(Vec<f32>, f32, f32, [f32; STRATEGY_DIM]), i32> {
    let guard = match state_mutex().lock() {
        Ok(g) => g,
        Err(_) => return Err(-3),
    };

    let Some(ref brain) = *guard else {
        return Err(-2);
    };

    let input_tensor = match Tensor::from_shape(&[1, FEATURE_DIM], input_slice) {
        Ok(t) => t,
        Err(_) => return Err(-3),
    };

    let outputs: TVec<TValue> = match brain.plan.run(tvec!(input_tensor.into())) {
        Ok(o) => o,
        Err(_) => return Err(-3),
    };

    let Some(macro_tensor) = outputs.first() else {
        return Err(-3);
    };
    let Ok(macro_view) = macro_tensor.to_plain_array_view::<f32>() else {
        return Err(-3);
    };
    let macro_logits: Vec<f32> = macro_view
        .iter()
        .copied()
        .take(MACRO_ACTION_DIM)
        .map(|v| if v.is_finite() { v.clamp(-50.0, 50.0) } else { 0.0 })
        .collect();
    if macro_logits.len() < MACRO_ACTION_DIM {
        return Err(-3);
    }

    let raid_val = read_scalar_output(&outputs, 1, -1.0, 1.0, 0.0);
    let batch_scale = read_scalar_output(&outputs, 2, 0.0, 1.0, 0.5);

    let mut strategy = [0.5_f32; STRATEGY_DIM];
    if let Some(strat_tensor) = outputs.get(3) {
        if let Ok(view) = strat_tensor.to_plain_array_view::<f32>() {
            for (dst, val) in strategy.iter_mut().zip(view.iter().copied()) {
                if val.is_finite() {
                    *dst = val.clamp(0.0, 1.0);
                }
            }
        }
    }

    Ok((macro_logits, raid_val, batch_scale, strategy))
}

fn run_inference_v4(
    input_slice: &[f32],
    output_macro: &mut [f32],
) -> Result<(f32, f32, [f32; STRATEGY_DIM]), i32> {
    let (macro_logits, raid_val, batch_scale, strategy) = run_inference_raw(input_slice)?;
    softmax_into(&macro_logits, output_macro);
    Ok((raid_val, batch_scale, strategy))
}

/// Returns the C ABI version implemented by `libbot_ai_ffi.so`.
#[no_mangle]
pub extern "C" fn bot_ai_abi_version() -> u32 {
    ABI_VERSION
}

/// Returns `1` if an ONNX model is currently loaded in worker memory, `0` otherwise.
#[no_mangle]
pub extern "C" fn bot_ai_is_loaded() -> i32 {
    match state_mutex().lock() {
        Ok(guard) => i32::from(guard.is_some()),
        Err(_) => 0,
    }
}

/// Initializes (or reloads if path changed) the cached ONNX model in worker memory.
///
/// Returns `0` on success, `-1` for invalid arguments, `-2` if model file is missing,
/// `-3` if loading/optimizing the ONNX graph fails, `-99` on unexpected panic.
#[no_mangle]
pub extern "C" fn bot_ai_init(model_path: *const c_char) -> i32 {
    catch_unwind(AssertUnwindSafe(|| {
        if model_path.is_null() {
            return -1;
        }
        let path_str = match unsafe { CStr::from_ptr(model_path) }.to_str() {
            Ok(s) if !s.is_empty() => s,
            _ => return -1,
        };

        let mut guard = match state_mutex().lock() {
            Ok(g) => g,
            Err(_) => return -3,
        };

        if let Some(ref existing) = *guard {
            if existing.model_path == path_str {
                return 0;
            }
        }

        let path = Path::new(path_str);
        if !path.is_file() {
            return -2;
        }

        match load_model_plan(path) {
            Ok(plan) => {
                *guard = Some(LoadedBrain {
                    model_path: path_str.to_string(),
                    plan,
                });
                0
            }
            Err(_) => -3,
        }
    }))
    .unwrap_or(-99)
}

/// Runs full Bot AI v4 forward inference on a 64-float empire + planet + raid state vector.
///
/// Writes:
/// - `out_macro[48]`: softmax probabilities over the 48 granular OGame actions
/// - `out_raid_score`: scalar target attractiveness in `[-1.0, 1.0]`
/// - `out_batch_scale`: unit batch sizing scalar in `[0.0, 1.0]`
/// - `out_strategy[4]`: `[expedition_appetite, merchant_urgency, colonize_priority, fleet_aggression]` in `[0.0, 1.0]`
///
/// Returns `0` on success, `-1` for invalid pointers/dimensions, `-2` if model not loaded,
/// `-3` on runtime execution error, `-99` on unexpected panic.
#[no_mangle]
pub extern "C" fn bot_ai_predict_v4(
    features: *const f32,
    features_len: usize,
    out_macro: *mut f32,
    macro_len: usize,
    out_raid_score: *mut f32,
    out_batch_scale: *mut f32,
    out_strategy: *mut f32,
    strategy_len: usize,
) -> i32 {
    catch_unwind(AssertUnwindSafe(|| {
        if features.is_null()
            || out_macro.is_null()
            || out_raid_score.is_null()
            || out_batch_scale.is_null()
            || out_strategy.is_null()
            || features_len != FEATURE_DIM
            || macro_len != MACRO_ACTION_DIM
            || strategy_len != STRATEGY_DIM
        {
            return -1;
        }

        let input_slice = unsafe { slice::from_raw_parts(features, features_len) };
        let output_macro = unsafe { slice::from_raw_parts_mut(out_macro, macro_len) };
        let output_strategy = unsafe { slice::from_raw_parts_mut(out_strategy, strategy_len) };

        match run_inference_v4(input_slice, output_macro) {
            Ok((raid_val, batch_scale, strategy)) => {
                unsafe {
                    *out_raid_score = raid_val;
                    *out_batch_scale = batch_scale;
                }
                output_strategy.copy_from_slice(&strategy);
                0
            }
            Err(code) => code,
        }
    }))
    .unwrap_or(-99)
}

/// Runs Bot AI v5 forward inference writing raw unmasked `out_macro_logits[48]`
/// so PHP computes exact `masked_softmax` solely over legal actions.
#[no_mangle]
pub extern "C" fn bot_ai_predict_v5(
    features: *const f32,
    features_len: usize,
    out_macro_logits: *mut f32,
    macro_len: usize,
    out_raid_score: *mut f32,
    out_batch_scale: *mut f32,
    out_strategy: *mut f32,
    strategy_len: usize,
) -> i32 {
    catch_unwind(AssertUnwindSafe(|| {
        if features.is_null()
            || out_macro_logits.is_null()
            || out_raid_score.is_null()
            || out_batch_scale.is_null()
            || out_strategy.is_null()
            || features_len != FEATURE_DIM
            || macro_len != MACRO_ACTION_DIM
            || strategy_len != STRATEGY_DIM
        {
            return -1;
        }

        let input_slice = unsafe { slice::from_raw_parts(features, features_len) };
        let output_logits = unsafe { slice::from_raw_parts_mut(out_macro_logits, macro_len) };
        let output_strategy = unsafe { slice::from_raw_parts_mut(out_strategy, strategy_len) };

        match run_inference_raw(input_slice) {
            Ok((logits, raid_val, batch_scale, strategy)) => {
                output_logits.copy_from_slice(&logits);
                unsafe {
                    *out_raid_score = raid_val;
                    *out_batch_scale = batch_scale;
                }
                output_strategy.copy_from_slice(&strategy);
                0
            }
            Err(code) => code,
        }
    }))
    .unwrap_or(-99)
}

/// Backward-compatible wrapper writing `macro_probs[48]` and `raid_score`.
#[no_mangle]
pub extern "C" fn bot_ai_predict(
    features: *const f32,
    features_len: usize,
    out_macro: *mut f32,
    macro_len: usize,
    out_raid_score: *mut f32,
) -> i32 {
    catch_unwind(AssertUnwindSafe(|| {
        if features.is_null()
            || out_macro.is_null()
            || out_raid_score.is_null()
            || features_len != FEATURE_DIM
            || macro_len != MACRO_ACTION_DIM
        {
            return -1;
        }

        let input_slice = unsafe { slice::from_raw_parts(features, features_len) };
        let output_macro = unsafe { slice::from_raw_parts_mut(out_macro, macro_len) };

        match run_inference_v4(input_slice, output_macro) {
            Ok((raid_val, _, _)) => {
                unsafe {
                    *out_raid_score = raid_val;
                }
                0
            }
            Err(code) => code,
        }
    }))
    .unwrap_or(-99)
}

#[cfg(test)]
mod tests {
    use super::*;
    use std::ffi::CString;

    #[test]
    fn test_abi_and_invalid_inputs() {
        assert_eq!(bot_ai_abi_version(), ABI_VERSION);
        assert_eq!(ABI_VERSION, 2);
        assert_eq!(bot_ai_init(std::ptr::null()), -1);

        let missing = CString::new("/tmp/definitely_missing_ogamex_bot_brain.onnx").unwrap();
        assert_eq!(bot_ai_init(missing.as_ptr()), -2);

        let features = [0.0_f32; FEATURE_DIM];
        let mut macro_out = [0.0_f32; MACRO_ACTION_DIM];
        let mut raid_out = 0.0_f32;
        let mut batch_out = 0.0_f32;
        let mut strat_out = [0.0_f32; STRATEGY_DIM];

        // Wrong dimensions return -1 for both legacy and v4 entrypoints
        assert_eq!(
            bot_ai_predict(features.as_ptr(), 10, macro_out.as_mut_ptr(), MACRO_ACTION_DIM, &mut raid_out),
            -1
        );
        assert_eq!(
            bot_ai_predict(features.as_ptr(), FEATURE_DIM, macro_out.as_mut_ptr(), 16, &mut raid_out),
            -1
        );
        assert_eq!(
            bot_ai_predict_v4(
                features.as_ptr(),
                32,
                macro_out.as_mut_ptr(),
                MACRO_ACTION_DIM,
                &mut raid_out,
                &mut batch_out,
                strat_out.as_mut_ptr(),
                STRATEGY_DIM,
            ),
            -1
        );
        assert_eq!(
            bot_ai_predict_v4(
                features.as_ptr(),
                FEATURE_DIM,
                macro_out.as_mut_ptr(),
                MACRO_ACTION_DIM,
                &mut raid_out,
                &mut batch_out,
                strat_out.as_mut_ptr(),
                2,
            ),
            -1
        );
        assert_eq!(
            bot_ai_predict_v5(
                features.as_ptr(),
                32,
                macro_out.as_mut_ptr(),
                MACRO_ACTION_DIM,
                &mut raid_out,
                &mut batch_out,
                strat_out.as_mut_ptr(),
                STRATEGY_DIM,
            ),
            -1
        );
    }

    #[test]
    fn test_softmax_numerical_stability() {
        let logits = [1000.0_f32, 1001.0, 999.0, -50.0];
        let mut probs = [0.0_f32; 4];
        softmax_into(&logits, &mut probs);
        let sum: f32 = probs.iter().sum();
        assert!((sum - 1.0).abs() < 1e-5);
        assert!(probs[1] > probs[0] && probs[0] > probs[2]);
    }
}
