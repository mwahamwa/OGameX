//! # Bot AI FFI (`tract-onnx`)
//!
//! Pure-Rust ONNX inference engine for OGameX Bot AI (v6..v8 72D, v9 168D, v10 184D, v10/v11 194D, v12 204D, v14 224D).
//! Loads `bot_brain.onnx` once per worker process (auto-reloading when path/mtime/size changes),
//! detects input feature dimension, output action dimension, and strategy dimension dynamically, and runs
//! lock-free C ABI predictions via cloned `Arc<TypedRunnableModel>`:
//! `float[72|168|184|194|204|224] -> macro_logits[48|52|55|57|60] + raid_score + batch_scale + strategy[4|6]`.

use std::ffi::CStr;
use std::fs;
use std::os::raw::c_char;
use std::panic::{catch_unwind, AssertUnwindSafe};
use std::path::Path;
use std::slice;
use std::sync::{Arc, Mutex, OnceLock};
use std::time::UNIX_EPOCH;
use tract_onnx::prelude::*;
use tract_onnx::tract_hir::infer::Factoid;
use tract_onnx::tract_hir::internal::DimLike;

pub const LEGACY_FEATURE_DIM: usize = 72;
pub const FEATURE_DIM: usize = 168;
pub const MACRO_ACTION_DIM: usize = 48;
pub const STRATEGY_DIM: usize = 4;
pub const ABI_VERSION: u32 = 4;

const SUPPORTED_FEATURE_DIMS: &[usize] = &[72, 168, 184, 194, 204, 224];
const SUPPORTED_ACTION_DIMS: &[usize] = &[48, 52, 55, 57, 60];
const SUPPORTED_STRATEGY_DIMS: &[usize] = &[4, 6];

type BrainPlan = Arc<TypedRunnableModel>;

struct LoadedBrain {
    model_path: String,
    mtime_secs: u64,
    file_size: u64,
    input_dim: usize,
    action_dim: usize,
    strategy_dim: usize,
    plan: BrainPlan,
}

static BRAIN_STATE: OnceLock<Mutex<Option<LoadedBrain>>> = OnceLock::new();

fn state_mutex() -> &'static Mutex<Option<LoadedBrain>> {
    BRAIN_STATE.get_or_init(|| Mutex::new(None))
}

fn lock_state() -> std::sync::MutexGuard<'static, Option<LoadedBrain>> {
    state_mutex().lock().unwrap_or_else(|poisoned| poisoned.into_inner())
}

fn is_supported_feature_dim(dim: usize) -> bool {
    SUPPORTED_FEATURE_DIMS.contains(&dim)
}

fn is_supported_action_dim(dim: usize) -> bool {
    SUPPORTED_ACTION_DIMS.contains(&dim)
}

fn is_supported_strategy_dim(dim: usize) -> bool {
    SUPPORTED_STRATEGY_DIMS.contains(&dim)
}

fn file_fingerprint(path: &Path) -> Option<(u64, u64)> {
    let meta = fs::metadata(path).ok()?;
    if !meta.is_file() {
        return None;
    }
    let mtime_secs = meta
        .modified()
        .ok()
        .and_then(|t| t.duration_since(UNIX_EPOCH).ok())
        .map(|d| d.as_secs())
        .unwrap_or(0);
    Some((mtime_secs, meta.len()))
}

fn load_model_plan(path: &Path) -> TractResult<(BrainPlan, usize, usize, usize)> {
    let raw = tract_onnx::onnx().model_for_path(path)?;
    let detected_in = raw
        .input_fact(0)
        .ok()
        .and_then(|f| {
            f.shape
                .dims()
                .nth(1)
                .and_then(|d| d.concretize().and_then(|v| v.to_usize().ok()))
        })
        .ok_or_else(|| TractError::msg("Unable to detect static input feature dimension from ONNX graph"))?;

    if !is_supported_feature_dim(detected_in) {
        return Err(TractError::msg(format!("Unsupported Bot AI ONNX input_dim={detected_in}")));
    }

    let typed = raw
        .with_input_fact(0, InferenceFact::dt_shape(f32::datum_type(), tvec!(1, detected_in)))?
        .into_optimized()?;

    let detected_act = typed
        .output_fact(0)
        .ok()
        .and_then(|f| f.shape.as_concrete().and_then(|dims| dims.get(1).copied()))
        .ok_or_else(|| TractError::msg("Unable to detect static macro output action dimension from ONNX graph"))?;

    if !is_supported_action_dim(detected_act) {
        return Err(TractError::msg(format!("Unsupported Bot AI ONNX action_dim={detected_act}")));
    }

    let detected_strat = typed
        .output_fact(3)
        .ok()
        .and_then(|f| f.shape.as_concrete().and_then(|dims| dims.get(1).copied()))
        .filter(|&d| is_supported_strategy_dim(d))
        .unwrap_or(STRATEGY_DIM);

    let runnable = typed.into_runnable()?;
    Ok((runnable, detected_in, detected_act, detected_strat))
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
    expected_action_dim: usize,
    strategy_len: usize,
) -> Result<(Vec<f32>, f32, f32, Vec<f32>), i32> {
    // Clone Arc<TypedRunnableModel> and release global mutex BEFORE executing ONNX forward pass.
    let (plan, input_dim, action_dim) = {
        let guard = lock_state();
        let Some(ref brain) = *guard else {
            return Err(-2);
        };
        (Arc::clone(&brain.plan), brain.input_dim, brain.action_dim)
    };

    if expected_action_dim != action_dim {
        return Err(-1);
    }

    let effective_slice = if input_slice.len() == input_dim {
        input_slice
    } else if input_dim == LEGACY_FEATURE_DIM && input_slice.len() >= LEGACY_FEATURE_DIM {
        // Safe backward compatibility: wider caller invoking a legacy 72D ONNX model uses base 72D features.
        &input_slice[..LEGACY_FEATURE_DIM]
    } else {
        return Err(-1);
    };

    let input_tensor = match Tensor::from_shape(&[1, input_dim], effective_slice) {
        Ok(t) => t,
        Err(_) => return Err(-3),
    };

    let outputs: TVec<TValue> = match plan.run(tvec!(input_tensor.into())) {
        Ok(o) => o,
        Err(_) => return Err(-3),
    };

    let Some(macro_tensor) = outputs.first() else {
        return Err(-3);
    };
    let Ok(macro_view) = macro_tensor.to_plain_array_view::<f32>() else {
        return Err(-3);
    };
    if macro_view.len() != action_dim {
        return Err(-3);
    }
    let macro_logits: Vec<f32> = macro_view
        .iter()
        .copied()
        .map(|v| if v.is_finite() { v } else { 0.0 })
        .collect();

    let raid_val = read_scalar_output(&outputs, 1, -1.0, 1.0, 0.0);
    let batch_scale = read_scalar_output(&outputs, 2, 0.0, 1.0, 0.5);

    let mut strategy = vec![0.5_f32; strategy_len];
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
    strategy_len: usize,
) -> Result<(f32, f32, Vec<f32>), i32> {
    let (macro_logits, raid_val, batch_scale, strategy) =
        run_inference_raw(input_slice, output_macro.len(), strategy_len)?;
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
    i32::from(lock_state().is_some())
}

/// Returns the loaded model's expected input feature dimension (`72`, `168`, `184`, or `194`), or `0` if none loaded.
#[no_mangle]
pub extern "C" fn bot_ai_input_dim() -> usize {
    lock_state().as_ref().map(|b| b.input_dim).unwrap_or(0)
}

/// Returns the loaded model's macro output action dimension (`48`, `52`, `55`, `57`, or `60`), or `0` if none loaded.
#[no_mangle]
pub extern "C" fn bot_ai_action_dim() -> usize {
    lock_state().as_ref().map(|b| b.action_dim).unwrap_or(0)
}

/// Returns the loaded model's strategy output dimension (`4` or `6`), or `0` if none loaded.
#[no_mangle]
pub extern "C" fn bot_ai_strategy_dim() -> usize {
    lock_state().as_ref().map(|b| b.strategy_dim).unwrap_or(0)
}

/// Initializes (or reloads if path, mtime, or file size changed) the cached ONNX model in worker memory.
///
/// Returns `0` on success, `-1` for invalid arguments, `-2` if model file is missing,
/// `-3` if loading/optimizing the ONNX graph fails or dims are unsupported, `-99` on unexpected panic.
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

        let path = Path::new(path_str);
        let Some((mtime_secs, file_size)) = file_fingerprint(path) else {
            return -2;
        };

        {
            let guard = lock_state();
            if let Some(ref existing) = *guard {
                if existing.model_path == path_str
                    && existing.mtime_secs == mtime_secs
                    && existing.file_size == file_size
                {
                    return 0;
                }
            }
        }

        // Compile/optimize ONNX outside the mutex so concurrent inference workers stay unblocked.
        match load_model_plan(path) {
            Ok((plan, input_dim, action_dim, strategy_dim)) => {
                let mut guard = lock_state();
                *guard = Some(LoadedBrain {
                    model_path: path_str.to_string(),
                    mtime_secs,
                    file_size,
                    input_dim,
                    action_dim,
                    strategy_dim,
                    plan,
                });
                0
            }
            Err(_) => -3,
        }
    }))
    .unwrap_or(-99)
}

/// Runs full Bot AI v4 forward inference writing softmax probabilities over `macro_len` actions.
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
            || !is_supported_feature_dim(features_len)
            || !is_supported_action_dim(macro_len)
            || !is_supported_strategy_dim(strategy_len)
        {
            return -1;
        }

        let input_slice = unsafe { slice::from_raw_parts(features, features_len) };
        let output_macro = unsafe { slice::from_raw_parts_mut(out_macro, macro_len) };
        let output_strategy = unsafe { slice::from_raw_parts_mut(out_strategy, strategy_len) };

        match run_inference_v4(input_slice, output_macro, strategy_len) {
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

/// Runs Bot AI v5 forward inference writing raw `out_macro_logits[macro_len]`
/// (`48`, `52`, or `55` depending on the loaded ONNX graph).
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
            || !is_supported_feature_dim(features_len)
            || !is_supported_action_dim(macro_len)
            || !is_supported_strategy_dim(strategy_len)
        {
            return -1;
        }

        let input_slice = unsafe { slice::from_raw_parts(features, features_len) };
        let output_logits = unsafe { slice::from_raw_parts_mut(out_macro_logits, macro_len) };
        let output_strategy = unsafe { slice::from_raw_parts_mut(out_strategy, strategy_len) };

        match run_inference_raw(input_slice, macro_len, strategy_len) {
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

/// Backward-compatible wrapper writing `macro_probs[macro_len]` and `raid_score`.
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
            || !is_supported_feature_dim(features_len)
            || !is_supported_action_dim(macro_len)
        {
            return -1;
        }

        let input_slice = unsafe { slice::from_raw_parts(features, features_len) };
        let output_macro = unsafe { slice::from_raw_parts_mut(out_macro, macro_len) };

        match run_inference_v4(input_slice, output_macro, STRATEGY_DIM) {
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
        assert_eq!(ABI_VERSION, 4);
        assert_eq!(bot_ai_init(std::ptr::null()), -1);

        for dim in [72, 168, 184, 194, 204, 224] {
            assert!(is_supported_feature_dim(dim));
        }
        assert!(!is_supported_feature_dim(64));
        assert!(!is_supported_feature_dim(100));

        for act in [48, 52, 55, 57, 60] {
            assert!(is_supported_action_dim(act));
        }
        assert!(!is_supported_action_dim(47));
        assert!(!is_supported_action_dim(61));
        assert!(is_supported_strategy_dim(4));
        assert!(is_supported_strategy_dim(6));
        assert!(!is_supported_strategy_dim(2));

        let missing = CString::new("/tmp/definitely_missing_ogamex_bot_brain.onnx").unwrap();
        assert_eq!(bot_ai_init(missing.as_ptr()), -2);

        let features = [0.0_f32; FEATURE_DIM];
        let mut macro_out = [0.0_f32; MACRO_ACTION_DIM];
        let mut raid_out = 0.0_f32;
        let mut batch_out = 0.0_f32;
        let mut strat_out = [0.0_f32; STRATEGY_DIM];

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

    #[test]
    fn test_load_live_onnx_detects_dims_and_rejects_mismatched_action_len() {
        let model_path = Path::new("../../Modules/Bots/resources/models/bot_brain.onnx");
        if !model_path.is_file() {
            return;
        }
        let c_path = CString::new(model_path.to_str().unwrap()).unwrap();
        assert_eq!(bot_ai_init(c_path.as_ptr()), 0);
        assert_eq!(bot_ai_is_loaded(), 1);
        let in_dim = bot_ai_input_dim();
        let act_dim = bot_ai_action_dim();
        let strat_dim = bot_ai_strategy_dim();
        assert!(is_supported_feature_dim(in_dim));
        assert!(is_supported_action_dim(act_dim));
        assert!(is_supported_strategy_dim(strat_dim));

        let feats = vec![0.0_f32; in_dim];
        let bad_act_dim = if act_dim == 48 { 55 } else { 48 };
        let mut bad_macro = vec![0.0_f32; bad_act_dim];
        let mut raid = 0.0_f32;
        let mut batch = 0.0_f32;
        let mut strat = vec![0.0_f32; strat_dim];
        // Requesting mismatched action len must fail cleanly with -1
        assert_eq!(
            bot_ai_predict_v5(
                feats.as_ptr(),
                in_dim,
                bad_macro.as_mut_ptr(),
                bad_act_dim,
                &mut raid,
                &mut batch,
                strat.as_mut_ptr(),
                strat_dim,
            ),
            -1
        );
    }
}
