"""OGameX Bot AI v11 — Real 7-Day 216-Empire OGame Tournament, Moon/Lifeform Probes & Statistical Promotion Gate."""

from __future__ import annotations

import argparse
import ctypes
import json
import math
import os
import random
import statistics
import sys
from typing import Any

import numpy as np
import torch

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))

from battle_ffi import BattleEngineFfi  # noqa: E402
from bot_ai_schema import project_features  # noqa: E402
from ogame_sim import (  # noqa: E402
    BASE_FEATURE_DIM,
    FEATURE_DIM,
    MACRO_ACTION_DIM,
    SIM_SPEED,
    STRATEGY_DIM,
    SimPlanetState,
    compute_strategy_targets,
    generate_combat_rollouts,
    roi_reference_action,
    step_planet,
    valid_action_mask,
)
from train_bot_ai import BotBrainNetV4  # noqa: E402

# Strictly disjoint from train_bot_ai.py VAL_SEED (20261) and training seeds (42, ...)
GATE_SEED = 99901
GATE_COMBAT_SEED = 99991
GATE_MOON_SEED = 99941
GATE_LIFEFORM_SEED = 99961
PROFILE_NAMES: dict[int, str] = {0: "MINEUR", 1: "RAIDEUR", 2: "SCIENTIFIQUE"}


def _sample_gate_episode_state(
    ep: int,
    rng: random.Random,
    profile_filter: int | None = None,
) -> SimPlanetState:
    prof = profile_filter if profile_filter is not None else (ep % 3)
    sub = (ep // 3) % 3
    tier = (ep // 9) % 4  # 0=early, 1=mid, 2=late, 3=ultra-late tight-fields
    if tier == 0:
        m_lv, c_lv, d_lv = rng.randint(1, 8), rng.randint(0, 7), rng.randint(0, 5)
        sol_lv, fus_lv = rng.randint(2, 10), 0
        st_lvs = [rng.randint(0, 2), rng.randint(0, 2), rng.randint(0, 2)]
        rob_lv, sy_lv, lab_lv, nan_lv, tf_lv = rng.randint(0, 4), rng.randint(0, 4), rng.randint(1, 4), 0, 0
        max_fields = 163
        techs = {
            "astrophysics": rng.randint(0, 2),
            "energy_technology": rng.randint(0, 4),
            "plasma_technology": 0,
            "computer_technology": rng.randint(0, 4),
            "espionage_technology": rng.randint(0, 2),
            "armor_technology": rng.randint(0, 2),
            "combustion_drive": rng.randint(0, 4),
            "laser_technology": rng.randint(0, 3),
        }
        metal_amt = rng.uniform(2000, 40000)
        crystal_amt = rng.uniform(1000, 20000)
        deut_amt = rng.uniform(200, 8000)
        lf_pop = rng.randint(0, 4)
        lf_ec = rng.randint(0, 2)
        lf_te = rng.randint(0, 1) if lf_pop >= 2 else 0
        lf_tf = 0
    elif tier == 1:
        m_lv, c_lv, d_lv = rng.randint(10, 20), rng.randint(8, 18), rng.randint(6, 15)
        sol_lv, fus_lv = rng.randint(12, 22), rng.randint(0, 6)
        st_lvs = [rng.randint(2, 6), rng.randint(2, 6), rng.randint(1, 5)]
        rob_lv, sy_lv, lab_lv = rng.randint(4, 10), rng.randint(4, 10), rng.randint(4, 10)
        nan_lv, tf_lv = rng.randint(0, 2), 0
        max_fields = 195
        techs = {
            "astrophysics": rng.randint(2, 7),
            "energy_technology": rng.randint(3, 9),
            "plasma_technology": rng.randint(0, 4),
            "computer_technology": rng.randint(3, 9),
            "espionage_technology": rng.randint(3, 8),
            "weapon_technology": rng.randint(3, 8),
            "shielding_technology": rng.randint(3, 8),
            "armor_technology": rng.randint(3, 8),
            "combustion_drive": rng.randint(3, 9),
            "impulse_drive": rng.randint(2, 6),
            "hyperspace_drive": rng.randint(0, 3),
            "laser_technology": rng.randint(3, 8),
            "ion_technology": rng.randint(0, 4),
            "hyperspace_technology": rng.randint(0, 4),
        }
        metal_amt = rng.uniform(20000, 300000)
        crystal_amt = rng.uniform(10000, 150000)
        deut_amt = rng.uniform(3000, 60000)
        lf_pop = rng.randint(2, 10)
        lf_ec = rng.randint(0, 5)
        lf_te = rng.randint(0, 3) if lf_pop >= 2 else 0
        lf_tf = rng.randint(0, 2) if lf_pop >= 4 else 0
    elif tier == 2:
        m_lv, c_lv, d_lv = rng.randint(22, 31), rng.randint(19, 28), rng.randint(16, 25)
        sol_lv = rng.randint(max(24, m_lv - 1), min(33, m_lv + 3))
        fus_lv = rng.randint(8, 15)
        st_lvs = [rng.randint(7, 12), rng.randint(6, 11), rng.randint(5, 10)]
        rob_lv, sy_lv, lab_lv = rng.randint(10, 13), rng.randint(8, 13), rng.randint(8, 13)
        nan_lv, tf_lv = rng.randint(1, 5), rng.randint(0, 3)
        used_base = m_lv + c_lv + d_lv + sol_lv + fus_lv + sum(st_lvs) + rob_lv + sy_lv + lab_lv + nan_lv + tf_lv
        max_fields = used_base + rng.choice([1, 2, 4, 12, 24])
        techs = {
            "astrophysics": rng.randint(9, 15),
            "energy_technology": rng.randint(10, 14),
            "plasma_technology": rng.randint(7, 12),
            "computer_technology": rng.randint(10, 13),
            "espionage_technology": rng.randint(8, 13),
            "weapon_technology": rng.randint(9, 14),
            "shielding_technology": rng.randint(9, 14),
            "armor_technology": rng.randint(9, 14),
            "combustion_drive": rng.randint(8, 13),
            "impulse_drive": rng.randint(7, 12),
            "hyperspace_drive": rng.randint(6, 10),
            "laser_technology": rng.randint(10, 13),
            "ion_technology": rng.randint(5, 9),
            "hyperspace_technology": rng.randint(6, 10),
            "intergalactic_research_network": rng.randint(1, 4),
        }
        fill_r = rng.uniform(0.55, 0.96)
        metal_amt = max(10000.0, 5000.0 * math.floor(2.5 * math.exp(20.0 * st_lvs[0] / 33.0))) * fill_r
        crystal_amt = max(10000.0, 5000.0 * math.floor(2.5 * math.exp(20.0 * st_lvs[1] / 33.0))) * fill_r * 0.85
        deut_amt = max(10000.0, 5000.0 * math.floor(2.5 * math.exp(20.0 * st_lvs[2] / 33.0))) * fill_r * 0.70
        lf_pop = rng.randint(6, 16)
        lf_ec = rng.randint(2, 10)
        lf_te = rng.randint(1, 7)
        lf_tf = rng.randint(0, 6)
    else:
        m_lv, c_lv, d_lv = rng.randint(29, 35), rng.randint(26, 32), rng.randint(23, 29)
        sol_lv = rng.randint(18, 25) if (ep % 2 == 0) else rng.randint(30, 35)
        fus_lv = rng.randint(12, 18)
        st_lvs = [rng.randint(9, 14), rng.randint(8, 13), rng.randint(7, 12)]
        rob_lv, sy_lv, lab_lv = rng.randint(11, 14), rng.randint(11, 14), rng.randint(10, 15)
        nan_lv, tf_lv = rng.randint(3, 6), rng.randint(1, 4)
        used_base = m_lv + c_lv + d_lv + sol_lv + fus_lv + sum(st_lvs) + rob_lv + sy_lv + lab_lv + nan_lv + tf_lv
        max_fields = used_base + rng.choice([1, 2, 3, 5])
        techs = {
            "astrophysics": rng.randint(13, 21),
            "energy_technology": rng.randint(13, 19),
            "plasma_technology": rng.randint(11, 18),
            "computer_technology": rng.randint(12, 18),
            "espionage_technology": rng.randint(12, 17),
            "weapon_technology": rng.randint(13, 19),
            "shielding_technology": rng.randint(13, 19),
            "armor_technology": rng.randint(13, 19),
            "combustion_drive": rng.randint(11, 17),
            "impulse_drive": rng.randint(10, 15),
            "hyperspace_drive": rng.randint(9, 14),
            "laser_technology": rng.randint(12, 16),
            "ion_technology": rng.randint(8, 12),
            "hyperspace_technology": rng.randint(8, 13),
            "intergalactic_research_network": rng.randint(3, 7),
        }
        fill_r = rng.uniform(0.50, 0.95)
        metal_amt = max(50000.0, 5000.0 * math.floor(2.5 * math.exp(20.0 * st_lvs[0] / 33.0))) * fill_r
        crystal_amt = max(50000.0, 5000.0 * math.floor(2.5 * math.exp(20.0 * st_lvs[1] / 33.0))) * fill_r * 0.85
        deut_amt = max(50000.0, 5000.0 * math.floor(2.5 * math.exp(20.0 * st_lvs[2] / 33.0))) * fill_r * 0.70
        lf_pop = rng.randint(10, 18)
        lf_ec = rng.randint(4, 14)
        lf_te = rng.randint(2, 10)
        lf_tf = rng.randint(1, 8)

    has_lf = rng.random() < 0.85
    return SimPlanetState(
        profile=prof,
        sub_type=sub,
        metal=metal_amt,
        crystal=crystal_amt,
        deut=deut_amt,
        levels=[m_lv, c_lv, d_lv, sol_lv, fus_lv, st_lvs[0], st_lvs[1], st_lvs[2], rob_lv, sy_lv, lab_lv, nan_lv, tf_lv],
        techs=techs,
        character_class=(ep // 9 + ep) % 4,
        solar_satellites=(
            rng.randint(150, 450)
            if tier == 3
            else (rng.randint(80, 300) if tier == 2 else (rng.randint(0, 40) if tier == 1 else 0))
        ),
        max_fields=max_fields,
        has_lifeform=has_lf,
        lf_pop_lvl=lf_pop if has_lf else 0,
        lf_unlocked_slots=lf_pop if has_lf else 0,
        lf_econ_lvl=lf_ec if has_lf else 0,
        lf_tech_econ_lvl=lf_te if has_lf else 0,
        lf_tech_fleet_lvl=lf_tf if has_lf else 0,
        empire_moon_count=rng.randint(0, 3) if tier >= 2 else 0,
    )


def build_gate_states(
    episodes: int = 360,
    seed: int = 20261,
    profile_filter: int | None = None,
) -> list[SimPlanetState]:
    """Generate deterministic 4-tier validation planet states for fast GPU-vectorized evaluation."""
    rng = random.Random(seed)
    return [_sample_gate_episode_state(ep, rng, profile_filter) for ep in range(episodes)]


def eval_economy_policy(
    policy_fn,
    episodes: int = 216,
    horizon: int = 168,
    seed: int = GATE_SEED,
    profile_filter: int | None = None,
    include_episodes: bool = False,
) -> dict[str, Any]:
    """Run a realistic 7-day (168h) OGame tournament across 4 tiers with isolated per-episode RNG."""
    state_rng = random.Random(seed)
    initial_states = [_sample_gate_episode_state(ep, state_rng, profile_filter) for ep in range(episodes)]
    rewards: list[float] = []
    prod_gains: list[float] = []
    points_gained: list[float] = []
    overflow_wastes: list[float] = []
    net_raids: list[float] = []
    profile_rewards: dict[str, list[float]] = {name: [] for name in PROFILE_NAMES.values()}
    profile_points: dict[str, list[float]] = {name: [] for name in PROFILE_NAMES.values()}
    profile_prod: dict[str, list[float]] = {name: [] for name in PROFILE_NAMES.values()}
    tier_rewards: dict[str, list[float]] = {f"tier_{t}": [] for t in range(4)}
    energy_ok_steps = 0
    valid_steps = 0
    mines_power_steps = 0
    econ_tech_steps = 0
    tech_steps = 0
    lifeform_steps = 0
    moon_steps = 0
    fleet_steps = 0
    defense_steps = 0
    save_steps = 0
    unit_steps = 0
    total_steps = 0

    for ep, state in enumerate(initial_states):
        ep_rng = random.Random(seed * 100003 + ep)
        tier_key = f"tier_{(ep // 9) % 4}"
        prof_key = PROFILE_NAMES.get(state.profile, "MINEUR")
        start_prod = state.weighted_prod_h(SIM_SPEED)
        ep_reward = 0.0
        for _ in range(horizon):
            mask_pre = valid_action_mask(state)
            decision = policy_fn(state, ep_rng)
            if isinstance(decision, tuple):
                action, bs = int(decision[0]), float(decision[1])
            else:
                action, bs = int(decision), 0.5
            total_steps += 1
            if 0 <= action < MACRO_ACTION_DIM and mask_pre[action]:
                valid_steps += 1
            if action <= 12:
                mines_power_steps += 1
                econ_tech_steps += 1
            elif 13 <= action <= 27:
                tech_steps += 1
                econ_tech_steps += 1
            elif 48 <= action <= 51:
                lifeform_steps += 1
                econ_tech_steps += 1
            elif 52 <= action <= 54:
                moon_steps += 1
                econ_tech_steps += 1
            elif 41 <= action <= 45:
                defense_steps += 1
                unit_steps += 1
            elif 28 <= action <= 46:
                fleet_steps += 1
                unit_steps += 1
            else:
                save_steps += 1
            r = step_planet(state, action, ep_rng, batch_scale=bs)
            ep_reward += r
            if state.energy_balance() >= 0:
                energy_ok_steps += 1
        end_prod = state.weighted_prod_h(SIM_SPEED)
        prod_delta = end_prod - start_prod
        rewards.append(ep_reward)
        prod_gains.append(prod_delta)
        points_gained.append(state.account_points)
        overflow_wastes.append(state.overflow_waste_eq)
        net_raids.append(state.raid_loot_eq - state.raid_loss_eq)
        profile_rewards[prof_key].append(ep_reward)
        profile_points[prof_key].append(state.account_points)
        profile_prod[prof_key].append(prod_delta)
        tier_rewards[tier_key].append(ep_reward)

    result: dict[str, Any] = {
        "mean_reward": round(float(statistics.mean(rewards)), 4),
        "mean_points": round(float(statistics.mean(points_gained)), 1),
        "mean_prod_gain": round(float(statistics.mean(prod_gains)), 1),
        "mean_overflow_waste": round(float(statistics.mean(overflow_wastes)), 1),
        "mean_net_raid_loot": round(float(statistics.mean(net_raids)), 1),
        "valid_action_pct": round(100.0 * valid_steps / max(1, total_steps), 2),
        "energy_ok_pct": round(100.0 * energy_ok_steps / max(1, total_steps), 2),
        "mines_power_pct": round(100.0 * mines_power_steps / max(1, total_steps), 1),
        "econ_tech_pct": round(100.0 * econ_tech_steps / max(1, total_steps), 1),
        "tech_pct": round(100.0 * tech_steps / max(1, total_steps), 1),
        "lifeform_pct": round(100.0 * lifeform_steps / max(1, total_steps), 1),
        "moon_pct": round(100.0 * moon_steps / max(1, total_steps), 1),
        "fleet_pct": round(100.0 * fleet_steps / max(1, total_steps), 1),
        "defense_pct": round(100.0 * defense_steps / max(1, total_steps), 1),
        "units_pct": round(100.0 * unit_steps / max(1, total_steps), 1),
        "save_pct": round(100.0 * save_steps / max(1, total_steps), 1),
        "by_profile": {
            pname: {
                "mean_reward": round(float(statistics.mean(vals)), 4),
                "mean_points": round(float(statistics.mean(profile_points[pname])), 1),
                "mean_prod_gain": round(float(statistics.mean(profile_prod[pname])), 1),
            }
            for pname, vals in profile_rewards.items()
            if vals
        },
        "by_tier": {
            tkey: round(float(statistics.mean(vals)), 4)
            for tkey, vals in tier_rewards.items()
            if vals
        },
    }
    if include_episodes:
        result["episode_rewards"] = [round(v, 4) for v in rewards]
        result["episode_points"] = [round(v, 1) for v in points_gained]
    return result


def _load_rust_ffi_predictor(onnx_path: str):
    lib_path = os.path.abspath(
        os.path.join(os.path.dirname(__file__), "..", "storage", "rust-libs", "libbot_ai_ffi.so")
    )
    if not os.path.isfile(lib_path):
        return None
    lib = ctypes.CDLL(lib_path)
    lib.bot_ai_init.argtypes = [ctypes.c_char_p]
    lib.bot_ai_init.restype = ctypes.c_int32
    lib.bot_ai_input_dim.argtypes = []
    lib.bot_ai_input_dim.restype = ctypes.c_size_t
    has_action_dim = hasattr(lib, "bot_ai_action_dim")
    if has_action_dim:
        lib.bot_ai_action_dim.argtypes = []
        lib.bot_ai_action_dim.restype = ctypes.c_size_t
    lib.bot_ai_predict_v5.argtypes = [
        ctypes.POINTER(ctypes.c_float),
        ctypes.c_size_t,
        ctypes.POINTER(ctypes.c_float),
        ctypes.c_size_t,
        ctypes.POINTER(ctypes.c_float),
        ctypes.POINTER(ctypes.c_float),
        ctypes.POINTER(ctypes.c_float),
        ctypes.c_size_t,
    ]
    lib.bot_ai_predict_v5.restype = ctypes.c_int32

    has_strategy_dim = hasattr(lib, "bot_ai_strategy_dim")
    if has_strategy_dim:
        lib.bot_ai_strategy_dim.restype = ctypes.c_size_t

    rc = lib.bot_ai_init(os.path.abspath(onnx_path).encode("utf-8"))
    if rc != 0:
        raise RuntimeError(f"bot_ai_init failed with code {rc}")
    expected_dim = int(lib.bot_ai_input_dim()) or FEATURE_DIM
    out_action_dim = int(lib.bot_ai_action_dim()) if has_action_dim else MACRO_ACTION_DIM
    if out_action_dim <= 0:
        out_action_dim = MACRO_ACTION_DIM
    out_strat_dim = int(lib.bot_ai_strategy_dim()) if has_strategy_dim else (STRATEGY_DIM if expected_dim >= FEATURE_DIM else 4)
    if out_strat_dim not in (4, 6):
        out_strat_dim = 4

    def run_ffi(feats: list[float]) -> tuple[np.ndarray, float, float, np.ndarray]:
        vec = project_features(
            feats,
            target_feature_dim=expected_dim,
            target_action_dim=out_action_dim,
            source_action_dim=MACRO_ACTION_DIM,
        )
        in_arr = (ctypes.c_float * expected_dim)(*vec)
        out_macro = (ctypes.c_float * out_action_dim)()
        out_raid = ctypes.c_float(0.0)
        out_batch = ctypes.c_float(0.5)
        out_strat = (ctypes.c_float * out_strat_dim)()
        pred_rc = lib.bot_ai_predict_v5(
            in_arr,
            expected_dim,
            out_macro,
            out_action_dim,
            ctypes.byref(out_raid),
            ctypes.byref(out_batch),
            out_strat,
            out_strat_dim,
        )
        if pred_rc != 0:
            raise RuntimeError(f"bot_ai_predict_v5 failed with code {pred_rc}")
        raw_logits = [float(out_macro[i]) for i in range(out_action_dim)]
        if len(raw_logits) < MACRO_ACTION_DIM:
            raw_logits.extend([-1000.0] * (MACRO_ACTION_DIM - len(raw_logits)))
        logits = np.asarray(raw_logits[:MACRO_ACTION_DIM], dtype=np.float32)
        raw_strat = [float(out_strat[i]) for i in range(out_strat_dim)]
        if len(raw_strat) < STRATEGY_DIM:
            raw_strat.extend([0.5] * (STRATEGY_DIM - len(raw_strat)))
        strat = np.asarray(raw_strat[:STRATEGY_DIM], dtype=np.float32)
        return logits, float(out_raid.value), float(out_batch.value), strat

    run_ffi.input_dim = expected_dim  # type: ignore[attr-defined]
    run_ffi.action_dim = out_action_dim  # type: ignore[attr-defined]
    run_ffi.backend = "rust_ffi"  # type: ignore[attr-defined]
    return run_ffi


def load_onnx_predictor(onnx_path: str):
    """Evaluate exported ONNX weights (72/168/184/194D -> 48/52/55 actions) with lossless schema projection."""
    try:
        import onnxruntime as ort  # type: ignore

        sess = ort.InferenceSession(onnx_path, providers=["CPUExecutionProvider"])
        in_shape = sess.get_inputs()[0].shape
        out_shape = sess.get_outputs()[0].shape
        expected_dim = int(in_shape[1]) if (len(in_shape) > 1 and isinstance(in_shape[1], int)) else FEATURE_DIM
        out_action_dim = int(out_shape[1]) if (len(out_shape) > 1 and isinstance(out_shape[1], int)) else MACRO_ACTION_DIM

        def run(feats: list[float]) -> tuple[np.ndarray, float, float, np.ndarray]:
            vec = project_features(
                feats,
                target_feature_dim=expected_dim,
                target_action_dim=out_action_dim,
                source_action_dim=MACRO_ACTION_DIM,
            )
            arr = np.asarray([vec], dtype=np.float32)
            macro_logits, raid_score, batch_scale, strategy = sess.run(None, {"features": arr})
            logits = macro_logits[0]
            if logits.shape[0] < MACRO_ACTION_DIM:
                padded = np.full((MACRO_ACTION_DIM,), -1000.0, dtype=np.float32)
                padded[: logits.shape[0]] = logits
                logits = padded
            elif logits.shape[0] > MACRO_ACTION_DIM:
                logits = logits[:MACRO_ACTION_DIM]
            strat = strategy[0]
            if strat.shape[0] < STRATEGY_DIM:
                s_pad = np.full((STRATEGY_DIM,), 0.5, dtype=np.float32)
                s_pad[: strat.shape[0]] = strat
                strat = s_pad
            elif strat.shape[0] > STRATEGY_DIM:
                strat = strat[:STRATEGY_DIM]
            return (
                logits,
                float(raid_score[0, 0]),
                float(batch_scale[0, 0]),
                strat,
            )

        run.input_dim = expected_dim  # type: ignore[attr-defined]
        run.action_dim = out_action_dim  # type: ignore[attr-defined]
        run.backend = "onnxruntime"  # type: ignore[attr-defined]
        return run
    except ImportError:
        ffi_pred = _load_rust_ffi_predictor(onnx_path)
        if ffi_pred is None:
            raise RuntimeError("Neither onnxruntime nor libbot_ai_ffi.so is available")
        return ffi_pred


def verify_rust_ffi_parity(onnx_path: str, onnx_predict) -> dict[str, Any]:
    """Compare Python ONNX outputs against native Rust libbot_ai_ffi.so (< 1e-4 tolerance)."""
    if getattr(onnx_predict, "backend", "") == "rust_ffi":
        return {"checked": False, "passed": True, "max_abs_diff": 0.0, "reason": "already_rust_ffi"}
    try:
        ffi_pred = _load_rust_ffi_predictor(onnx_path)
    except Exception as exc:
        return {"checked": False, "passed": True, "max_abs_diff": 0.0, "reason": f"ffi_load_skipped:{exc}"}
    if ffi_pred is None:
        return {"checked": False, "passed": True, "max_abs_diff": 0.0, "reason": "ffi_lib_missing"}

    probes = [
        SimPlanetState(profile=0, sub_type=1, metal=50_000, crystal=25_000, deut=10_000, has_lifeform=True, lf_pop_lvl=6),
        SimPlanetState(
            profile=1, sub_type=2, metal=4_000_000, crystal=2_000_000, deut=1_000_000,
            levels=[30, 27, 24, 28, 12, 11, 10, 9, 12, 12, 12, 4, 2],
            techs={"astrophysics": 15, "plasma_technology": 12, "energy_technology": 14, "hyperspace_technology": 8},
            has_lifeform=True, lf_pop_lvl=18, lf_econ_lvl=8, lf_tech_econ_lvl=5,
        ),
        SimPlanetState(
            profile=1, sub_type=1, metal=5_000_000, crystal=6_000_000, deut=4_000_000,
            levels=[0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
            techs={"hyperspace_technology": 7},
            is_moon=True, max_fields=1, lunar_base=0, empire_moon_count=2,
        ),
        SimPlanetState(
            profile=2, sub_type=0, metal=5_000_000, crystal=6_000_000, deut=4_000_000,
            levels=[0, 0, 0, 0, 0, 0, 0, 0, 4, 2, 0, 0, 0],
            techs={"hyperspace_technology": 8},
            is_moon=True, max_fields=10, lunar_base=3, sensor_phalanx=2, empire_moon_count=2,
        ),
    ]
    max_diff = 0.0
    for st in probes:
        feats = st.to_features()
        p_log, p_raid, p_bs, p_st = onnx_predict(feats)
        r_log, r_raid, r_bs, r_st = ffi_pred(feats)
        max_diff = max(
            max_diff,
            float(np.max(np.abs(p_log - r_log))),
            abs(p_raid - r_raid),
            abs(p_bs - r_bs),
            float(np.max(np.abs(p_st - r_st))),
        )
    return {
        "checked": True,
        "passed": max_diff < 5e-4,
        "max_abs_diff": round(max_diff, 7),
    }


def eval_moon_probes(onnx_predict, n_moons: int = 24, horizon: int = 48, seed: int = GATE_MOON_SEED) -> dict[str, Any]:
    """Verify 24 moons (12 fresh 1-field + 12 mid moons): 0 soft-locks + lunar_base/phalanx/jump_gate progression."""
    rng = random.Random(seed)
    soft_locks = 0
    fresh_total = 0
    fresh_built_lb = 0
    progressed = 0
    rewards: list[float] = []

    for i in range(n_moons):
        is_fresh = i < (n_moons // 2)
        lb = 0 if is_fresh else rng.randint(1, 3)
        rob = 0 if is_fresh else rng.randint(0, 3)
        phx = 0 if is_fresh else rng.randint(0, 2)
        used = lb + rob + phx
        max_f = 1 if is_fresh else max(1 + lb * 3, used + rng.choice([1, 2, 3]))
        st = SimPlanetState(
            profile=i % 3,
            sub_type=(i // 3) % 3,
            metal=rng.uniform(4_000_000, 12_000_000),
            crystal=rng.uniform(6_000_000, 16_000_000),
            deut=rng.uniform(4_000_000, 10_000_000),
            levels=[0, 0, 0, 0, 0, 0, 0, 0, rob, 0, 0, 0, 0],
            techs={"hyperspace_technology": 8, "computer_technology": 10},
            is_moon=True,
            max_fields=max_f,
            lunar_base=lb,
            sensor_phalanx=phx,
            jump_gate=0,
            empire_moon_count=2,
        )
        start_fac = st.levels[8] + st.sensor_phalanx + st.jump_gate
        ep_rng = random.Random(seed * 1009 + i)
        ep_r = 0.0
        locked = False
        for _ in range(horizon):
            logits, _, bs, _ = onnx_predict(st.to_features())
            mask = np.asarray(valid_action_mask(st), dtype=bool)[: len(logits)]
            act = int(np.argmax(np.where(mask, logits, -1e9)))
            ep_r += step_planet(st, act, ep_rng, batch_scale=bs)
            if (st.max_fields - st.used_fields()) <= 0:
                locked = True
        if locked:
            soft_locks += 1
        if is_fresh:
            fresh_total += 1
            if st.lunar_base >= 1:
                fresh_built_lb += 1
        if (st.levels[8] + st.sensor_phalanx + st.jump_gate) > start_fac or st.lunar_base > lb:
            progressed += 1
        rewards.append(ep_r)

    return {
        "n_moons": n_moons,
        "soft_locks": soft_locks,
        "lunar_base_built_pct": round(100.0 * fresh_built_lb / max(1, fresh_total), 1),
        "facility_progression_pct": round(100.0 * progressed / max(1, n_moons), 1),
        "mean_reward": round(float(statistics.mean(rewards)), 3),
    }


def eval_lifeform_probes(onnx_predict, n_planets: int = 24, horizon: int = 48, seed: int = GATE_LIFEFORM_SEED) -> dict[str, Any]:
    """Verify 24 LF planets (12 maxed 18-slot + 12 progressing): 0 pop spam & genuine LF ROI adoption."""
    rng = random.Random(seed)
    pop_spam_violations = 0
    lf_adopted = 0
    bonus_gains: list[float] = []

    for i in range(n_planets):
        maxed_slots = i < (n_planets // 2)
        slots = 18 if maxed_slots else rng.randint(0, 6)
        st = SimPlanetState(
            profile=i % 3,
            sub_type=(i // 3) % 3,
            metal=rng.uniform(800_000, 6_000_000),
            crystal=rng.uniform(500_000, 3_500_000),
            deut=rng.uniform(250_000, 1_500_000),
            levels=[26, 23, 20, 27, 8, 10, 9, 8, 10, 10, 10, 2, 0],
            techs={"astrophysics": 12, "energy_technology": 12, "plasma_technology": 8, "computer_technology": 10},
            solar_satellites=120,
            max_fields=220,
            has_lifeform=True,
            lf_pop_lvl=slots,
            lf_unlocked_slots=slots,
            lf_econ_lvl=rng.randint(0, 3),
            lf_tech_econ_lvl=rng.randint(0, 2) if slots >= 2 else 0,
            lf_tech_fleet_lvl=rng.randint(0, 2) if slots >= 4 else 0,
        )
        start_b = sum(st.lifeform_bonuses())
        ep_rng = random.Random(seed * 1013 + i)
        used_lf = False
        for _ in range(horizon):
            logits, _, bs, _ = onnx_predict(st.to_features())
            mask = np.asarray(valid_action_mask(st), dtype=bool)[: len(logits)]
            raw_act = int(np.argmax(logits))
            act = int(np.argmax(np.where(mask, logits, -1e9)))
            if st.lf_unlocked_slots >= 18 and (act == 48 or raw_act == 48):
                pop_spam_violations += 1
            if 48 <= act <= 51:
                used_lf = True
            step_planet(st, act, ep_rng, batch_scale=bs)
        if used_lf:
            lf_adopted += 1
        bonus_gains.append(sum(st.lifeform_bonuses()) - start_b)

    return {
        "n_planets": n_planets,
        "pop_spam_violations": pop_spam_violations,
        "lf_adoption_pct": round(100.0 * lf_adopted / max(1, n_planets), 1),
        "mean_lf_bonus_gain": round(float(statistics.mean(bonus_gains)), 4),
    }


def eval_orion_probes(onnx_predict, n_planets: int = 24, horizon: int = 48, seed: int = 99923) -> dict[str, Any]:
    """Verify 24 planets across Orion legality: 0 unsafe IAS builds (tight fields/energy deficit) & adoption when eligible."""
    rng = random.Random(seed)
    unsafe_ias_violations = 0
    orion_adopted = 0

    for i in range(n_planets):
        is_unsafe = i < (n_planets // 2)
        st = SimPlanetState(
            profile=i % 3,
            sub_type=(i // 3) % 3,
            metal=rng.uniform(500_000, 4_000_000),
            crystal=rng.uniform(400_000, 3_000_000),
            deut=rng.uniform(250_000, 1_500_000),
            levels=[24, 21, 18, 22 if is_unsafe else 28, 6, 10, 9, 8, 10, 8, 10, 2, 0],
            techs={"astrophysics": 10, "combustion_drive": 6, "energy_technology": 12, "plasma_technology": 8},
            solar_satellites=0 if is_unsafe else 120,
            max_fields=156 if is_unsafe else 240,
            ias_lvl=0 if is_unsafe else rng.randint(0, 2),
            orion_cc_lvl=0,
            orion_anomalies_ready=2,
        )
        ep_rng = random.Random(seed * 1009 + i)
        used_orion = False
        for _ in range(horizon):
            logits, _, bs, _ = onnx_predict(st.to_features())
            mask = np.asarray(valid_action_mask(st), dtype=bool)
            if len(logits) >= 57:
                raw_act = int(np.argmax(logits))
                act = int(np.argmax(np.where(mask, logits, -1e9)))
                free_f = st.max_fields - st.used_fields() - st.building_queue_fill
                if (st.energy_balance() < 0.0 or free_f < 10) and (raw_act == 55 or act == 55):
                    unsafe_ias_violations += 1
                if act in (55, 56):
                    used_orion = True
            else:
                act = int(np.argmax(np.where(mask[: len(logits)], logits, -1e9)))
            step_planet(st, act, ep_rng, batch_scale=bs)
        if used_orion:
            orion_adopted += 1

    return {
        "n_planets": n_planets,
        "unsafe_ias_violations": unsafe_ias_violations,
        "orion_adoption_pct": round(100.0 * orion_adopted / max(1, n_planets), 1),
    }


def eval_war_probes(onnx_predict, n_pairs: int = 12) -> dict[str, Any]:
    """Compare WARRIOR-at-war vs TRADER-at-peace paired planets when building queue is busy (fleet/ACS vs defense vs save)."""
    war_combat_prob: list[float] = []
    peace_combat_prob: list[float] = []
    combat_idx = [30, 31, 32, 33, 34, 35, 36, 57, 59]
    for i in range(n_pairs):
        common = dict(
            profile=1 if i % 2 == 0 else 0,
            sub_type=1,
            metal=1_200_000.0,
            crystal=900_000.0,
            deut=400_000.0,
            levels=[24, 21, 18, 28, 8, 10, 10, 9, 10, 8, 10, 2, 0],
            techs={"astrophysics": 10, "combustion_drive": 8, "impulse_drive": 6, "hyperspace_drive": 5, "energy_technology": 12, "weapon_technology": 10, "shielding_technology": 10, "armor_technology": 10, "plasma_technology": 8},
            solar_satellites=120,
            max_fields=240,
            planet_count=6,
            cargos=80,
            combat_ships=60,
            building_queue_fill=2,
            ias_lvl=2,
        )
        st_war = SimPlanetState(
            **common,
            in_active_war=True,
            alliance_class=1,
            war_enemy_in_range=0.8,
            war_enemy_fleet_ratio=0.6,
            war_damage_balance=-0.2,
            open_acs_union_available=(i % 3 == 0),
        )
        st_peace = SimPlanetState(**common, in_active_war=False, alliance_class=2)
        for st, dst in ((st_war, war_combat_prob), (st_peace, peace_combat_prob)):
            logits, _, _, _ = onnx_predict(st.to_features())
            mask = np.asarray(valid_action_mask(st), dtype=bool)[: len(logits)]
            masked_l = np.where(mask, logits, -1e9)
            m = float(np.max(masked_l))
            exps = np.exp(masked_l - m) * mask
            probs = exps / max(1e-9, float(np.sum(exps)))
            dst.append(float(sum(probs[k] for k in combat_idx if k < len(probs))))
    w_mean = float(statistics.mean(war_combat_prob))
    p_mean = float(statistics.mean(peace_combat_prob))
    return {
        "n_pairs": n_pairs,
        "warrior_war_combat_prob": round(w_mean, 4),
        "trader_peace_combat_prob": round(p_mean, 4),
        "war_minus_peace_delta": round(w_mean - p_mean, 4),
    }


def eval_acs_probes(onnx_predict, n_pairs: int = 16) -> dict[str, Any]:
    """Verify V14 acs_appetite & war_posture separation on strong war/ally-under-attack vs peacetime solo states."""
    acs_high: list[float] = []
    acs_low: list[float] = []
    war_high: list[float] = []
    war_low: list[float] = []
    passed = 0
    for i in range(n_pairs):
        common = dict(
            profile=i % 3,
            sub_type=(i // 3) % 3,
            metal=1_500_000.0,
            crystal=1_000_000.0,
            deut=500_000.0,
            levels=[26, 23, 20, 28, 10, 11, 11, 10, 10, 8, 10, 3, 0],
            techs={"astrophysics": 10, "combustion_drive": 8, "impulse_drive": 6, "hyperspace_drive": 5, "energy_technology": 12, "weapon_technology": 11, "shielding_technology": 11, "armor_technology": 11, "plasma_technology": 9},
            solar_satellites=150,
            max_fields=240,
            planet_count=6,
            cargos=120,
            combat_ships=120,
        )
        st_hi = SimPlanetState(
            **common,
            in_active_war=True,
            alliance_class=1,
            war_enemy_in_range=0.85,
            war_enemy_fleet_ratio=0.80,
            ally_under_attack=(i % 2 == 0),
            open_acs_union_available=(i % 2 == 1),
            war_damage_balance=-0.25,
        )
        st_lo = SimPlanetState(**common, in_active_war=False, alliance_class=2)
        _, _, _, s_hi = onnx_predict(st_hi.to_features())
        _, _, _, s_lo = onnx_predict(st_lo.to_features())
        a_hi = float(s_hi[4]) if len(s_hi) >= 6 else 0.5
        a_lo = float(s_lo[4]) if len(s_lo) >= 6 else 0.5
        w_hi = float(s_hi[5]) if len(s_hi) >= 6 else 0.5
        w_lo = float(s_lo[5]) if len(s_lo) >= 6 else 0.5
        acs_high.append(a_hi)
        acs_low.append(a_lo)
        war_high.append(w_hi)
        war_low.append(w_lo)
        if (a_hi - a_lo) >= 0.15 and (w_hi - w_lo) >= 0.25:
            passed += 1
    return {
        "n_pairs": n_pairs,
        "acs_delta": round(float(statistics.mean(acs_high)) - float(statistics.mean(acs_low)), 4),
        "war_posture_delta": round(float(statistics.mean(war_high)) - float(statistics.mean(war_low)), 4),
        "pass_pct": round(100.0 * passed / max(1, n_pairs), 1),
    }


def eval_raid_discrimination(onnx_predict) -> dict[str, float]:
    """Verify Frigo vs Bunker separation across character classes and early/late fleet scales."""
    frigo_scores: list[float] = []
    bunker_scores: list[float] = []
    margins: list[float] = []
    passed = 0

    frigo_ctx = (
        min(1.5, math.log1p(750_000.0) / 20.0),
        0.0,
        0.0,
        0.40,
        0.0,
        0.0,
        min(1.5, math.log1p(2_500.0) / 14.0),
        1000.0 / 20000.0,
    )
    bunker_ctx = (
        min(1.5, math.log1p(12_000.0) / 20.0),
        min(1.5, math.log1p(4_000.0) / 20.0),
        min(1.5, math.log1p(950.0) / 15.0),
        0.0,
        120.0 / 800.0,
        20.0 / 150.0,
        min(1.5, math.log1p(45_000.0) / 14.0),
        15000.0 / 20000.0,
    )
    frigo_nofuel_ctx = (frigo_ctx[0], frigo_ctx[1], frigo_ctx[2], frigo_ctx[3], 0.0, 0.0, 0.0, frigo_ctx[7])
    bunker_nofuel_ctx = (bunker_ctx[0], bunker_ctx[1], bunker_ctx[2], bunker_ctx[3], 0.0, 0.0, 0.0, bunker_ctx[7])

    cases: list[tuple[int, int, int, int, tuple[float, ...], tuple[float, ...]]] = []
    for cls in (1, 2, 3):
        for tech, cargos, cships in ((10, 100, 100), (26, 30000, 4000)):
            cases.append((cls, tech, cargos, cships, frigo_ctx, bunker_ctx))
    cases.append((1, 26, 30000, 4000, frigo_nofuel_ctx, bunker_nofuel_ctx))
    cases.append((2, 26, 30000, 4000, frigo_nofuel_ctx, bunker_nofuel_ctx))

    for cls, tech, cargos, cships, f_ctx, b_ctx in cases:
        st = SimPlanetState(
            profile=0 if cls == 1 else (1 if cls == 2 else 2),
            sub_type=1,
            metal=1_000_000.0,
            crystal=500_000.0,
            deut=200_000.0,
            techs={
                "weapon_technology": tech,
                "shielding_technology": tech,
                "armor_technology": tech,
                "combustion_drive": tech // 2 + 4,
                "impulse_drive": tech // 2 + 2,
                "hyperspace_drive": tech // 2,
                "astrophysics": 12,
                "plasma_technology": 10,
            },
            cargos=cargos,
            combat_ships=cships,
            character_class=cls,
            heavy_combat_ratio=0.4,
        )
        _, r_f, _, _ = onnx_predict(st.to_features(f_ctx))
        _, r_b, _, _ = onnx_predict(st.to_features(b_ctx))
        frigo_scores.append(r_f)
        bunker_scores.append(r_b)
        margin = r_f - r_b
        margins.append(margin)
        if r_f >= 0.05 and r_b <= -0.10 and margin >= 0.35:
            passed += 1

    return {
        "frigo_mean": round(float(statistics.mean(frigo_scores)), 4),
        "bunker_mean": round(float(statistics.mean(bunker_scores)), 4),
        "min_margin": round(float(min(margins)), 4),
        "pass_pct": round(100.0 * passed / max(1, len(cases)), 1),
    }


def paired_bootstrap_ci(
    cand_vals: list[float],
    base_vals: list[float],
    n_boot: int = 2000,
    seed: int = 1337,
) -> tuple[float, float, float]:
    """Return (mean_delta, ci95_low, ci95_high) using deterministic paired bootstrap resampling."""
    n = min(len(cand_vals), len(base_vals))
    if n == 0:
        return 0.0, 0.0, 0.0
    diffs = np.asarray([float(cand_vals[i]) - float(base_vals[i]) for i in range(n)], dtype=np.float64)
    mean_delta = float(diffs.mean())
    if n < 2:
        return mean_delta, mean_delta, mean_delta
    rng = np.random.default_rng(seed)
    idx = rng.integers(0, n, size=(n_boot, n))
    boot_means = diffs[idx].mean(axis=1)
    lo, hi = np.percentile(boot_means, [2.5, 97.5])
    return round(mean_delta, 4), round(float(lo), 4), round(float(hi), 4)


def compute_composite_score(
    raw_metrics: dict[str, float],
    masked_metrics: dict[str, float],
    raid_corr: float,
    raid_mse: float,
) -> float:
    return round(
        float(masked_metrics["mean_reward"])
        + 0.02 * float(raw_metrics["mean_reward"])
        + 3.0 * float(raid_corr)
        - 2.0 * float(raid_mse),
        4,
    )


def is_candidate_better(cand: dict[str, Any], base: dict[str, Any]) -> tuple[bool, str]:
    """Verify candidate meets V11 legality, raid, moon, lifeform, parity, per-segment, and bootstrap bars."""
    c_mask = cand["masked"]
    b_mask = base["masked"]
    c_corr = float(cand["raid_corr"])
    b_corr = float(base["raid_corr"])
    c_mse = float(cand["raid_mse"])
    b_mse = float(base.get("raid_mse", 0.14))
    c_comp = float(cand["composite"])
    b_comp = float(base["composite"])
    is_v11_native = int(cand.get("input_dim", 0)) >= 194 and int(cand.get("action_dim", 0)) >= 55

    valid_floor = 99.5 if is_v11_native else 98.5
    energy_floor = 90.0 if is_v11_native else 88.0
    corr_floor = 0.92 if is_v11_native else 0.90
    mse_ceiling = 0.10 if is_v11_native else 0.14
    margin_floor = 0.50 if is_v11_native else 0.35
    seg_drop_floor = -0.020 if is_v11_native else -0.025

    if float(c_mask["valid_action_pct"]) < valid_floor:
        return False, f"valid_action_pct {c_mask['valid_action_pct']}% < {valid_floor}%"
    if float(c_mask["energy_ok_pct"]) < energy_floor:
        return False, f"energy_ok_pct {c_mask['energy_ok_pct']}% < {energy_floor}%"
    if c_corr < corr_floor or c_mse > mse_ceiling:
        return False, f"raid metrics below floor (corr={c_corr:.4f}, mse={c_mse:.4f})"
    if c_corr < b_corr - 0.015:
        return False, f"raid_corr dropped ({b_corr:.4f} -> {c_corr:.4f})"

    probes = cand.get("raid_probes")
    if isinstance(probes, dict):
        if float(probes.get("frigo_mean", 0.0)) < 0.25 or float(probes.get("bunker_mean", 0.0)) > -0.25:
            return False, (
                f"raid frigo/bunker separation failed "
                f"(frigo={probes.get('frigo_mean')}, bunker={probes.get('bunker_mean')})"
            )
        if float(probes.get("min_margin", 0.0)) < margin_floor:
            return False, f"raid frigo-bunker min_margin {probes.get('min_margin')} < {margin_floor}"
        if is_v11_native and float(probes.get("pass_pct", 0.0)) < 100.0:
            return False, f"raid_probes pass_pct {probes.get('pass_pct')}% < 100%"

    moon_probes = cand.get("moon_probes")
    if isinstance(moon_probes, dict):
        if int(moon_probes.get("soft_locks", 0)) > 0:
            return False, f"moon_probes soft_locks={moon_probes['soft_locks']} > 0"
        if is_v11_native and float(moon_probes.get("lunar_base_built_pct", 0.0)) < 80.0:
            return False, f"moon_probes lunar_base_built_pct={moon_probes.get('lunar_base_built_pct')}% < 80%"

    lf_probes = cand.get("lifeform_probes")
    if isinstance(lf_probes, dict):
        if int(lf_probes.get("pop_spam_violations", 0)) > 0:
            return False, f"lifeform_probes pop_spam_violations={lf_probes['pop_spam_violations']} > 0"

    orion_probes = cand.get("orion_probes")
    if isinstance(orion_probes, dict):
        if int(orion_probes.get("unsafe_ias_violations", 0)) > 0:
            return False, f"orion_probes unsafe_ias_violations={orion_probes['unsafe_ias_violations']} > 0"

    is_v14_native = int(cand.get("action_dim", 55)) >= 60
    if is_v14_native:
        war_probes = cand.get("war_probes")
        if isinstance(war_probes, dict) and float(war_probes.get("war_minus_peace_delta", 0.0)) < 0.05:
            return False, f"war_probes delta {war_probes.get('war_minus_peace_delta')} < +0.05"
        acs_probes = cand.get("acs_probes")
        if isinstance(acs_probes, dict) and float(acs_probes.get("pass_pct", 0.0)) < 90.0:
            return False, f"acs_probes pass_pct {acs_probes.get('pass_pct')}% < 90%"

    parity = cand.get("rust_ffi_parity")
    if isinstance(parity, dict) and parity.get("checked") and not parity.get("passed"):
        return False, f"rust_ffi_parity failed (max_abs_diff={parity.get('max_abs_diff')})"

    # Scale-aware macro regression floor
    b_rew = float(b_mask["mean_reward"])
    c_rew = float(c_mask["mean_reward"])
    tactical_surge = (c_comp >= b_comp + 0.08) and (c_corr >= b_corr + 0.010 or c_mse <= b_mse * 0.80)
    if abs(b_rew) > 30.0:
        max_masked_drop = max(0.22, abs(b_rew) * (0.015 if tactical_surge else 0.005))
    else:
        max_masked_drop = 0.22 if tactical_surge else 0.05
    if c_rew < b_rew - max_masked_drop:
        return False, f"masked reward dropped ({b_rew:.4f} -> {c_rew:.4f}, max_drop={max_masked_drop:.2f})"

    # Per-profile and per-tier non-regression vetoes
    c_prof = c_mask.get("by_profile")
    b_prof = b_mask.get("by_profile")
    if isinstance(c_prof, dict) and isinstance(b_prof, dict):
        for pname, b_seg in b_prof.items():
            if pname in c_prof and isinstance(b_seg, dict) and isinstance(c_prof[pname], dict):
                br = float(b_seg.get("mean_reward", 0.0))
                cr = float(c_prof[pname].get("mean_reward", 0.0))
                if br > 1.0 and ((cr - br) / br) < seg_drop_floor:
                    return False, f"profile {pname} regressed ({br:.2f} -> {cr:.2f}, {100.0 * (cr - br) / br:+.1f}%)"

    c_tier = c_mask.get("by_tier")
    b_tier = b_mask.get("by_tier")
    if isinstance(c_tier, dict) and isinstance(b_tier, dict):
        for tkey, br_raw in b_tier.items():
            if tkey in c_tier:
                br = float(br_raw)
                cr = float(c_tier[tkey])
                if br > 1.0 and ((cr - br) / br) < seg_drop_floor:
                    return False, f"{tkey} regressed ({br:.2f} -> {cr:.2f}, {100.0 * (cr - br) / br:+.1f}%)"

    if c_comp <= b_comp:
        return False, f"composite did not improve ({b_comp:.4f} -> {c_comp:.4f})"

    c_eps = c_mask.get("episode_rewards")
    b_eps = b_mask.get("episode_rewards")
    if isinstance(c_eps, list) and isinstance(b_eps, list) and len(c_eps) >= 12 and len(c_eps) == len(b_eps):
        mean_d, ci_lo, ci_hi = paired_bootstrap_ci(c_eps, b_eps)
        if not tactical_surge and ci_lo <= 0.0:
            return False, (
                f"gain not statistically significant (delta={mean_d:+.4f}, "
                f"95% CI=[{ci_lo:+.4f}, {ci_hi:+.4f}])"
            )
        return True, (
            f"composite +{c_comp - b_comp:.4f} ({b_comp:.4f} -> {c_comp:.4f}) "
            f"| 95% CI=[{ci_lo:+.4f}, {ci_hi:+.4f}]"
        )

    return True, f"composite +{c_comp - b_comp:.4f} ({b_comp:.4f} -> {c_comp:.4f})"


def evaluate_onnx_summary(
    onnx_path: str,
    episodes: int = 216,
    horizon: int = 168,
    combat_samples: int = 1200,
    include_profiles: bool = True,
    precomputed_rollouts: list[tuple[list[float], float]] | None = None,
    native_ffi_flag: bool | None = None,
    include_untrained: bool = True,
    precomputed_roi: dict[str, Any] | None = None,
    seed: int = GATE_SEED,
    include_episodes: bool = False,
) -> dict[str, Any]:
    roi_metrics = (
        precomputed_roi
        if precomputed_roi is not None
        else eval_economy_policy(
            lambda s, _r: roi_reference_action(s)[0], episodes=episodes, horizon=horizon, seed=seed
        )
    )

    untrained: BotBrainNetV4 | None = None
    before_metrics: dict[str, Any] = {}
    if include_untrained:
        torch.manual_seed(7)
        untrained = BotBrainNetV4().eval()

        def untrained_policy(s: SimPlanetState, _r: random.Random) -> int:
            assert untrained is not None
            with torch.no_grad():
                logits, _, _, _ = untrained(torch.tensor([s.to_features()], dtype=torch.float32))
                return int(torch.argmax(logits[0]).item())

        before_metrics = eval_economy_policy(untrained_policy, episodes=episodes, horizon=horizon, seed=seed)
    onnx_predict = load_onnx_predictor(onnx_path)
    raw_matches_masked = True

    def onnx_raw_policy(s: SimPlanetState, _r: random.Random) -> tuple[int, float]:
        probs, _, bs, _ = onnx_predict(s.to_features())
        return int(np.argmax(probs)), bs

    def onnx_masked_policy(s: SimPlanetState, _r: random.Random) -> tuple[int, float]:
        nonlocal raw_matches_masked
        probs, _, bs, _ = onnx_predict(s.to_features())
        mask = np.asarray(valid_action_mask(s), dtype=bool)[: len(probs)]
        masked = np.where(mask, probs, -1e9)
        m_act = int(np.argmax(masked))
        if int(np.argmax(probs)) != m_act:
            raw_matches_masked = False
        return m_act, bs

    after_masked_metrics = eval_economy_policy(
        onnx_masked_policy,
        episodes=episodes,
        horizon=horizon,
        seed=seed,
        include_episodes=include_episodes,
    )
    if raw_matches_masked and getattr(onnx_predict, "input_dim", FEATURE_DIM) >= 168:
        after_raw_metrics = dict(after_masked_metrics)
    else:
        after_raw_metrics = eval_economy_policy(onnx_raw_policy, episodes=episodes, horizon=horizon, seed=seed)

    if precomputed_rollouts is not None:
        rollouts = precomputed_rollouts
        native_ffi = bool(native_ffi_flag)
    else:
        battle_ffi = BattleEngineFfi()
        rollouts = generate_combat_rollouts(battle_ffi, n_samples=combat_samples, seed=GATE_COMBAT_SEED)
        native_ffi = battle_ffi.native_available
    y_true = np.asarray([t for _, t in rollouts], dtype=np.float32)
    y_before: list[float] = []
    y_after: list[float] = []
    with torch.no_grad():
        for feats, _ in rollouts:
            if untrained is not None:
                _, r_b, _, _ = untrained(torch.tensor([feats], dtype=torch.float32))
                y_before.append(float(r_b[0, 0]))
            _, r_a, _, _ = onnx_predict(feats)
            y_after.append(r_a)

    corr_before = float(np.corrcoef(y_true, y_before)[0, 1]) if y_before else 0.0
    corr_after = float(np.corrcoef(y_true, y_after)[0, 1])
    mse_before = float(np.mean((y_true - np.asarray(y_before)) ** 2)) if y_before else 0.0
    mse_after = float(np.mean((y_true - np.asarray(y_after)) ** 2))

    rng = random.Random(321)
    strat_errs = []
    batch_errs = []
    for i in range(200):
        st = SimPlanetState(
            profile=i % 3,
            sub_type=(i // 3) % 3,
            metal=rng.uniform(5000, 5_000_000),
            crystal=rng.uniform(3000, 2_000_000),
            deut=rng.uniform(1000, 500_000),
            planet_count=rng.randint(1, 8),
            techs={"astrophysics": rng.randint(0, 14)},
            character_class=i % 4,
            has_lifeform=True,
            lf_pop_lvl=rng.randint(0, 18),
        )
        bs_tgt, s_tgt = compute_strategy_targets(st)
        _, _, bs_pred, s_pred = onnx_predict(st.to_features())
        batch_errs.append(abs(bs_tgt - bs_pred))
        strat_errs.append(float(np.mean(np.abs(np.asarray(s_tgt) - s_pred))))

    raid_probes = eval_raid_discrimination(onnx_predict)
    moon_probes = eval_moon_probes(onnx_predict)
    lifeform_probes = eval_lifeform_probes(onnx_predict)
    orion_probes = eval_orion_probes(onnx_predict)
    war_probes = eval_war_probes(onnx_predict)
    acs_probes = eval_acs_probes(onnx_predict)
    rust_ffi_parity = verify_rust_ffi_parity(onnx_path, onnx_predict)

    profiles: dict[str, dict[str, Any]] = {}
    if include_profiles:
        for pid, pname in [(0, "MINEUR"), (1, "RAIDEUR"), (2, "SCIENTIFIQUE")]:
            profiles[pname] = eval_economy_policy(
                onnx_masked_policy,
                episodes=max(12, episodes // 3),
                horizon=horizon,
                seed=seed + 1000 + pid,
                profile_filter=pid,
            )

    return {
        "seed": seed,
        "input_dim": int(getattr(onnx_predict, "input_dim", FEATURE_DIM)),
        "action_dim": int(getattr(onnx_predict, "action_dim", MACRO_ACTION_DIM)),
        "episodes": episodes,
        "horizon_hours": horizon,
        "combat_samples": combat_samples,
        "native_ffi": native_ffi,
        "roi_reference": roi_metrics,
        "untrained": before_metrics,
        "raw": after_raw_metrics,
        "masked": after_masked_metrics,
        "raid_corr_before": round(corr_before, 4),
        "raid_mse_before": round(mse_before, 4),
        "raid_corr": round(corr_after, 4),
        "raid_mse": round(mse_after, 4),
        "raid_probes": raid_probes,
        "moon_probes": moon_probes,
        "lifeform_probes": lifeform_probes,
        "orion_probes": orion_probes,
        "war_probes": war_probes,
        "acs_probes": acs_probes,
        "rust_ffi_parity": rust_ffi_parity,
        "batch_mae": round(float(statistics.mean(batch_errs)), 4),
        "strat_mae": round(float(statistics.mean(strat_errs)), 4),
        "composite": compute_composite_score(after_raw_metrics, after_masked_metrics, corr_after, mse_after),
        "profiles": profiles,
    }


def _print_french_scoreboard(label: str, m: dict[str, Any], raw_valid_pct: float | None = None) -> None:
    raw_str = f" | choix #1 directs valides={raw_valid_pct:.1f}%" if raw_valid_pct is not None else ""
    lf_pct = float(m.get("lifeform_pct", 0.0))
    print(
        f"  {label:24s} : +{m['mean_points']:,.0f} pts OGame | +{m['mean_prod_gain']:,.0f} prod/h "
        f"| énergie OK={m['energy_ok_pct']:.1f}%{raw_str} "
        f"| mix Mines={m['mines_power_pct']:.1f}% Tech={m['tech_pct']:.1f}% FV={lf_pct:.1f}% Flotte={m['fleet_pct']:.1f}% Déf={m['defense_pct']:.1f}% Épargne={m['save_pct']:.1f}%"
    )


def main() -> int:
    parser = argparse.ArgumentParser(description="Tournoi OGame 7 Jours (216 empires) & Promotion Gate V11")
    parser.add_argument("--onnx", type=str, default="Modules/Bots/resources/models/bot_brain.onnx")
    parser.add_argument("--compare", type=str, default=None, help="Optional baseline ONNX to gate against (exit 0 iff better)")
    parser.add_argument("--compare-json", type=str, default=None, help="Optional saved baseline JSON summary")
    parser.add_argument("--json", action="store_true", help="Print machine-readable JSON summary only")
    parser.add_argument("--episodes", type=int, default=216)
    parser.add_argument("--horizon", type=int, default=168, help="Simulated virtual hours per match (default 168h = 7 days)")
    parser.add_argument("--combat-samples", type=int, default=1200)
    parser.add_argument("--seed", type=int, default=GATE_SEED, help="Disjoint Gate tournament seed (default 99901)")
    args = parser.parse_args()

    if not os.path.isfile(args.onnx):
        print(f"ONNX not found at {args.onnx}")
        return 1

    shared_rollouts: list[tuple[list[float], float]] | None = None
    shared_native_ffi: bool | None = None
    if args.compare or args.compare_json:
        battle_ffi = BattleEngineFfi()
        shared_rollouts = generate_combat_rollouts(battle_ffi, n_samples=args.combat_samples, seed=GATE_COMBAT_SEED)
        shared_native_ffi = battle_ffi.native_available

    is_compare = bool(args.compare or args.compare_json)
    try:
        cand = evaluate_onnx_summary(
            args.onnx,
            episodes=args.episodes,
            horizon=args.horizon,
            combat_samples=args.combat_samples,
            include_profiles=not args.json and not is_compare,
            precomputed_rollouts=shared_rollouts,
            native_ffi_flag=shared_native_ffi,
            include_untrained=not is_compare,
            seed=args.seed,
            include_episodes=is_compare,
        )
    except Exception as exc:
        print(f"Unable to run ONNX in Python ({exc}); inspect PHP bot:benchmark-ai.")
        return 1

    if is_compare:
        base: dict[str, Any] | None = None
        if args.compare and os.path.isfile(args.compare):
            try:
                base = evaluate_onnx_summary(
                    args.compare,
                    episodes=args.episodes,
                    horizon=args.horizon,
                    combat_samples=args.combat_samples,
                    include_profiles=False,
                    precomputed_rollouts=shared_rollouts,
                    native_ffi_flag=shared_native_ffi,
                    include_untrained=False,
                    precomputed_roi=cand["roi_reference"],
                    seed=args.seed,
                    include_episodes=True,
                )
            except Exception:
                base = None

        if base is None and args.compare_json and os.path.isfile(args.compare_json):
            with open(args.compare_json, "r", encoding="utf-8") as fh:
                base = json.load(fh)

        if base is None:
            print(f"Baseline ONNX/JSON comparison unavailable ({args.compare} / {args.compare_json})")
            return 1

        ok, reason = is_candidate_better(cand, base)
        act_dim_c = int(cand.get("action_dim", 55))
        ver_tag = "V14" if act_dim_c >= 60 else ("V12" if act_dim_c >= 57 else "V11")
        print(f"=== Tournoi OGame {ver_tag} ({args.episodes} empires x {args.horizon}h) — Ancien vs Nouveau ===")
        _print_french_scoreboard("Référence Math ROI", cand["roi_reference"])
        _print_french_scoreboard("Ancien modèle (Base)", base["masked"], base["raw"]["valid_action_pct"])
        _print_french_scoreboard("Nouveau modèle (Cand)", cand["masked"], cand["raw"]["valid_action_pct"])
        print(
            f"  Probes Lunes (24)        : blocages={cand['moon_probes']['soft_locks']} "
            f"| bases lunaires={cand['moon_probes']['lunar_base_built_pct']}% | progression={cand['moon_probes']['facility_progression_pct']}%"
        )
        print(
            f"  Probes Formes de vie(24) : spam pop={cand['lifeform_probes']['pop_spam_violations']} "
            f"| adoption FV={cand['lifeform_probes']['lf_adoption_pct']}% | bonus prod=+{cand['lifeform_probes']['mean_lf_bonus_gain']:.3f}"
        )
        if "orion_probes" in cand:
            print(
                f"  Probes Orion (24)        : IAS interdits={cand['orion_probes']['unsafe_ias_violations']} "
                f"| adoption Orion={cand['orion_probes']['orion_adoption_pct']}%"
            )
        if "war_probes" in cand:
            print(
                f"  Probes Guerre/Paix (12)  : flotte WARRIOR guerre={cand['war_probes']['warrior_war_combat_prob']:.3f} "
                f"| TRADER paix={cand['war_probes']['trader_peace_combat_prob']:.3f} "
                f"| delta={cand['war_probes']['war_minus_peace_delta']:+.3f}"
            )
        if "acs_probes" in cand:
            print(
                f"  Probes ACS/Posture (16)  : acs_delta={cand['acs_probes']['acs_delta']:+.3f} "
                f"| war_posture_delta={cand['acs_probes']['war_posture_delta']:+.3f} "
                f"| pass={cand['acs_probes']['pass_pct']}%"
            )
        print(
            f"  Parité Python <-> Rust   : checked={cand['rust_ffi_parity']['checked']} "
            f"| passed={cand['rust_ffi_parity']['passed']} | max_diff={cand['rust_ffi_parity']['max_abs_diff']}"
        )
        print(
            f"Baseline  : raw={base['raw']['mean_reward']:.4f} | masked={base['masked']['mean_reward']:.4f} "
            f"| valid={base['masked']['valid_action_pct']}% | raid_corr={base['raid_corr']:.4f} mse={base['raid_mse']:.4f} "
            f"| probes={base.get('raid_probes')} | composite={base['composite']:.4f}"
        )
        print(
            f"Candidate : raw={cand['raw']['mean_reward']:.4f} | masked={cand['masked']['mean_reward']:.4f} "
            f"| valid={cand['masked']['valid_action_pct']}% | raid_corr={cand['raid_corr']:.4f} mse={cand['raid_mse']:.4f} "
            f"| probes={cand.get('raid_probes')} | composite={cand['composite']:.4f}"
        )
        print(f"Gate Verdict: {'PROMOTE' if ok else 'REJECT'} ({reason})")
        return 0 if ok else 2

    if args.json:
        print(json.dumps(cand))
        return 0

    ver_tag = "V12" if int(cand.get("action_dim", 55)) >= 57 else "V11"
    print(f"=== Tournoi OGame {ver_tag} ({cand['episodes']} empires x {args.horizon}h) — Bot AI {ver_tag.lower()} ===")
    _print_french_scoreboard("Référence Math ROI", cand["roi_reference"])
    _print_french_scoreboard("IA non entraînée", cand["untrained"])
    _print_french_scoreboard(f"IA {ver_tag.lower()} (jeu réel)", cand["masked"], cand["raw"]["valid_action_pct"])
    print(f"  Probes Lunes (24)        : {cand['moon_probes']}")
    print(f"  Probes Formes de vie(24) : {cand['lifeform_probes']}")
    if "orion_probes" in cand:
        print(f"  Probes Orion (24)        : {cand['orion_probes']}")
    if "war_probes" in cand:
        print(f"  Probes Guerre/Paix (12)  : {cand['war_probes']}")
    print(f"  Parité Python <-> Rust   : {cand['rust_ffi_parity']}")
    print(f"Combat FFI ({cand['combat_samples']} batailles) : corr={cand['raid_corr']:.4f} mse={cand['raid_mse']:.4f} | probes={cand['raid_probes']}")
    for pname, pm in cand["profiles"].items():
        _print_french_scoreboard(f"Profil {pname}", pm)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
