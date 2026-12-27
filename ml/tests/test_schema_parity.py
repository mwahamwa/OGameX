"""Schema manifest, cross-version feature projection, and PHP/Python golden parity tests."""

from __future__ import annotations

import os
import re
import sys
import unittest

sys.path.insert(0, os.path.dirname(os.path.dirname(os.path.abspath(__file__))))

from bot_ai_schema import (  # noqa: E402
    SCHEMA,
    SCHEMA_BASE_FEATURE_DIM,
    SCHEMA_FEATURE_DIM,
    SCHEMA_MACRO_ACTION_DIM,
    SCHEMA_MACRO_ACTIONS,
    SCHEMA_STRATEGY_DIM,
    SCHEMA_TACTICAL_INDICES,
    project_features,
)
from ogame_sim import SimPlanetState  # noqa: E402

REPO_ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
PHP_FFI_SERVICE = os.path.join(REPO_ROOT, "Modules", "Bots", "app", "Services", "BotAiFfiService.php")


class TestBotAiSchemaParity(unittest.TestCase):
    def test_schema_matches_php_constants_and_action_buckets(self) -> None:
        with open(PHP_FFI_SERVICE, "r", encoding="utf-8") as fh:
            php_src = fh.read()

        for const_name, expected in [
            ("BASE_FEATURE_DIM", SCHEMA_BASE_FEATURE_DIM),
            ("FEATURE_DIM", SCHEMA_FEATURE_DIM),
            ("MACRO_ACTION_DIM", SCHEMA_MACRO_ACTION_DIM),
            ("STRATEGY_DIM", SCHEMA_STRATEGY_DIM),
        ]:
            m = re.search(rf"public const int {const_name}\s*=\s*(\d+);", php_src)
            self.assertIsNotNone(m, f"Missing PHP constant {const_name}")
            self.assertEqual(int(m.group(1)), expected, f"Mismatch on PHP {const_name}")

        # Verify every numbered bucket 0..47 in PHP MACRO_ACTIONS matches bot_ai_schema.json 1:1
        php_buckets = {
            int(idx): name
            for idx, name in re.findall(r"(\d+)\s*=>\s*'([a-z_]+:[a-z_]+)'", php_src)
        }
        self.assertEqual(len(php_buckets), len(SCHEMA_MACRO_ACTIONS))
        for idx, expected_name in enumerate(SCHEMA_MACRO_ACTIONS):
            self.assertEqual(php_buckets.get(idx), expected_name, f"Bucket {idx} mismatch")

        self.assertEqual(len(SCHEMA["base_features"]), SCHEMA_BASE_FEATURE_DIM)
        self.assertEqual(len(SCHEMA_TACTICAL_INDICES), 24)

    def test_project_features_194_to_168_preserves_legal_and_readiness_alignment(self) -> None:
        # Simulate a future 194D (84 base + 55 legal + 55 readiness) vector projected down to v9 168D (72 + 48 + 48)
        base_84 = [float(i) / 100.0 for i in range(84)]
        legal_55 = [1.0 if i % 2 == 0 else 0.0 for i in range(55)]
        ready_55 = [round(0.01 * i, 2) for i in range(55)]
        vec_194 = base_84 + legal_55 + ready_55

        proj_168 = project_features(vec_194, target_feature_dim=168, target_action_dim=48, source_action_dim=55)
        self.assertEqual(len(proj_168), 168)
        self.assertEqual(proj_168[:72], base_84[:72])
        self.assertEqual(proj_168[72:120], legal_55[:48])
        self.assertEqual(proj_168[120:168], ready_55[:48])

        # Projecting 168D up to 194D inserts zero-padded new base/legal/readiness slots cleanly
        up_194 = project_features(proj_168, target_feature_dim=194, target_action_dim=55, source_action_dim=48)
        self.assertEqual(len(up_194), 194)
        self.assertEqual(up_194[:72], base_84[:72])
        self.assertEqual(up_194[72:84], [0.0] * 12)
        self.assertEqual(up_194[84:132], legal_55[:48])
        self.assertEqual(up_194[132:139], [0.0] * 7)
        self.assertEqual(up_194[139:187], ready_55[:48])
        self.assertEqual(up_194[187:194], [0.0] * 7)

    def test_project_features_64_and_72_legacy(self) -> None:
        vec_64 = [0.25] * 64
        vec_72 = project_features(vec_64, target_feature_dim=72)
        self.assertEqual(len(vec_72), 72)
        self.assertEqual(vec_72[64], 0.5)
        self.assertEqual(vec_72[65:], [0.0] * 7)

        st = SimPlanetState(profile=0, sub_type=1, metal=50_000.0, crystal=25_000.0, deut=10_000.0)
        vec_168 = st.to_features()
        down_72 = project_features(vec_168, target_feature_dim=72)
        self.assertEqual(len(down_72), 72)
        self.assertEqual(down_72, vec_168[:72])

    def test_golden_vector_bounds_and_canonical_planet(self) -> None:
        st = SimPlanetState(
            profile=0,
            sub_type=1,
            metal=100_000.0,
            crystal=50_000.0,
            deut=20_000.0,
            levels=[15, 13, 10, 16, 0, 5, 4, 3, 6, 6, 6, 0, 0],
            techs={
                "astrophysics": 5,
                "energy_technology": 6,
                "plasma_technology": 2,
                "computer_technology": 6,
                "weapon_technology": 6,
                "shielding_technology": 5,
                "armor_technology": 5,
                "combustion_drive": 6,
                "impulse_drive": 4,
                "hyperspace_drive": 2,
                "intergalactic_research_network": 0,
            },
            cargos=25,
            combat_ships=40,
            defenses=100,
            max_temp=40,
            planet_count=3,
            max_fields=180,
            character_class=1,
            incoming_threat=True,
        )
        feats = st.to_features()
        self.assertEqual(len(feats), SCHEMA_FEATURE_DIM)
        for spec in SCHEMA["base_features"]:
            idx = int(spec["idx"])
            v = feats[idx]
            self.assertGreaterEqual(v, float(spec["min"]) - 1e-6, f"Feature {idx} ({spec['name']}) below min")
            self.assertLessEqual(v, float(spec["max"]) + 1e-6, f"Feature {idx} ({spec['name']}) above max")
        self.assertEqual(feats[27], 1.0)
        self.assertAlmostEqual(feats[37], 3.0 / 15.0, places=5)
        self.assertAlmostEqual(feats[38], (4.0 - 3.0) / 5.0, places=5)
        self.assertAlmostEqual(feats[66], 1.0 / 4.0, places=5)
        self.assertGreater(sum(feats[72:120]), 0.0)

    def test_gate_and_training_validation_seeds_are_strictly_disjoint(self) -> None:
        from benchmark_ai import GATE_COMBAT_SEED, GATE_SEED
        from train_bot_ai import VAL_SEED, VAL_SLICE_SEED

        self.assertNotEqual(VAL_SEED, GATE_SEED)
        self.assertNotEqual(VAL_SLICE_SEED, GATE_SEED)
        self.assertNotEqual(VAL_SEED, GATE_COMBAT_SEED)

    def test_gate_paired_bootstrap_and_per_segment_regression_vetoes(self) -> None:
        from benchmark_ai import is_candidate_better, paired_bootstrap_ci

        base = {
            "raw": {"mean_reward": 100.0},
            "masked": {
                "mean_reward": 100.0,
                "valid_action_pct": 100.0,
                "energy_ok_pct": 95.0,
                "by_profile": {
                    "MINEUR": {"mean_reward": 100.0},
                    "RAIDEUR": {"mean_reward": 100.0},
                    "SCIENTIFIQUE": {"mean_reward": 100.0},
                },
                "by_tier": {"tier_0": 100.0, "tier_1": 100.0, "tier_2": 100.0, "tier_3": 100.0},
                "episode_rewards": [100.0] * 36,
            },
            "raid_corr": 0.96,
            "raid_mse": 0.04,
            "raid_probes": {"frigo_mean": 0.95, "bunker_mean": -0.95, "min_margin": 1.80, "pass_pct": 100.0},
            "composite": 104.8,
        }

        # Noise gain (half +1.0, half -0.9 -> mean +0.05, CI spans 0) must be rejected
        noisy = {
            **base,
            "masked": {
                **base["masked"],
                "mean_reward": 100.05,
                "episode_rewards": [101.0, 99.1] * 18,
            },
            "composite": 104.85,
        }
        mean_d, ci_lo, _ = paired_bootstrap_ci(noisy["masked"]["episode_rewards"], base["masked"]["episode_rewards"])
        self.assertGreater(mean_d, 0.0)
        self.assertLessEqual(ci_lo, 0.0)
        ok_noise, reason_noise = is_candidate_better(noisy, base)
        self.assertFalse(ok_noise)
        self.assertIn("not statistically significant", reason_noise)

        # Profile regression (RAIDEUR drops -5% despite overall gain) must be rejected
        regressed_prof = {
            **base,
            "masked": {
                **base["masked"],
                "mean_reward": 104.0,
                "by_profile": {
                    "MINEUR": {"mean_reward": 110.0},
                    "RAIDEUR": {"mean_reward": 95.0},
                    "SCIENTIFIQUE": {"mean_reward": 107.0},
                },
                "episode_rewards": [104.0] * 36,
            },
            "composite": 108.8,
        }
        ok_prof, reason_prof = is_candidate_better(regressed_prof, base)
        self.assertFalse(ok_prof)
        self.assertIn("RAIDEUR regressed", reason_prof)

        # Consistent positive gain across all profiles & tiers must be promoted
        solid = {
            **base,
            "masked": {
                **base["masked"],
                "mean_reward": 103.5,
                "by_profile": {
                    "MINEUR": {"mean_reward": 103.0},
                    "RAIDEUR": {"mean_reward": 104.0},
                    "SCIENTIFIQUE": {"mean_reward": 103.5},
                },
                "by_tier": {"tier_0": 103.0, "tier_1": 104.0, "tier_2": 103.5, "tier_3": 103.5},
                "episode_rewards": [103.5] * 36,
            },
            "composite": 108.3,
        }
        ok_solid, reason_solid = is_candidate_better(solid, base)
        self.assertTrue(ok_solid, reason_solid)

    def test_expand_state_dict_for_schema_lossless_168_to_194(self) -> None:
        import torch
        from train_bot_ai import BotBrainNetV5, expand_state_dict_for_schema

        torch.manual_seed(11)
        src_model = BotBrainNetV5(hidden_dim=64, num_blocks=2, base_feature_dim=72, macro_action_dim=48).eval()
        src_sd = {k: v.clone() for k, v in src_model.state_dict().items()}

        # Build a native 194D / 55-action target model with matching hidden_dim=64, num_blocks=2
        dst_model = BotBrainNetV5(hidden_dim=64, num_blocks=2, base_feature_dim=84, macro_action_dim=55).eval()

        matched, total = expand_state_dict_for_schema(dst_model, src_sd)
        self.assertEqual(matched, total)

        # Feed the exact same v9 168D state projected to 194D -> ALL 48 original logits, Raid, Batch & Strategy match!
        st = SimPlanetState(profile=1, sub_type=2, metal=40_000.0, crystal=20_000.0, deut=10_000.0)
        v194_full = st.to_features()
        v168 = project_features(v194_full, target_feature_dim=168, target_action_dim=48, source_action_dim=55)
        v194 = project_features(v168, target_feature_dim=194, target_action_dim=55, source_action_dim=48)
        with torch.no_grad():
            x168 = torch.tensor([v168], dtype=torch.float32)
            x194 = torch.tensor([v194], dtype=torch.float32)
            logits_src, raid_src, bs_src, st_src = src_model(x168)
            logits_dst, raid_dst, bs_dst, st_dst = dst_model(x194)
            self.assertEqual(logits_dst.shape, (1, 55))
            self.assertTrue(torch.allclose(logits_src, logits_dst[:, :48], atol=1e-5))
            self.assertTrue(torch.allclose(raid_src, raid_dst, atol=1e-5))
            self.assertTrue(torch.allclose(bs_src, bs_dst, atol=1e-5))
            self.assertTrue(torch.allclose(st_src, st_dst, atol=1e-5))

    def test_v11_physics_v2_moon_lifeform_probes_and_battle_ffi_fixes(self) -> None:
        import random
        import numpy as np
        from battle_ffi import UNIT_STATS, BattleEngineFfi
        from benchmark_ai import eval_lifeform_probes, eval_moon_probes, is_candidate_better
        from ogame_sim import step_planet

        # 1. Exact ion_cannon cost (2000 M / 6000 C) & ship-only debris separation
        self.assertEqual(UNIT_STATS[405][3:6], (2000, 6000, 0))
        self.assertIn(214, UNIT_STATS)  # deathstar
        self.assertIn(219, UNIT_STATS)  # pathfinder
        self.assertIn(407, UNIT_STATS)  # small_shield_dome
        res = BattleEngineFfi().simulate({206: 20}, {401: 30}, (8, 8, 8), (6, 6, 6))
        self.assertEqual(res["def_ship_loss_mc"], 0.0)

        # 2. Fusion shuts off at 0 deuterium + no deut mine
        st_no_deut = SimPlanetState(
            profile=0, sub_type=1, metal=10_000, crystal=10_000, deut=0.0,
            levels=[10, 8, 0, 0, 12, 4, 4, 4, 4, 4, 4, 0, 0],
            techs={"energy_technology": 10},
        )
        self.assertEqual(st_no_deut.energy_max(), 0.0)

        # 3. Non-instant build queue: expensive mine stays pending across 1h tick and completes later
        st_q = SimPlanetState(
            profile=0, sub_type=1, metal=10_000_000, crystal=5_000_000, deut=1_000_000,
            levels=[25, 22, 20, 28, 0, 12, 12, 12, 2, 2, 2, 0, 0],
            max_fields=200,
        )
        step_planet(st_q, 0, random.Random(1))
        self.assertEqual(st_q.levels[0], 25, "Multi-hour build must not complete instantly in 1h")
        self.assertEqual(st_q.pending_bld_action, 0)
        for _ in range(15):
            step_planet(st_q, 47, random.Random(2))
        self.assertEqual(st_q.levels[0], 26, "Pending build must complete once build_busy_h drains to 0")
        self.assertEqual(st_q.pending_bld_action, -1)

        # 4. Moon & Lifeform probes + V11 Gate hard vetoes
        def dummy_good_policy(feats: list[float]):
            logits = np.zeros((55,), dtype=np.float32)
            logits[52] = 5.0  # lunar_base
            logits[49] = 4.0  # lf econ
            logits[48] = 3.0 if feats[73] < 0.99 else -100.0
            return logits, 0.0, 0.5, np.full((4,), 0.5, dtype=np.float32)

        mp = eval_moon_probes(dummy_good_policy, n_moons=12, horizon=24)
        self.assertEqual(mp["soft_locks"], 0)
        self.assertGreaterEqual(mp["lunar_base_built_pct"], 90.0)
        lp = eval_lifeform_probes(dummy_good_policy, n_planets=12, horizon=24)
        self.assertEqual(lp["pop_spam_violations"], 0)
        self.assertGreaterEqual(lp["lf_adoption_pct"], 90.0)

        base = {
            "raw": {"mean_reward": 50.0},
            "masked": {"mean_reward": 50.0, "valid_action_pct": 100.0, "energy_ok_pct": 95.0},
            "raid_corr": 0.96,
            "raid_mse": 0.04,
            "composite": 53.8,
        }
        cand_lock = {
            **base,
            "input_dim": 194,
            "action_dim": 55,
            "composite": 56.0,
            "masked": {**base["masked"], "mean_reward": 52.2},
            "moon_probes": {"soft_locks": 1, "lunar_base_built_pct": 100.0},
        }
        ok_lock, reason_lock = is_candidate_better(cand_lock, base)
        self.assertFalse(ok_lock)
        self.assertIn("soft_locks", reason_lock)

        cand_spam = {
            **base,
            "input_dim": 194,
            "action_dim": 55,
            "composite": 56.0,
            "masked": {**base["masked"], "mean_reward": 52.2},
            "lifeform_probes": {"pop_spam_violations": 2},
        }
        ok_spam, reason_spam = is_candidate_better(cand_spam, base)
        self.assertFalse(ok_spam)
        self.assertIn("pop_spam", reason_spam)

    def test_merge_replay_buffer_drops_action_blind_macros_and_preserves_v11(self) -> None:
        import gzip
        import json
        import tempfile
        from merge_replay_buffer import merge_replay_sources

        with tempfile.TemporaryDirectory() as td:
            src = os.path.join(td, "preprod.jsonl.gz")
            rep = os.path.join(td, "replay.jsonl.gz")
            f72 = [0.2] * 72
            f168 = [0.2] * 168
            f194_a = [0.2] * 72 + [0.25, 0.4, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 1.0, 0.1, 0.0, 0.0] + [1.0] * 55 + [0.5] * 55
            f194_b = [0.2] * 72 + [0.50, 0.4, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 1.0, 0.3, 0.0, 0.0] + [1.0] * 55 + [0.5] * 55
            f_raid_72 = [0.1] * 72
            f_raid_72[30] = 0.25

            rows = [
                {"kind": "macro", "features": f72, "action_bucket": 0},
                {"kind": "macro_transition", "features": f72, "next_features": f72, "action_bucket": 0, "reward": 0.4, "executed": True},
                {"kind": "macro", "features": f168, "action_bucket": 0},
                {"kind": "macro", "features": f194_a, "action_bucket": 52},
                {"kind": "macro", "features": f194_b, "action_bucket": 52},
                {"kind": "macro_transition", "features": f194_a, "next_features": f194_b, "action_bucket": 49, "reward": 0.4, "executed": True},
                {"kind": "macro_transition", "features": f194_a, "next_features": f72, "action_bucket": 49, "reward": 0.4, "executed": True},
                {"kind": "raid", "features": f_raid_72, "raid_target": 0.45, "won": 1, "real_features": True},
            ]
            with gzip.open(src, "wt", encoding="utf-8") as fh:
                for r in rows:
                    fh.write(json.dumps(r) + "\n")

            stats = merge_replay_sources(src, None, rep, rep, retention_days=14)
            self.assertEqual(stats["macro"], 3)
            self.assertEqual(stats["trans"], 1)
            self.assertEqual(stats["raid_real"], 1)
            self.assertEqual(stats["v11_194d"], 3)
            self.assertEqual(stats["v14_224d"], 1)

            with gzip.open(rep, "rt", encoding="utf-8") as fh:
                kept = [json.loads(line) for line in fh]
            self.assertEqual(len(kept), 5)
            macro_sv = sorted((r["feature_dim"], r["schema_version"], r["action_dim"]) for r in kept if r["kind"] == "macro")
            self.assertEqual(macro_sv, [(168, 9, 48), (194, 11, 55), (194, 11, 55)])
            raid_row = next(r for r in kept if r["kind"] == "raid")
            self.assertEqual(len(raid_row["features"]), 224)
            self.assertEqual(raid_row["schema_version"], 14)

    def test_v12_save_overflow_guard_cpu_gpu_parity(self) -> None:
        import torch
        from ogame_sim import SimPlanetState, compute_action_signals, valid_action_mask
        from ogame_vec_env import TorchOGameVecEnv

        # Planet with metal & crystal >= 95% of storage AND another legal action (unit/building):
        # legal[47] (save_resources) MUST be blocked on BOTH CPU scalar and GPU VecEnv!
        st_full = SimPlanetState(
            profile=0,
            sub_type=1,
            metal=9600.0,
            crystal=9600.0,
            deut=2000.0,
            levels=[10, 10, 8, 16, 0, 0, 0, 0, 2, 2, 1, 0, 0],
            max_fields=180,
        )
        # Verify storage cap is 10,000 (store level 0) so 9600/10000 = 0.96 >= 0.95
        leg_cpu, _ = compute_action_signals(st_full)
        self.assertEqual(leg_cpu[47], 0.0, "CPU legal[47] must be blocked when metal+crystal >= 95% and another action is legal")
        self.assertFalse(valid_action_mask(st_full)[47])

        device = torch.device("cuda" if torch.cuda.is_available() else "cpu")
        vec = TorchOGameVecEnv.from_sim_states([st_full], device=device)
        vm = vec.valid_action_mask().cpu()
        self.assertFalse(bool(vm[0, 47].item()), "VecEnv valid_action_mask[47] must match CPU save_overflow_guard")

    def test_lot1_storage_level_cap_cpu_gpu_parity(self) -> None:
        import torch
        from ogame_sim import SimPlanetState, compute_action_signals
        from ogame_vec_env import TorchOGameVecEnv

        # Late-game planet (econ_lvl = 40.0 -> cap 22) with metal_store = 15 MUST allow upgrading metal_store (idx 5)
        st_late = SimPlanetState(
            profile=0,
            sub_type=1,
            metal=120_000_000.0,
            crystal=120_000_000.0,
            deut=50_000_000.0,
            levels=[44, 38, 38, 0, 18, 15, 15, 15, 10, 12, 14, 7, 5],
            max_fields=280,
        )
        leg_cpu, _ = compute_action_signals(st_late)
        self.assertEqual(leg_cpu[5], 1.0, "CPU must allow metal_store upgrade beyond lvl 15 at econ_lvl=40")

        device = torch.device("cuda" if torch.cuda.is_available() else "cpu")
        vec = TorchOGameVecEnv.from_sim_states([st_late], device=device)
        vm = vec.valid_action_mask().cpu()
        self.assertTrue(bool(vm[0, 5].item()), "VecEnv must allow metal_store upgrade beyond lvl 15 at econ_lvl=40")

        # Ultra-late capped planet (econ_lvl = 40.0 -> cap 22) with metal_store = 22 MUST block idx 5
        st_capped = SimPlanetState(
            profile=0,
            sub_type=1,
            metal=9_000_000_000.0,
            crystal=5_000_000_000.0,
            deut=1_000_000_000.0,
            levels=[44, 38, 38, 0, 18, 22, 15, 15, 10, 12, 14, 7, 5],
            max_fields=280,
        )
        leg_cap, _ = compute_action_signals(st_capped)
        self.assertEqual(leg_cap[5], 0.0, "CPU must block metal_store upgrade at econ_lvl=40 cap (22)")
        vec_cap = TorchOGameVecEnv.from_sim_states([st_capped], device=device)
        self.assertFalse(bool(vec_cap.valid_action_mask().cpu()[0, 5].item()))

    def test_v14_war_acs_empire_modules_224d_cpu_gpu_parity(self) -> None:
        import torch
        from bot_ai_schema import (
            SCHEMA_BASE_FEATURE_DIM,
            SCHEMA_FEATURE_DIM,
            SCHEMA_MACRO_ACTION_DIM,
            SCHEMA_STRATEGY_DIM,
            project_features,
        )
        from ogame_sim import SimPlanetState, compute_action_signals
        from ogame_vec_env import TorchOGameVecEnv
        from train_bot_ai import BotBrainNetV5, expand_state_dict_for_schema

        self.assertEqual(
            (SCHEMA_BASE_FEATURE_DIM, SCHEMA_MACRO_ACTION_DIM, SCHEMA_FEATURE_DIM, SCHEMA_STRATEGY_DIM),
            (104, 60, 224, 6),
        )
        st = SimPlanetState(
            profile=1,
            sub_type=1,
            metal=500_000.0,
            crystal=400_000.0,
            deut=200_000.0,
            levels=[20, 18, 16, 26, 6, 10, 10, 9, 10, 6, 10, 1, 0],
            techs={"astrophysics": 8, "combustion_drive": 5, "energy_technology": 12, "computer_technology": 6},
            combat_ships=60,
            solar_satellites=100,
            max_fields=240,
            ias_lvl=1,
            orion_lithium=50_000.0,
            orion_cc_lvl=2,
            orion_anomalies_ready=2,
            in_active_war=True,
            alliance_class=1,
            war_enemy_in_range=1.0,
            war_enemy_fleet_ratio=0.75,
            ally_under_attack=True,
            open_acs_union_available=True,
            war_damage_balance=0.35,
            planet_slot=12,
            empire_resource_surplus=0.5,
            sector_threat_density=0.4,
            event_research_speed=0.25,
            event_combat_debris_moon=0.2,
            event_expedition=0.3,
            has_custom_blueprint=True,
        )
        feats = st.to_features()
        self.assertEqual(len(feats), 224)
        self.assertEqual(feats[88], 1.0)
        self.assertAlmostEqual(feats[89], 1.0 / 3.0, places=5)
        self.assertEqual(feats[90], 1.0)
        self.assertEqual(feats[92], 1.0)
        self.assertEqual(feats[93], 1.0)
        self.assertEqual(feats[103], 1.0)
        self.assertEqual(len(project_features(feats, 204)), 204)
        self.assertEqual(len(project_features(feats, 194)), 194)

        leg_cpu, _ = compute_action_signals(st)
        for act in (55, 56, 57, 58, 59):
            self.assertEqual(leg_cpu[act], 1.0, f"CPU legal[{act}] must be 1.0")
        device = torch.device("cuda" if torch.cuda.is_available() else "cpu")
        vec = TorchOGameVecEnv.from_sim_states([st], device=device)
        diff = (vec.to_features()[0].cpu() - torch.tensor(feats, dtype=torch.float32)).abs().max().item()
        self.assertLess(diff, 1e-4, f"V14 224D CPU-GPU feature mismatch: {diff}")
        vm = vec.valid_action_mask().cpu()
        for act in (55, 56, 57, 58, 59):
            self.assertTrue(bool(vm[0, act].item()), f"GPU valid_action_mask[{act}] must be True")

        # Lossless weight transfer 194D/55/4/18D -> 224D/60/6/24D
        src = BotBrainNetV5(hidden_dim=128, num_blocks=2, base_feature_dim=84, macro_action_dim=55, strategy_dim=4).eval()
        dst = BotBrainNetV5(hidden_dim=128, num_blocks=2, base_feature_dim=104, macro_action_dim=60, strategy_dim=6).eval()
        self.assertEqual(len(src.tactical_indices), 18)
        self.assertEqual(len(dst.tactical_indices), 24)
        matched, total = expand_state_dict_for_schema(dst, src.state_dict())
        self.assertGreater(matched, 0)
        self.assertEqual(matched, len(src.state_dict()))

        v194 = project_features(feats, target_feature_dim=194, target_action_dim=55, source_action_dim=60)
        v224_from_194 = project_features(v194, target_feature_dim=224, target_action_dim=60, source_action_dim=55)
        with torch.no_grad():
            l_src, r_src, b_src, s_src = src(torch.tensor([v194], dtype=torch.float32))
            l_dst, r_dst, b_dst, s_dst = dst(torch.tensor([v224_from_194], dtype=torch.float32))
            self.assertEqual(l_dst.shape, (1, 60))
            self.assertEqual(s_dst.shape, (1, 6))
            self.assertTrue(torch.allclose(l_src, l_dst[:, :55], atol=1e-5))
            self.assertTrue(torch.allclose(r_src, r_dst, atol=1e-5))
            self.assertTrue(torch.allclose(b_src, b_dst, atol=1e-5))
            self.assertTrue(torch.allclose(s_src, s_dst[:, :4], atol=1e-5))


if __name__ == "__main__":
    unittest.main()
