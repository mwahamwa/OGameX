"""Mathematical parity & throughput tests for GPU-vectorized TorchOGameVecEnv."""

from __future__ import annotations

import os
import random
import sys
import time
import unittest

import torch

sys.path.insert(0, os.path.abspath(os.path.join(os.path.dirname(__file__), "..")))

from ogame_sim import (  # noqa: E402
    MACRO_ACTION_DIM,
    TECH_NAMES,
    SimPlanetState,
    compute_strategy_targets,
    step_planet,
    valid_action_mask,
)
from ogame_vec_env import TorchOGameVecEnv  # noqa: E402


def _make_diverse_states(n: int = 64, seed: int = 77) -> list[SimPlanetState]:
    rng = random.Random(seed)
    states: list[SimPlanetState] = []
    for i in range(n):
        tier = i % 4
        max_lvl = [4, 10, 20, 32][tier]
        techs = {t: rng.randint(0, max(2, max_lvl // 2)) for t in TECH_NAMES}
        states.append(
            SimPlanetState(
                profile=i % 3,
                sub_type=(i // 3) % 3,
                metal=rng.uniform(400.0, 2000000.0 if tier >= 2 else 40000.0),
                crystal=rng.uniform(200.0, 1000000.0 if tier >= 2 else 20000.0),
                deut=rng.uniform(100.0, 500000.0 if tier >= 2 else 10000.0),
                levels=[
                    rng.randint(0, max_lvl),
                    rng.randint(0, max_lvl),
                    rng.randint(0, max(1, max_lvl - 2)),
                    0 if (i % 9 == 0) else rng.randint(1, max(2, max_lvl)),
                    rng.randint(0, max_lvl // 3),
                    rng.randint(0, 6),
                    rng.randint(0, 6),
                    rng.randint(0, 6),
                    rng.randint(0, min(14, max_lvl)),
                    rng.randint(0, min(14, max_lvl)),
                    rng.randint(0, min(14, max_lvl)),
                    rng.randint(0, 3 if tier >= 2 else 0),
                    0,
                ],
                techs=techs,
                solar_satellites=rng.randint(0, 100),
                crawlers=rng.randint(0, 50),
                cargos=rng.randint(0, 80),
                combat_ships=rng.randint(0, 120),
                defenses=rng.randint(0, 150),
                recyclers=rng.randint(0, 40),
                probes=rng.randint(0, 50),
                max_temp=rng.randint(-70, 110),
                planet_count=rng.randint(1, max(1, 1 + (techs["astrophysics"] + 1) // 2)),
                fleet_slots_used=rng.randint(0, 5),
                exp_slots_used=rng.randint(0, 3),
                building_queue_fill=rng.randint(0, 5 if i % 11 == 0 else 2),
                unit_queue_fill=rng.randint(0, 3 if i % 13 == 0 else 1),
                is_moon=(i % 10 == 0),
                character_class=i % 4,
                research_busy=(i % 4 == 0),
                incoming_threat=(i % 12 == 0),
            )
        )
    return states


class TorchOGameVecEnvParityTest(unittest.TestCase):
    def test_features_mask_and_strategy_parity_with_scalar_sim(self) -> None:
        device = torch.device("cuda" if torch.cuda.is_available() else "cpu")
        states = _make_diverse_states(64)
        vec = TorchOGameVecEnv.from_sim_states(states, device=device)

        vec_feats = vec.to_features().cpu()
        vec_masks = vec.valid_action_mask().cpu()
        vec_bs, vec_st = vec.compute_strategy_targets()
        vec_bs_cpu = vec_bs.squeeze(1).cpu()
        vec_st_cpu = vec_st.cpu()

        for i, st in enumerate(states):
            sf = torch.tensor(st.to_features(), dtype=torch.float32)
            diff_f = (vec_feats[i] - sf).abs().max().item()
            self.assertLess(diff_f, 1e-4, f"Feature mismatch at state {i}: {diff_f}")

            sm = torch.tensor(valid_action_mask(st), dtype=torch.bool)
            self.assertTrue(
                torch.equal(vec_masks[i], sm),
                f"Action mask mismatch at state {i}: vec={vec_masks[i].tolist()} vs scalar={sm.tolist()}",
            )

            s_bs, s_st = compute_strategy_targets(st)
            self.assertAlmostEqual(float(vec_bs_cpu[i]), s_bs, places=4)
            for j in range(4):
                self.assertAlmostEqual(float(vec_st_cpu[i, j]), s_st[j], places=4)

    def test_step_rewards_and_state_updates_match_scalar_sim(self) -> None:
        device = torch.device("cuda" if torch.cuda.is_available() else "cpu")
        base_states = _make_diverse_states(48)

        # Deterministic post-tick booleans matching fixed scalar RNG draws
        rng_scalar = random.Random(2026)
        rng_vec = random.Random(2026)
        scalar_rewards: list[float] = []
        fixed_actions = [i % MACRO_ACTION_DIM for i in range(48)]

        for idx, st in enumerate(base_states):
            r = step_planet(st, fixed_actions[idx], rng_scalar)
            scalar_rewards.append(r)

        vec_states = _make_diverse_states(48)
        vec = TorchOGameVecEnv.from_sim_states(vec_states, device=device)
        next_rb = []
        next_th = []
        for _ in range(48):
            next_rb.append(rng_vec.random() < 0.20)
            next_th.append(rng_vec.random() < 0.08)

        act_t = torch.tensor(fixed_actions, dtype=torch.long, device=device)
        rb_t = torch.tensor(next_rb, dtype=torch.bool, device=device)
        th_t = torch.tensor(next_th, dtype=torch.bool, device=device)
        vec_rewards = vec.step(act_t, next_research_busy=rb_t, next_threat=th_t).cpu()

        for i in range(48):
            self.assertAlmostEqual(
                float(vec_rewards[i]),
                scalar_rewards[i],
                places=3,
                msg=f"Reward mismatch for action {fixed_actions[i]} at env {i}",
            )
            self.assertAlmostEqual(float(vec.metal[i].cpu()), base_states[i].metal, delta=max(1.0, base_states[i].metal * 1e-4))
            self.assertAlmostEqual(float(vec.crystal[i].cpu()), base_states[i].crystal, delta=max(1.0, base_states[i].crystal * 1e-4))
            self.assertEqual(vec.levels[i].cpu().tolist(), base_states[i].levels)

    def test_gpu_vec_env_throughput_speedup(self) -> None:
        # Quick sanity benchmark: scalar vs TorchOGameVecEnv
        scalar_states = _make_diverse_states(256)
        srng = random.Random(1)
        t0 = time.perf_counter()
        for _ in range(16):
            for st in scalar_states:
                _ = st.to_features()
                _ = valid_action_mask(st)
                step_planet(st, 0, srng)
        scalar_dt = time.perf_counter() - t0
        scalar_rate = (256 * 16) / max(1e-6, scalar_dt)

        device = torch.device("cuda" if torch.cuda.is_available() else "cpu")
        vec = TorchOGameVecEnv.random_curriculum(4096, device=device)
        acts = torch.zeros(4096, dtype=torch.long, device=device)
        # Warm up CUDA kernels before timing
        for _ in range(2):
            _ = vec.to_features()
            _ = vec.valid_action_mask()
            vec.step(acts)
        if device.type == "cuda":
            torch.cuda.synchronize()
        t1 = time.perf_counter()
        for _ in range(40):
            _ = vec.to_features()
            _ = vec.valid_action_mask()
            vec.step(acts)
        if device.type == "cuda":
            torch.cuda.synchronize()
        vec_dt = time.perf_counter() - t1
        vec_rate = (4096 * 40) / max(1e-6, vec_dt)
        print(
            f"\n[VecEnv Benchmark ({device.type})] Scalar={scalar_rate:,.0f} steps/s | VecEnv={vec_rate:,.0f} steps/s "
            f"| Speedup={vec_rate / max(1.0, scalar_rate):.1f}x"
        )
        self.assertGreater(vec_rate, scalar_rate * 5.0)

    def test_expert_iteration_collector_produces_valid_self_play_samples(self) -> None:
        import math
        from ogame_sim import FEATURE_DIM, MACRO_ACTION_DIM, STRATEGY_DIM
        from train_bot_ai import BotBrainNetV4, collect_expert_iteration_data

        device = torch.device("cuda" if torch.cuda.is_available() else "cpu")
        torch.manual_seed(77)
        base = TorchOGameVecEnv.random_curriculum(8, device=device)
        cloned = base.repeat_interleave(3)
        cloned.metal[0] += 12345.0
        self.assertNotEqual(float(cloned.metal[0].item()), float(cloned.metal[1].item()))
        self.assertEqual(cloned.batch_size, 24)

        model = BotBrainNetV4(hidden_dim=64, num_blocks=1).to(device)
        expert_rows, win_worlds, mean_adv = collect_expert_iteration_data(
            model,
            device=device,
            n_worlds=64,
            k_branches=4,
            horizon=8,
            seed=4242,
        )
        self.assertGreater(win_worlds, 0)
        self.assertGreater(mean_adv, 0.03)
        self.assertEqual(len(expert_rows), win_worlds * 8)
        for feats, action, batch_scale, strategy, has_aux in expert_rows[:64]:
            self.assertEqual(len(feats), FEATURE_DIM)
            self.assertTrue(all(math.isfinite(x) for x in feats))
            self.assertGreaterEqual(action, 0)
            self.assertLess(action, MACRO_ACTION_DIM)
            self.assertGreaterEqual(batch_scale, 0.0)
            self.assertLessEqual(batch_scale, 1.0)
            self.assertEqual(len(strategy), STRATEGY_DIM)
            self.assertEqual(has_aux, 1.0)

    def test_auto_promotion_gate_enforces_quality_floors_and_improvement(self) -> None:
        from benchmark_ai import is_candidate_better

        base = {
            "raw": {"mean_reward": 3.8},
            "masked": {"mean_reward": 15.80, "valid_action_pct": 99.7, "energy_ok_pct": 90.2},
            "raid_corr": 0.940,
            "raid_mse": 0.095,
            "composite": 19.00,
        }
        better = {
            "raw": {"mean_reward": 5.1},
            "masked": {"mean_reward": 15.86, "valid_action_pct": 99.7, "energy_ok_pct": 90.3},
            "raid_corr": 0.941,
            "raid_mse": 0.094,
            "composite": 19.27,
        }
        unsafe_valid = {**better, "masked": {**better["masked"], "valid_action_pct": 92.0}}
        worse_composite = {**base, "composite": 18.80, "masked": {**base["masked"], "mean_reward": 15.60}}
        tactical_tradeoff = {
            "raw": {"mean_reward": 5.5},
            "masked": {"mean_reward": 15.64, "valid_action_pct": 99.8, "energy_ok_pct": 90.2},
            "raid_corr": 0.970,
            "raid_mse": 0.048,
            "composite": 19.25,
        }
        excessive_macro_drop = {**tactical_tradeoff, "masked": {**tactical_tradeoff["masked"], "mean_reward": 15.40}}

        ok, _ = is_candidate_better(better, base)
        self.assertTrue(ok)
        ok_unsafe, _ = is_candidate_better(unsafe_valid, base)
        self.assertFalse(ok_unsafe)
        ok_worse, _ = is_candidate_better(worse_composite, base)
        self.assertFalse(ok_worse)
        ok_tradeoff, _ = is_candidate_better(tactical_tradeoff, base)
        self.assertTrue(ok_tradeoff)
        ok_drop, _ = is_candidate_better(excessive_macro_drop, base)
        self.assertFalse(ok_drop)

        # Raw unmasked drops should NOT reject a candidate whose masked policy & combat improved
        raw_drop_candidate = {**better, "raw": {"mean_reward": 1.2}}
        ok_raw_drop, _ = is_candidate_better(raw_drop_candidate, base)
        self.assertTrue(ok_raw_drop)

        # Inverted frigo vs bunker raid probes must be rejected even if composite improved
        inverted_probes = {
            **better,
            "raid_probes": {"frigo_mean": 0.10, "bunker_mean": 0.45, "min_margin": -0.80, "pass_pct": 50.0},
        }
        ok_inv, reason_inv = is_candidate_better(inverted_probes, base)
        self.assertFalse(ok_inv)
        self.assertIn("frigo/bunker", reason_inv)

        good_probes = {
            **better,
            "raid_probes": {"frigo_mean": 0.82, "bunker_mean": -0.75, "min_margin": 1.15, "pass_pct": 100.0},
        }
        ok_good, _ = is_candidate_better(good_probes, base)
        self.assertTrue(ok_good)

    def test_combat_rollouts_cover_late_tech_capital_ratio_and_fuel_cost(self) -> None:
        from battle_ffi import BattleEngineFfi
        from ogame_sim import generate_combat_rollouts

        rollouts = generate_combat_rollouts(BattleEngineFfi(), n_samples=200, seed=17)
        self.assertEqual(len(rollouts), 200)
        self.assertTrue(any(feats[18] > 0.70 and feats[44] > 0.85 for feats, _ in rollouts))
        self.assertTrue(any(feats[69] > 0.0 for feats, _ in rollouts))
        self.assertTrue(any(feats[70] == 0.0 for feats, _ in rollouts))
        # Scenario 1 (index % 4 == 1) low-loot distant bunkers must stay negative even at scale
        bunker_targets = [target for idx, (_, target) in enumerate(rollouts) if idx % 4 == 1]
        self.assertLess(sum(bunker_targets) / len(bunker_targets), -0.15)

    def test_resolve_gpu_schedule_scales_to_vram_and_respects_override(self) -> None:
        from train_bot_ai import resolve_gpu_schedule

        cpu_sched = resolve_gpu_schedule(torch.device("cpu"), 0, 200)
        self.assertEqual(cpu_sched, (2048, 200, 8192, 1024, 512))

        manual = resolve_gpu_schedule(torch.device("cuda" if torch.cuda.is_available() else "cpu"), 4096, 200)
        self.assertEqual(manual[0], 4096)
        self.assertEqual(manual[1], 200)

        if torch.cuda.is_available():
            auto_cuda = resolve_gpu_schedule(torch.device("cuda"), 0, 200)
            self.assertGreaterEqual(auto_cuda[0], 16384)
            self.assertGreaterEqual(auto_cuda[2], 32768)
            self.assertGreaterEqual(auto_cuda[3], 4096)
            self.assertGreaterEqual(auto_cuda[4], 2048)

    def test_tactical_21_features_and_storage_shaping_penalize_early_storage(self) -> None:
        from ogame_sim import FEATURE_DIM
        from train_bot_ai import BotBrainNetV4

        net = BotBrainNetV4(hidden_dim=64, num_blocks=1).eval()
        self.assertEqual(net.raid_stem[0].in_features, 24)

        x_zero = torch.zeros((3, FEATURE_DIM), dtype=torch.float32)
        x_zero[1, 45] = 0.8  # high attacker combat_ships
        x_zero[1, 47] = 0.6  # cargos
        x_zero[2, 24] = 1.0  # sub_type bias must NOT leak into tactical raid head
        with torch.no_grad():
            _, r_out, _, _ = net(x_zero)
        self.assertNotAlmostEqual(float(r_out[0, 0]), float(r_out[1, 0]), places=5)
        self.assertAlmostEqual(float(r_out[0, 0]), float(r_out[2, 0]), places=6)

        # v9 PHP-parity: unnecessary lvl >= 1 storage below 72% fill is strictly illegal (-0.35 penalty)
        st_low = SimPlanetState(profile=0, sub_type=1, metal=5000.0, crystal=5000.0, deut=1000.0, levels=[5, 4, 3, 6, 0, 2, 2, 2, 0, 0, 0, 0, 0])
        r_low = step_planet(st_low, 7, random.Random(1))
        self.assertLess(r_low, 0.0)

    def test_load_exported_dataset_filters_parasitic_transitions_and_raids(self) -> None:
        import gzip
        import json
        import tempfile
        from ogame_sim import FEATURE_DIM, compute_strategy_rl_reward
        from train_bot_ai import load_exported_dataset

        base_f = [0.25] * FEATURE_DIM
        base_f[6] = 0.2
        base_f[8] = 0.2

        def _row_trans(bucket: int, feats: list[float]) -> str:
            return json.dumps({
                "kind": "macro_transition",
                "features": feats,
                "action_bucket": bucket,
                "reward": 0.4,
                "next_features": feats,
                "executed": True,
            })

        f_probe = list(base_f)
        f_probe[54] = 0.65
        f_recyc = list(base_f)
        f_recyc[53] = 0.70
        f_sat = list(base_f)
        f_sat[6] = 0.20
        f_neg = list(base_f)
        f_neg[6] = -0.30
        f_valid = list(base_f)

        f_poison_raid = list(base_f)
        f_poison_raid[30] = 0.0
        f_clean_raid = list(base_f)
        f_clean_raid[30] = 0.25

        with tempfile.NamedTemporaryFile(suffix=".jsonl.gz", delete=False) as tf:
            tmp_path = tf.name
        try:
            with gzip.open(tmp_path, "wt", encoding="utf-8") as gz:
                gz.write(_row_trans(38, f_probe) + "\n")
                gz.write(_row_trans(37, f_recyc) + "\n")
                gz.write(_row_trans(39, f_sat) + "\n")
                gz.write(_row_trans(30, f_neg) + "\n")
                gz.write(_row_trans(0, f_valid) + "\n")
                gz.write(json.dumps({"kind": "raid", "features": f_clean_raid, "raid_target": 0.8, "won": 1, "real_features": False}) + "\n")
                gz.write(json.dumps({"kind": "raid", "features": f_poison_raid, "raid_target": -0.8, "won": 0, "real_features": True}) + "\n")
                gz.write(json.dumps({"kind": "raid", "features": f_clean_raid, "raid_target": 0.8, "won": 1, "real_features": True}) + "\n")

            macro_rows, raid_rows = load_exported_dataset(tmp_path)
            self.assertEqual([r[1] for r in macro_rows], [0])
            self.assertEqual(len(raid_rows), 1)
            self.assertAlmostEqual(raid_rows[0][1], 0.8, places=4)
        finally:
            if os.path.exists(tmp_path):
                os.unlink(tmp_path)

    def test_v5_awr_weighting_and_bridge_wait_reward(self) -> None:
        import gzip
        import json
        import tempfile
        from ogame_sim import FEATURE_DIM, compute_strategy_rl_reward
        from train_bot_ai import load_exported_dataset

        device = torch.device("cuda" if torch.cuda.is_available() else "cpu")

        # 1. Empire multi-planet multiplier + deterministic pillage income
        st_solo = SimPlanetState(profile=1, sub_type=2, planet_count=1, combat_ships=20, cargos=10)
        st_empire = SimPlanetState(profile=1, sub_type=2, planet_count=4, combat_ships=20, cargos=10)
        self.assertGreater(st_empire.hourly_prod()[0], st_solo.hourly_prod()[0] * 1.45)

        # 2. Save_resources bridge reward (+0.18 when 1 tick unlocks metal_mine, vs -0.08 when already affordable)
        from ogame_sim import action_cost

        st_bridge = SimPlanetState(
            profile=0,
            sub_type=1,
            metal=0.0,
            crystal=0.0,
            deut=0.0,
            levels=[18, 18, 15, 22, 0, 12, 12, 12, 0, 0, 0, 0, 0],
        )
        pm, pc, _ = st_bridge.hourly_prod()
        dt_h = 5.0 / 60.0
        cm0, cc0, _ = action_cost(st_bridge, 0)
        # Set metal so after tick-0 prod (+pm*dt_h) it is 0.4*pm*dt_h short of lvl-18->19 metal_mine,
        # but strictly >= cm0 after one additional wait tick (+pm*dt_h), while crystal/deut are satisfied.
        st_bridge.metal = max(0.0, cm0 - pm * dt_h * 1.4)
        st_bridge.crystal = cc0 + pc * dt_h * 2.0

        st_bridge_vec = TorchOGameVecEnv.from_sim_states([st_bridge], device=device)
        r_bridge_scalar = step_planet(st_bridge, 47, random.Random(10))
        r_bridge_vec = float(
            st_bridge_vec.step(
                torch.tensor([47], dtype=torch.long, device=device),
                next_research_busy=torch.tensor([False], dtype=torch.bool, device=device),
                next_threat=torch.tensor([False], dtype=torch.bool, device=device),
            )[0].cpu()
        )
        self.assertGreater(r_bridge_scalar, 0.0)
        self.assertAlmostEqual(r_bridge_vec, r_bridge_scalar, places=4)

        st_ready = SimPlanetState(profile=0, sub_type=1, metal=5000.0, crystal=5000.0, deut=0.0, levels=[1, 1, 0, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0])
        r_idle_ready = step_planet(st_ready, 47, random.Random(10))
        self.assertLess(r_idle_ready, r_bridge_scalar)

        # 3. 5-step AWR weighting in load_exported_dataset
        base_f = [0.25] * FEATURE_DIM
        base_f[6] = 0.2
        base_f[8] = 0.2
        with tempfile.NamedTemporaryFile(suffix=".jsonl.gz", delete=False) as tf:
            tmp_path = tf.name
        try:
            with gzip.open(tmp_path, "wt", encoding="utf-8") as gz:
                gz.write(json.dumps({
                    "kind": "macro_transition", "features": base_f, "action_bucket": 0,
                    "reward": 0.2, "return_5step": 0.2, "next_features": base_f, "executed": True,
                }) + "\n")
                gz.write(json.dumps({
                    "kind": "macro_transition", "features": base_f, "action_bucket": 1,
                    "reward": 0.2, "return_5step": 1.4, "next_features": base_f, "executed": True,
                }) + "\n")
            macro_rows, _ = load_exported_dataset(tmp_path)
            w_by_bucket = {r[1]: r[5] for r in macro_rows}
            self.assertGreater(w_by_bucket[1], w_by_bucket[0])
            self.assertGreaterEqual(w_by_bucket[0], 0.25)
            self.assertLessEqual(w_by_bucket[1], 3.5)
        finally:
            if os.path.exists(tmp_path):
                os.unlink(tmp_path)

    def test_v5_masked_bc_ema_and_critic_warmup_smoke(self) -> None:
        import math
        from ogame_sim import FEATURE_DIM, STRATEGY_DIM
        from train_bot_ai import (
            BotBrainNetV4,
            _eval_ema_macro_score,
            _snapshot_macro_state,
            _update_ema_state,
            compute_masked_bc_loss,
            warmup_critic,
        )

        device = torch.device("cuda" if torch.cuda.is_available() else "cpu")
        torch.manual_seed(11)
        model = BotBrainNetV4(hidden_dim=64, num_blocks=1).to(device)
        raid_prefixes = ("raid_stem.", "raid_block.", "raid_out.")
        ema_state = _snapshot_macro_state(model, raid_prefixes, to_cpu=False)

        bx = torch.rand((16, FEATURE_DIM), dtype=torch.float32, device=device) * 0.4
        bx[:, 6] = 0.25
        bx[:, 11] = 0.15
        bx[:, 57] = 0.0
        by = torch.zeros(16, dtype=torch.long, device=device)
        b_bs = torch.full((16, 1), 0.5, dtype=torch.float32, device=device)
        b_st = torch.full((16, STRATEGY_DIM), 0.5, dtype=torch.float32, device=device)
        b_aux = torch.ones((16, 1), dtype=torch.float32, device=device)
        b_w = torch.linspace(0.5, 2.0, 16, dtype=torch.float32, device=device)

        opt = torch.optim.AdamW(model.parameters(), lr=1e-3)
        loss = compute_masked_bc_loss(model, bx, by, b_bs, b_st, b_aux, b_w)
        self.assertTrue(math.isfinite(float(loss.item())))
        opt.zero_grad()
        loss.backward()
        opt.step()

        _update_ema_state(ema_state, model, decay=0.9)
        warmup_critic(model, device=device, seed=123, batch_envs=64, horizon=6, epochs=2)
        ema_score, ema_tech = _eval_ema_macro_score(model, ema_state, raid_prefixes, device=device, seed=123)
        self.assertTrue(math.isfinite(ema_score))
        self.assertGreaterEqual(ema_tech, 0.0)

    def test_v6_piste_a_b_c_strategy_rl_empire_features_and_colony_warmup(self) -> None:
        import gzip
        import json
        import tempfile
        from ogame_sim import BASE_FEATURE_DIM, FEATURE_DIM, compute_strategy_rl_reward
        from train_bot_ai import load_exported_dataset

        device = torch.device("cuda" if torch.cuda.is_available() else "cpu")
        self.assertEqual(BASE_FEATURE_DIM, 104)
        self.assertEqual(FEATURE_DIM, 224)

        # 1. Piste A+B+C: 1:1 parity on 72 features, colony warmup, deut fuel drain, and continuous strategy_act RL reward
        st = SimPlanetState(
            profile=2,
            sub_type=2,
            metal=400000.0,
            crystal=50000.0,
            deut=12000.0,
            levels=[14, 14, 12, 18, 0, 8, 8, 8, 10, 10, 10, 0, 0],
            techs={"astrophysics": 5, "energy_technology": 8, "impulse_drive": 6, "intergalactic_research_network": 3},
            cargos=20,
            combat_ships=20,
            planet_count=2,
            empire_avg_econ=20.0,
            heavy_combat_ratio=0.4,
            colony_warmup=0.8,
        )
        vec = TorchOGameVecEnv.from_sim_states([st], device=device)
        diff_f = (vec.to_features()[0].cpu() - torch.tensor(st.to_features(), dtype=torch.float32)).abs().max().item()
        self.assertLess(diff_f, 1e-4)

        strat_act = [0.9, 0.9, 0.85, 0.9, 0.5, 0.5]
        r_st_sc = compute_strategy_rl_reward(st, strat_act)
        self.assertGreater(r_st_sc, 0.0)
        r_sc = step_planet(st, 0, random.Random(9), strategy_act=strat_act)
        r_vec = float(
            vec.step(
                torch.tensor([0], dtype=torch.long, device=device),
                next_research_busy=torch.tensor([False], dtype=torch.bool, device=device),
                next_threat=torch.tensor([False], dtype=torch.bool, device=device),
                strategy_actions=torch.tensor([strat_act], dtype=torch.float32, device=device),
            )[0].cpu()
        )
        self.assertAlmostEqual(r_vec, r_sc, places=3)
        expected_warmup = 0.8 - (1.0 / 24.0)
        self.assertAlmostEqual(st.colony_warmup, expected_warmup, places=4)
        self.assertAlmostEqual(float(vec.colony_warmup[0].cpu()), expected_warmup, places=4)

        # 2. Backward compatibility: legacy 64D/72D raid rows pad cleanly to 168D; legacy unmasked macro rows are skipped
        legacy_f = [0.25] * 64
        legacy_f[6] = 0.25
        legacy_f[8] = 0.25
        with tempfile.NamedTemporaryFile(suffix=".jsonl.gz", delete=False) as tf:
            tmp_path = tf.name
        try:
            with gzip.open(tmp_path, "wt", encoding="utf-8") as gz:
                gz.write(json.dumps({
                    "kind": "macro_transition", "features": legacy_f, "action_bucket": 0,
                    "reward": 0.4, "return_5step": 0.5, "next_features": legacy_f, "executed": True,
                }) + "\n")
                gz.write(json.dumps({
                    "kind": "raid", "features": legacy_f, "raid_target": 0.7, "won": 1, "real_features": True,
                }) + "\n")
            m_rows, r_rows = load_exported_dataset(tmp_path)
            self.assertEqual(len(m_rows), 0)
            self.assertEqual(len(r_rows), 1)
            self.assertEqual(len(r_rows[0][0]), FEATURE_DIM)
        finally:
            if os.path.exists(tmp_path):
                os.unlink(tmp_path)

    def test_cuda_optimizations_parity_schedule_tiers_and_gpu_tensor_collectors(self) -> None:
        from types import SimpleNamespace
        from unittest.mock import patch
        from ogame_sim import FEATURE_DIM, STRATEGY_DIM
        from train_bot_ai import (
            BotBrainNetV4,
            collect_dagger_hard_states,
            collect_expert_iteration_data,
            resolve_gpu_schedule,
        )

        device = torch.device("cuda" if torch.cuda.is_available() else "cpu")

        # 1. observe_step(precomputed) + step(generator=...) matches standalone path 1:1 and is deterministic
        g1 = torch.Generator(device=device).manual_seed(1234)
        g2 = torch.Generator(device=device).manual_seed(1234)
        env_a = TorchOGameVecEnv.random_curriculum(128, device=device, generator=g1)
        env_b = TorchOGameVecEnv.random_curriculum(128, device=device, generator=g2)

        f_standalone = env_a.to_features()
        m_standalone = env_a.valid_action_mask()
        bs_standalone, st_standalone = env_a.compute_strategy_targets()
        f_obs, m_obs, bs_obs, st_obs, ctx = env_b.observe_step(include_strategy_targets=True)
        assert bs_obs is not None and st_obs is not None

        self.assertLess((f_standalone - f_obs).abs().max().item(), 1e-6)
        self.assertTrue(torch.equal(m_standalone, m_obs))
        self.assertLess((bs_standalone - bs_obs).abs().max().item(), 1e-6)
        self.assertLess((st_standalone - st_obs).abs().max().item(), 1e-6)

        acts = torch.where(m_obs[:, 0], 0, 47)
        strat = torch.full((128, STRATEGY_DIM), 0.5, dtype=torch.float32, device=device)
        rew_a = env_a.step(acts, strategy_actions=strat, generator=g1)
        rew_b = env_b.step(acts, strategy_actions=strat, generator=g2, precomputed=ctx)
        self.assertLess((rew_a - rew_b).abs().max().item(), 1e-5)
        self.assertTrue(torch.equal(env_a.research_busy, env_b.research_busy))
        self.assertTrue(torch.equal(env_a.incoming_threat, env_b.incoming_threat))
        self.assertLess((env_a.metal - env_b.metal).abs().max().item(), 1e-2)

        # 2. GPU-native tensor return for ExIt & capped DAgger (zero CPU list round-trips)
        model = BotBrainNetV4(hidden_dim=64, num_blocks=1).to(device)
        ex_tensors, win_worlds, _ = collect_expert_iteration_data(
            model, device=device, n_worlds=64, k_branches=4, horizon=6, seed=4242, return_tensors=True
        )
        self.assertGreater(win_worlds, 0)
        self.assertEqual(len(ex_tensors), 6)
        self.assertEqual(ex_tensors[0].device.type, device.type)
        self.assertEqual(ex_tensors[0].shape[1], FEATURE_DIM)
        self.assertEqual(ex_tensors[3].shape[1], STRATEGY_DIM)
        self.assertEqual(ex_tensors[0].shape[0], win_worlds * 6)

        dag_tensors, dis = collect_dagger_hard_states(
            model, device=device, n_candidates=256, seed=555, return_tensors=True, max_rows=128
        )
        self.assertGreaterEqual(dis, 0)
        self.assertEqual(dag_tensors[0].device.type, device.type)
        self.assertLessEqual(dag_tensors[0].shape[0], 128)

        # 3. 16GB FP32 T4 vs 16GB BF16 RTX 5060 Ti vs 24GB L4 vs 40GB+ A100/H100 schedule tier split
        if torch.cuda.is_available():
            with (
                patch("torch.cuda.get_device_properties", return_value=SimpleNamespace(total_memory=15 * 1024**3)),
                patch("train_bot_ai._supports_bf16_autocast", return_value=False),
            ):
                t4 = resolve_gpu_schedule(torch.device("cuda"), 0, 280)
            self.assertEqual(t4[0], 32768)
            self.assertEqual(t4[2], 65536)
            with (
                patch("torch.cuda.get_device_properties", return_value=SimpleNamespace(total_memory=16 * 1024**3)),
                patch("train_bot_ai._supports_bf16_autocast", return_value=True),
            ):
                rtx16 = resolve_gpu_schedule(torch.device("cuda"), 0, 280)
            self.assertEqual(rtx16[0], 49152)
            self.assertEqual(rtx16[2], 98304)
            with (
                patch("torch.cuda.get_device_properties", return_value=SimpleNamespace(total_memory=23 * 1024**3)),
                patch("train_bot_ai._supports_bf16_autocast", return_value=True),
            ):
                l4 = resolve_gpu_schedule(torch.device("cuda"), 0, 280)
            self.assertEqual(l4[0], 49152)
            self.assertEqual(l4[2], 98304)
            with patch("torch.cuda.get_device_properties", return_value=SimpleNamespace(total_memory=40 * 1024**3)):
                a100 = resolve_gpu_schedule(torch.device("cuda"), 0, 280)
            self.assertEqual(a100[0], 65536)
            self.assertEqual(a100[2], 131072)
            self.assertEqual(a100[3], 8192)
            self.assertEqual(a100[4], 4096)

        # 4. Late-game random_curriculum includes tight fields, terraformer > 0, and large fleets
        g_curr = torch.Generator(device=device).manual_seed(9876)
        env_curr = TorchOGameVecEnv.random_curriculum(512, device=device, generator=g_curr)
        free_fields = env_curr.max_fields - (env_curr.used_fields() + env_curr.building_queue_fill)
        self.assertTrue(bool((free_fields <= 6).any().item()))
        self.assertTrue(bool((env_curr.levels[:, 12] > 0).any().item()))
        self.assertTrue(bool((env_curr.levels[:, 5] >= 6).any().item()))
        self.assertTrue(bool((env_curr.cargos >= 500).any().item()))

    def test_terraformer_reserves_one_field_parity(self) -> None:
        from ogame_sim import SimPlanetState, valid_action_mask

        device = torch.device("cuda" if torch.cuda.is_available() else "cpu")
        levels = [15, 14, 12, 26, 0, 8, 8, 7, 10, 10, 10, 1, 0]
        used = sum(levels[:12])
        planet_last_field = SimPlanetState(
            profile=0,
            sub_type=1,
            metal=1_000_000.0,
            crystal=1_000_000.0,
            deut=1_000_000.0,
            levels=levels,
            techs={"energy_technology": 12, "computer_technology": 10},
            max_fields=used + 1,
            is_moon=False,
        )
        moon_levels = [0, 0, 0, 0, 0, 0, 0, 0, 4, 4, 0, 0, 0]
        moon_last_field = SimPlanetState(
            profile=0,
            sub_type=1,
            metal=500_000.0,
            crystal=500_000.0,
            deut=500_000.0,
            levels=moon_levels,
            max_fields=sum(moon_levels[:12]) + 1,
            is_moon=True,
        )
        vec = TorchOGameVecEnv.from_sim_states([planet_last_field, moon_last_field], device=device)
        vm = vec.valid_action_mask().cpu()

        sm_planet = valid_action_mask(planet_last_field)
        self.assertFalse(sm_planet[0], "Non-moon mines must stay blocked when 1 field remains")
        self.assertTrue(sm_planet[12], "Terraformer must remain buildable on the last free field")
        self.assertEqual(bool(vm[0, 0].item()), False)
        self.assertEqual(bool(vm[0, 12].item()), True)

        sm_moon = valid_action_mask(moon_last_field)
        # V11 Hard Moon Anti-Deadlock: when <= 1 field remains on a moon, ONLY lunar_base (52) is legal!
        self.assertFalse(sm_moon[8], "Moon robot_factory MUST be blocked when only 1 field remains (anti-deadlock)")
        self.assertTrue(sm_moon[52], "Moon lunar_base MUST remain buildable on the last free field")
        self.assertFalse(bool(vm[1, 8].item()))
        self.assertTrue(bool(vm[1, 52].item()))

    def test_merge_replay_buffer_and_checkpoint_roundtrip(self) -> None:
        import gzip, json, tempfile
        from merge_replay_buffer import merge_replay_sources
        from train_bot_ai import BotBrainNetV4

        with tempfile.TemporaryDirectory() as tmp:
            preprod_gz = os.path.join(tmp, "preprod.jsonl.gz")
            replay_gz = os.path.join(tmp, "replay.jsonl.gz")
            out_gz = os.path.join(tmp, "out.jsonl.gz")
            row64 = {"kind": "macro", "features": [0.2] * 64, "action_bucket": 0, "batch_scale": 0.4, "strategy": [0.5] * 4}
            row194 = {"kind": "macro", "features": [0.2] * 194, "action_bucket": 0, "batch_scale": 0.4, "strategy": [0.5] * 4}
            with gzip.open(preprod_gz, "wt", encoding="utf-8") as fh:
                fh.write(json.dumps(row64) + "\n")   # action-blind 64D macro must be dropped in V11
                fh.write(json.dumps(row194) + "\n")
                fh.write(json.dumps(row194) + "\n")  # duplicate should be deduped

            counts = merge_replay_sources(preprod_gz, None, replay_gz, out_gz, retention_days=14)
            self.assertEqual(counts["macro"], 1)
            with gzip.open(out_gz, "rt", encoding="utf-8") as fh:
                merged = [json.loads(line) for line in fh if line.strip()]
            self.assertEqual(len(merged), 1)
            self.assertEqual(len(merged[0]["features"]), 194)

            ckpt_path = os.path.join(tmp, "champ.pt")
            m1 = BotBrainNetV4(hidden_dim=64, num_blocks=1)
            torch.save(m1.state_dict(), ckpt_path)
            m2 = BotBrainNetV4(hidden_dim=64, num_blocks=1)
            m2.load_state_dict(torch.load(ckpt_path, weights_only=True), strict=True)
            for k, v in m1.state_dict().items():
                self.assertTrue(torch.equal(v, m2.state_dict()[k]))

            # Verify warm-start training skips Pass-1 BC wipeout and exports valid ONNX
            import argparse
            import io
            from contextlib import redirect_stdout
            from train_bot_ai import train_and_export

            out_onnx = os.path.join(tmp, "warm_out.onnx")
            out_ckpt = os.path.join(tmp, "warm_last.pt")
            warm_args = argparse.Namespace(
                dataset=out_gz,
                battle_lib=None,
                output=out_onnx,
                export_test_fixture=None,
                hidden_dim=64,
                num_blocks=1,
                passes=1,
                synth_macro=64,
                bc_epochs=4,
                raid_epochs=2,
                rl_episodes=1,
                rl_batch_envs=64,
                rl_horizon=4,
                sim_battles=64,
                lr=3e-4,
                max_minutes=2.0,
                seed=11,
                init_checkpoint=ckpt_path,
                no_init_kl=False,
                save_checkpoint=out_ckpt,
                cpu=not torch.cuda.is_available(),
            )
            buf = io.StringIO()
            with redirect_stdout(buf):
                train_and_export(warm_args)
            log_txt = buf.getvalue()
            self.assertIn("Warm-start baseline floor:", log_txt)
            self.assertIn("[WarmReplay Pass 1]", log_txt)
            self.assertNotIn("Pass 1 BC Baseline Eval", log_txt)
            self.assertTrue(os.path.isfile(out_onnx))
            self.assertTrue(os.path.isfile(out_ckpt))

    def test_gate_curriculum_covers_late_techs_and_balanced_tiers(self) -> None:
        from benchmark_ai import eval_economy_policy
        from ogame_vec_env import TorchOGameVecEnv

        seen_tier3_espio: list[int] = []
        seen_classes: set[int] = set()

        def probe_pol(state, _rng) -> int:
            seen_classes.add(state.character_class)
            if state.levels[0] >= 29:
                seen_tier3_espio.append(state.tech("espionage_technology"))
            return 47

        eval_economy_policy(probe_pol, episodes=36, horizon=1, seed=123)
        self.assertEqual(seen_classes, {0, 1, 2, 3})
        self.assertGreater(len(seen_tier3_espio), 0)
        self.assertTrue(all(lvl >= 8 for lvl in seen_tier3_espio))

        env = TorchOGameVecEnv.random_curriculum(4096, torch.device("cpu"))
        late_share = float((env.levels[:, 0] >= 25).float().mean().item())
        self.assertGreater(late_share, 0.08)

        # Identical ONNX compared against itself must share combat rollouts (0 Monte Carlo drift)
        import subprocess
        onnx_path = os.path.abspath(
            os.path.join(os.path.dirname(__file__), "..", "..", "Modules", "Bots", "resources", "models", "bot_brain.onnx")
        )
        if os.path.isfile(onnx_path):
            bench_py = os.path.abspath(os.path.join(os.path.dirname(__file__), "..", "benchmark_ai.py"))
            proc = subprocess.run(
                [sys.executable, bench_py, "--onnx", onnx_path, "--compare", onnx_path, "--episodes", "12", "--combat-samples", "40"],
                capture_output=True,
                text=True,
            )
            self.assertEqual(proc.returncode, 2)
            self.assertIn("Gate Verdict: REJECT (composite did not improve", proc.stdout)

    def test_v8_decoupled_critic_zero_init_transfer_and_gpu_gate(self) -> None:
        from benchmark_ai import build_gate_states
        from ogame_sim import FEATURE_DIM
        from train_bot_ai import (
            BotBrainNetV4,
            _compute_raid_loss,
            _eval_gate_vec_score,
            _load_compatible_state_dict,
            _snapshot_macro_state,
        )

        device = torch.device("cuda" if torch.cuda.is_available() else "cpu")
        torch.manual_seed(21)
        m = BotBrainNetV4(hidden_dim=64, num_blocks=1).to(device)

        # 1. Decoupled critic loss must produce ZERO gradient on macro actor blocks
        x = torch.randn((16, FEATURE_DIM), device=device)
        _, _, _, _, vals = m.forward_with_value(x)
        vals.pow(2).mean().backward()
        for p in m.macro_blocks.parameters():
            self.assertIsNone(p.grad)
        self.assertTrue(any(p.grad is not None and p.grad.abs().sum().item() > 0 for p in m.value_head.parameters()))

        # 2. v7 -> v8 compatible warm-start preserves exact raid output (alpha=0 identity)
        sd_v7 = {k: v.clone() for k, v in m.state_dict().items() if not k.startswith(("value_head.", "raid_block2."))}
        m2 = BotBrainNetV4(hidden_dim=64, num_blocks=1).to(device)
        matched, _ = _load_compatible_state_dict(m2, sd_v7)
        self.assertEqual(matched, len(sd_v7))
        m.eval()
        m2.eval()
        with torch.no_grad():
            o1 = m(x)
            o2 = m2(x)
        self.assertTrue(torch.allclose(o1[0], o2[0], atol=1e-6))
        self.assertTrue(torch.allclose(o1[1], o2[1], atol=1e-6))

        # 3. Pairwise raid ranking loss + GPU-vectorized Gate holdout score
        r_pred = torch.linspace(-0.8, 0.8, 16, device=device).unsqueeze(-1)
        r_tgt = torch.linspace(-0.9, 0.9, 16, device=device).unsqueeze(-1)
        self.assertTrue(torch.isfinite(_compute_raid_loss(r_pred, r_tgt)))
        val_states = build_gate_states(episodes=36, seed=777)
        raid_prefixes = ("raid_stem.", "raid_block", "raid_out.")
        snap = _snapshot_macro_state(m, raid_prefixes, to_cpu=True)
        vg = _eval_gate_vec_score(m, snap, raid_prefixes, val_states, device)
        self.assertTrue(torch.isfinite(torch.tensor(vg)))

    def test_v9_action_aware_in_graph_masking_and_migration(self) -> None:
        from ogame_sim import BASE_FEATURE_DIM, FEATURE_DIM, compute_action_signals, valid_action_mask
        from train_bot_ai import BotBrainNetV5, _load_compatible_state_dict

        device = torch.device("cuda" if torch.cuda.is_available() else "cpu")
        torch.manual_seed(99)
        net = BotBrainNetV5(hidden_dim=64, num_blocks=1).to(device).eval()

        # 1. Even with completely random untrained weights, in-graph masking guarantees 100.0% legal raw argmax!
        env = TorchOGameVecEnv.random_curriculum(128, device=device)
        feats, masks, _, _, _ = env.observe_step()
        self.assertEqual(feats.shape, (128, FEATURE_DIM))
        with torch.no_grad():
            logits, _, _, _ = net(feats)
        raw_picks = logits.argmax(dim=1)
        picked_legal = masks.gather(1, raw_picks.unsqueeze(1)).squeeze(1)
        self.assertEqual(int(picked_legal.sum().item()), 128)

        # 2. Verify action_readiness[47] tracks unaffordable mine/tech saving progress cleanly
        st = SimPlanetState(profile=0, sub_type=1, metal=5000.0, crystal=2000.0, deut=500.0, levels=[10, 8, 6, 12, 0, 4, 4, 4, 4, 4, 4, 0, 0])
        legal_s, read_s = compute_action_signals(st)
        self.assertEqual(len(legal_s), MACRO_ACTION_DIM)
        self.assertEqual(len(read_s), MACRO_ACTION_DIM)
        self.assertEqual([v > 0.5 for v in legal_s], valid_action_mask(st))

        # 3. Verify lossless Raid Tower transfer from legacy 72D checkpoint into 168D v9
        raid_only = {k: v.clone() for k, v in net.state_dict().items() if k.startswith(("raid_stem.", "raid_block", "raid_out."))}
        net2 = BotBrainNetV5(hidden_dim=64, num_blocks=1).to(device).eval()
        matched, _ = _load_compatible_state_dict(net2, raid_only)
        self.assertEqual(matched, len(raid_only))
        x_raid = torch.zeros((8, FEATURE_DIM), device=device)
        x_raid[:, :BASE_FEATURE_DIM] = torch.randn((8, BASE_FEATURE_DIM), device=device)
        with torch.no_grad():
            self.assertTrue(torch.allclose(net(x_raid)[1], net2(x_raid)[1], atol=1e-6))


if __name__ == "__main__":
    unittest.main()
