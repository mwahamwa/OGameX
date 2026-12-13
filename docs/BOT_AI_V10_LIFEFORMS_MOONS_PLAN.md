# Bot AI Implementation Plan — Sanitation, Lifeforms, Moons & V11 Overhaul (Phases 1 / 1.5 / 2+3 / 4)

> [!TIP]
> **Roadmap & Quota Strategy (updated after [`BOT_AI_V11_AUDIT_AND_PHASE4_PLAN.md`](BOT_AI_V11_AUDIT_AND_PHASE4_PLAN.md)):**
> - **Phase 1 (DONE)** is 100% deterministic PHP (`BotLifeformService`, zero ONNX ABI change) and immediately eliminates housing/food spam.
> - **Phase 1.5 (REQUIRED BEFORE V10, `0 CU`)** fixes blocking bugs found in the deep audit (Gate test-set leakage, broken `168D -> 194D` `--compare` slicing, fail-open ARM64 Gate, `BenchmarkBotAi` testing `active` instead of `autonomous`, PHP `planetCount`/zeros/strategy skew, Rust FFI 48-action truncation & lock contention).
> - **Phases 2 + 3 (Merged into `v10`, `194D -> 55` actions):** Merging Lifeforms + Moons after Phase 1.5 requires only **one local RTX 5060 Ti training run (`0 CU`)** with lossless weight transfer and **one ARM64 Rust cross-compile**.
> - **Phase 4 (`v11` Deep Overhaul):** Upgrades the physics simulator (non-instant queues, real combat/defense value instead of unit count, pure OGame objective without `r_invest` bribes, multi-speed curriculum), cleans auxiliary heads & live deferred trajectories, and enforces the full statistical Gate V11 + Live Canary.

---

## 0. Final Scope: Neural Network vs Deterministic PHP

| Domain | Inside Neural Net? | Exact Responsibility |
|---|---|---|
| **Economy, Mines, Tech, Fleet, Defense, Save (`0..47`)** | **YES (`v9` live)** | Strategic selection + in-graph `-1000` legal masking |
| **Lifeforms (`48..51`)** | **YES (Phase 2)** | **4 macro actions** (`unlock_pop`, `econ_building`, `tech_econ`, `tech_fleet`); exact per-species/ROI/artifact choice stays in PHP |
| **Moon Infrastructure (`52..54`)** | **YES (Phase 3)** | `lunar_base`, `sensor_phalanx`, `jump_gate` (`robot_factory` & `shipyard` already live in `0..47`) |
| **Fleetsave (`BotFleetsaveService`)** | **NO (PHP only)** | Critical survival invariant (0% error tolerance) |
| **Colonization Coordinates (`BotColonizationService`)** | **NO (PHP only)** | Fixed OGame slot physics (slots 8/15/1; AI already controls Astro, Colony Ship & `colonize_priority`) |
| **Moon Operations (`BotMoonService` non-build)** | **NO (PHP only)** | Jump Gate fleet transfers, Sensor Phalanx scans, Mission 9 moon destruction |

---

## Phase 1 — PHP Lifeforms Sanitation (`BotLifeformService`, 0 ML, Immediate Impact)

### Verified Audit (`2,795` Preprod `planet_lifeforms` rows + Code)
1. **Housing/Food Spam (Slots 1–2 at lv 51–60):** `BotTurnService::processBotLifeforms()` ([`BotTurnService.php#L2544-L2757`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotTurnService.php#L2544-L2757)) sorts buildings by ascending `slot_index` (`1..12`) and breaks on the first candidate costing `<= 50%` of current stockpiles. Live Preprod DB averages: Rock'tal S1/S2 **59.0 / 59.7** (**8.75T population** = **17,500x** the maximum `500M` OGame Slot-18 threshold in [`LifeformService.php#L52`](file:///home/toor/ogamex_preprod/app/Services/LifeformService.php#L52)), Mechas **51.4 / 57.0**, Kaelesh **50.6 / 50.6**, while high-impact Slots 11–12 stall at **0.4–2.0**.
2. **`save_resources` Sabotage (`v9`):** [`BotTurnService.php#L1027`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotTurnService.php#L1027) ignores `$shouldSaveResources` and drains up to `50%` (building) + `40%` (tech) of stockpiles while `v9` was saving for a mine, Astro, or Nanite.
3. **Zero Energy Guard:** [`BotTurnService.php#L2616`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotTurnService.php#L2616) ignores [`LifeformService::getBuildingEnergyCost()`](file:///home/toor/ogamex_preprod/app/Services/LifeformService.php#L662) and energy deficit state.
4. **Fixed `1 -> 18` Native-Only Tech Order:** No ROI ranking (`+prod/h` per resource) and never calls `swapTechWithArtifacts()` (`200/400/600` artifacts) for cross-species OGame builds.
5. **Species-Wipe Risk & Engine Bug Found:**
   - [`BotTurnService.php#L2577`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotTurnService.php#L2577) calls `chooseSpecies()` upon discovering the specialty species even on already-developed Humans planets, wiping `buildings=[]` and `techs=[]` to zero ([`LifeformService.php#L152-L153`](file:///home/toor/ogamex_preprod/app/Services/LifeformService.php#L152-L153)).
   - Engine bug in [`LifeformBuildingObjects.php#L81`](file:///home/toor/ogamex_preprod/app/GameObjects/LifeformBuildingObjects.php#L81): Rock'tal Slot 11 (`mineral_research_centre`) declares `'mine_production'`, whereas [`LifeformService.php#L1520-L1558`](file:///home/toor/ogamex_preprod/app/Services/LifeformService.php#L1520-L1558) and [`GameObjectProduction.php#L617-L619`](file:///home/toor/ogamex_preprod/app/GameObjects/Models/Fields/GameObjectProduction.php#L617-L619) only apply `'all_mine_production'` (bonus silently `0%`).

### Tasks
- [x] **Create `Modules/Bots/app/Services/BotLifeformService.php`**:
  - `selectOptimalSpecies()` with **anti-wipe guard** (only convert Humans -> specialty species when invested Lifeform building/tech level sum `< 8`; new colonies adopt the specialty species immediately).
  - `computePopulationUnlockTarget()` enforcing strict tier caps against `LifeformService::TECH_SLOT_THRESHOLDS` (`T1/T2/T3` + `20%` buffer), targeting only the actual bottleneck (`S1/S9/S11` housing, `S2` food, `S4/S10` schools, `S12` modulator).
  - `rankBuildingCandidatesByRoi()` & `rankTechCandidatesByRoi()` sorted by real ROI (`+prod/h` or profile combat/expedition weight per cost), requiring `getBuildingEnergyCost() <=` net energy margin and `$shouldSaveResources === false`.
  - `selectBestCrossSpeciesTech()` + `swapTechWithArtifacts()` using discovered species & artifacts (`200/400/600`) for profile-optimal slots (`MINER`: Rock'tal mines + Human S8 `plasma_igniters` + S18 `class_bonus`; `RAIDER`: Mechas combat/ship boosts; `SCIENTIST`: Kaelesh expeditions/research).
  - Expose `evaluateLifeformState()` and `executeMacroAction()` cleanly for Phase 2 (`0` extra SQL via `LifeformService::preloadForPlanets()`).
- [x] **Update [`BotTurnService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotTurnService.php)**: delegate `processBotLifeforms()` to `BotLifeformService`, passing `$shouldSaveResources`.
- [x] **Fix [`LifeformBuildingObjects.php#L81`](file:///home/toor/ogamex_preprod/app/GameObjects/LifeformBuildingObjects.php#L81)**: change `'mine_production'` -> `'all_mine_production'` (or alias in `LifeformService::getPlanetBonuses()`).
- [x] **Create `tests/Feature/BotLifeformServiceTest.php`**: verify pop cap stops S1/S2 spam, energy check, `$shouldSaveResources` compliance, anti-wipe guard, cross-species + artifact swaps, and `mineral_research_centre` bonus activation.

### Validation
```bash
d-cs && d-rector app/GameObjects/LifeformBuildingObjects.php Modules/Bots/app/Services/BotLifeformService.php Modules/Bots/app/Services/BotTurnService.php
d-stan app/GameObjects/LifeformBuildingObjects.php Modules/Bots/app/Services/BotLifeformService.php Modules/Bots/app/Services/BotTurnService.php
d-artisan optimize:clear && d-test --filter "BotLifeformServiceTest|LifeformServiceTest|BotAiFfiTest" && d-cleanup && d-reload
```

---

## Phase 1.5 — Foundation Sanitation & Multi-ABI Hardening (`0 CU`, Backward-Compatible with `v9`) — ✅ DONE

> Full audit evidence in [`BOT_AI_V11_AUDIT_AND_PHASE4_PLAN.md`](BOT_AI_V11_AUDIT_AND_PHASE4_PLAN.md). Must land **before** training `184D/194D` so Gate comparisons, replay buffers, Rust FFI, and live PHP features are sound.

### Tasks
- [x] **Shared Versioned Schema (`ml/bot_ai_schema.json` + `ml/bot_ai_schema.py`):** single source of truth for `schema_version`, `base_feature_dim`, `macro_action_dim`, `feature_dim`, `tactical_indices`, `project_features()` (lossless cross-schema Gate `--compare` across `72/168/184/194D`), and PHP ↔ Python Golden Vector parity tests.
- [x] **PHP Skew, Strategy Isolation & Export Fixes:**
  - [`BotAiFfiService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotAiFfiService.php): count planets only (`allPlanets()`) for `[37, 38, 66]`; separate `$incomingThreat` from raid queries so `[27]` is live and `[72..167]` are never zeroed on macro exports; keep raid `predict()` isolated from `self::$lastStrategy` / `self::$lastAux`; unify defense caps with `BotTurnService`; check `bot_ai_abi_version()` & `bot_ai_action_dim()`.
  - [`BotTurnService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotTurnService.php) & [`BotCombatService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotCombatService.php): pass live `$incomingThreat` to macro AI; guard `allocateCombatEscort()` so `shadow` mode stays strictly read-only; stop mapping unmapped actions to bucket `0` (`metal_mine`); log `save_resources` (47) transitions with `mode` / `source` / `schema_version`.
  - [`ExportBotAiDataset.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Console/Commands/ExportBotAiDataset.php) & [`ml/merge_replay_buffer.py`](file:///home/toor/ogamex_preprod/ml/merge_replay_buffer.py): preserve schema dims (`64/72/168/184/194`), stop right-padding 72D macro rows into fake 168D, skip unmapped actions, use PID-scoped temp files.
  - [`BenchmarkBotAi.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Console/Commands/BenchmarkBotAi.php): benchmark real configured mode (`autonomous` by default, `--mode=`, `--strict` returning non-zero exit code on FFI/safety/SQL/raid failure).
- [x] **Rust FFI v3 ([`rust/bot_ai_ffi/src/lib.rs`](file:///home/toor/ogamex_preprod/rust/bot_ai_ffi/src/lib.rs)):** dynamic `bot_ai_input_dim()` + `bot_ai_action_dim()` (`48/52/55`, zero silent truncation), release `Mutex` before `plan.run()` (clone `Arc`), reload on `(path, mtime, size)` change, `ABI_VERSION = 3`.
- [x] **Leak-Free Gate & Training Sanitation ([`ml/benchmark_ai.py`](file:///home/toor/ogamex_preprod/ml/benchmark_ai.py), [`ml/train_bot_ai.py`](file:///home/toor/ogamex_preprod/ml/train_bot_ai.py)):** disjoint seeds (`VAL_SEED=20261` vs `GATE_SEED=99901`), per-episode RNG, cross-schema projection in `--compare`, paired bootstrap 95% CI + per-profile/tier regression vetoes, Common Random Numbers in `ExIt`, `best_raid_state` restoration across passes, and generic `expand_state_dict_for_schema()` weight-transfer helper.
- [x] **Fail-Closed & Atomic Ops Scripts ([`scripts/run_colab_cli_training.sh`](file:///home/toor/ogamex_preprod/scripts/run_colab_cli_training.sh), [`scripts/bot_ai_batch.sh`](file:///home/toor/ogamex_preprod/scripts/bot_ai_batch.sh), [`scripts/auto_train_if_due.sh`](file:///home/toor/ogamex_preprod/scripts/auto_train_if_due.sh)):** shared `flock`, staging download before Gate, fail-closed when verdict missing, atomic `.onnx` + `.champion.pt` promotion & rollback, provenance `bot_brain.meta.json`, `--strict` PHP gate check, fail-closed CU budget guard + `H100` rate, accurate ledger status badge.

---

## Phase 2 — Lifeforms in Neural AI (`Bot AI v10` : `184D -> 52` Actions)

*(If merging Phases 2 + 3 to save a training run, target `194D -> 55` directly.)*

### Neural ABI (`+8` state, `+4` actions = `80 + 52*2 = 184D`)
- **Base features (`[72..79]`)**:
  - `72`: `has_lifeform` (`0/1`)
  - `73`: `lf_unlocked_slots / 18.0`
  - `74`: `lf_pop_bottleneck` (pop/food deficit blocking next tier slot)
  - `75`: `lf_metal_bonus`, `76`: `lf_crystal_bonus`, `77`: `lf_deut_bonus`
  - `78`: `lf_combat_exp_bonus` (normalized sum of fleet/expedition Lifeform bonuses)
  - `79`: `lf_best_roi_vs_mine_ratio` (lets the network trade off high-level standard mines vs Lifeforms)
- **Macro actions (`48..51`)**:
  - `48`: `lifeform:unlock_pop` (masked when all target slots are unlocked)
  - `49`: `lifeform:econ_building` (highest-ROI Lifeform econ/energy/storage building)
  - `50`: `lifeform:tech_econ` (highest-ROI unlocked econ/energy/research Lifeform tech)
  - `51`: `lifeform:tech_fleet` (highest-ROI unlocked combat/ship/expedition/class Lifeform tech)

### Tasks
- [ ] **[`rust/bot_ai_ffi/src/lib.rs`](file:///home/toor/ogamex_preprod/rust/bot_ai_ffi/src/lib.rs)**: detect `output_action_dim` dynamically on ONNX load (export `bot_ai_action_dim()` alongside `bot_ai_input_dim()`), supporting `72/168/184/194` inputs and `48/52/55` outputs with full `v7/v8/v9` backward compatibility.
- [ ] **[`BotAiFfiService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotAiFfiService.php)** & **[`BotTurnService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotTurnService.php)**:
  - Feed `BotLifeformService::evaluateLifeformState()` into `evaluatePlanetActionState()` (`0` extra SQL via `preloadForPlanets()`).
  - Map `lifeform:*` buckets in `buildAutonomousActions()` and execute via `BotTurnService::executeAction()`.
  - When `ai_mode === 'autonomous'`, skip build/tech upgrades in post-pass `processBotLifeforms()` (keep only species adoption, galaxy discoveries, and opportunistic artifact swaps).
- [ ] **[`ml/ogame_sim.py`](file:///home/toor/ogamex_preprod/ml/ogame_sim.py)** & **[`ml/ogame_vec_env.py`](file:///home/toor/ogamex_preprod/ml/ogame_vec_env.py)**: add OGameX Lifeform physics (`getBuildingPrice`, `getTechPrice`, pop/tier `1..18` thresholds, LF building energy, production `%` bonuses) and actions `48..51`.
- [ ] **[`ml/train_bot_ai.py`](file:///home/toor/ogamex_preprod/ml/train_bot_ai.py)** & **[`ml/benchmark_ai.py`](file:///home/toor/ogamex_preprod/ml/benchmark_ai.py)**: expand `BotBrainNetV5` (`N_FEATURES`, `N_ACTIONS`) with lossless `v9 -> v10` weight transfer (zero-init new columns, Raid tower preserved), train locally on RTX 5060 Ti (`0 CU`), and run 7-day tournament **`v10` vs `v9`**.
- [ ] Update [`scripts/run_colab_cli_training.sh`](file:///home/toor/ogamex_preprod/scripts/run_colab_cli_training.sh), `ml/tests/`, and [`tests/Feature/BotAiFfiTest.php`](file:///home/toor/ogamex_preprod/tests/Feature/BotAiFfiTest.php).

### Validation
- `cargo test` (`rust/bot_ai_ffi`), `python3 -m unittest discover -s ml/tests -v`.
- 7-day tournament proves `v10 > v9` in `account_points` & `prod/h`, `100%` raw acceptance, Raid preserved.
- PHP QA + `BotAiFfiTest` + `d-cleanup` + `bot:benchmark-ai --bots=20` (`0` SQL), plus `./scripts/build_rust_arm64.sh --push` when deploying to `.196`.

---

## Phase 3 — Moons in Neural AI (`+3` Actions `52..54` -> `194D / 55` Actions)

### Neural ABI (`+4` state, `+3` actions = `84 + 55*2 = 194D`)
- **Base features (`[80..83]`)** (`is_moon` already at `[57]`, `usedFields / maxFields` at `[7]`):
  - `80`: `lunar_base_level / 15.0`
  - `81`: `sensor_phalanx_level / 12.0`
  - `82`: `jump_gate_level / 3.0`
  - `83`: `empire_moon_count / 10.0`
- **Moon building actions (`52..54`)**:
  - `52`: `build_building:lunar_base`
  - `53`: `build_building:sensor_phalanx`
  - `54`: `build_building:jump_gate`
  - *(Note: `robot_factory` [8] and `shipyard` [9] already exist for moons in `0..47`.)*

### Critical Moon Invariants
1. **Field-Deadlock Prevention:** Moons start with `maxFields = 1`, and `lunar_base` uses `1` field to grant `3` (`+2` net). Whenever `remainingFields <= 1` on a moon, **only `lunar_base` may be legal** — strictly block `robot_factory`, `shipyard`, `sensor_phalanx`, and `jump_gate` from consuming the last free field.
2. **Planet vs Moon Masking:** Mask `52..54` to `0.0` on non-moon planets; mask all mines, power plants, research labs, terraformers, and `48..51` (Lifeforms) to `0.0` on moons.
3. **OGame Requirements:** `sensor_phalanx` requires `lunar_base >= 1`; `jump_gate` requires `lunar_base >= 1` + `hyperspace_technology >= 7` (practically gated to `empire_moon_count >= 2 && jump_gate === 0` or higher cap if desired).
4. **Retain [`BotMoonService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotMoonService.php) Ops:** Keep `processBotJumpGateTransfers()`, `processBotPhalanxScans()`, and `processMoonDestruction()` 100% deterministic in PHP; bypass only `processMoonInfrastructure()` when `ai_mode === 'autonomous'`.

### Tasks
- [ ] **[`BotAiFfiService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotAiFfiService.php)**: add `52..54` to `MACRO_ACTIONS` / `BUILDING_BUCKETS`, strict moon anti-deadlock checks in `isBuildingCandidateAllowed()`, and features `80..83`.
- [ ] **[`BotTurnService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotTurnService.php)** & **[`BotMoonService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotMoonService.php)**: evaluate `$playerService->planets->allMoons()` in the AI loop when `autonomous`, and skip `processMoonInfrastructure()`.
- [ ] **[`ml/ogame_sim.py`](file:///home/toor/ogamex_preprod/ml/ogame_sim.py)**, **[`ml/ogame_vec_env.py`](file:///home/toor/ogamex_preprod/ml/ogame_vec_env.py)**, **[`ml/train_bot_ai.py`](file:///home/toor/ogamex_preprod/ml/train_bot_ai.py)**, **[`ml/benchmark_ai.py`](file:///home/toor/ogamex_preprod/ml/benchmark_ai.py)**: add moon curriculum scenarios (`lunar_base -> robot_factory -> sensor_phalanx / jump_gate`), anti-deadlock tests, tournament eval, and lossless weight transfer.
- [ ] **Tests:** update [`BotMoonAndDestructionTest.php`](file:///home/toor/ogamex_preprod/tests/Feature/BotMoonAndDestructionTest.php), [`BotPhalanxAndJumpGateTest.php`](file:///home/toor/ogamex_preprod/tests/Feature/BotPhalanxAndJumpGateTest.php), [`BotAiFfiTest.php`](file:///home/toor/ogamex_preprod/tests/Feature/BotAiFfiTest.php), and `ml/tests/`.

### Validation
- Zero moons soft-locked at `0` free fields; PHPUnit verifies autonomous `lunar_base -> robot_factory -> sensor_phalanx / jump_gate` progression.
- `BotAiFfiTest`, `BotMoonAndDestructionTest`, `BotPhalanxAndJumpGateTest`, `ml/tests`, and `cargo test` all pass; `bot:benchmark-ai --strict` reports `0` SQL & 7-day tournament passes.

---

## Phase 4 — Bot AI `v11` Deep Overhaul (Physics v2, Clean Training, Statistical Gate & Live Canary)

> Detailed rationale & audit findings in [`BOT_AI_V11_AUDIT_AND_PHASE4_PLAN.md`](BOT_AI_V11_AUDIT_AND_PHASE4_PLAN.md).

### Lot 4.1 — Outcome-Pure Physics Simulator v2 (`ogame_sim.py` & `ogame_vec_env.py`)
- [ ] Fix `step()` execution order: validate & debit action at `t` **before** simulating hour `t -> t+1` (eliminates false `-0.35` invalid penalties after enemy raids).
- [ ] Real non-instant build, research, and shipyard queues (level/production applies upon completion; include early-game `max(4 - lvl/2, 1)` divisor, true IRN, Discoverer `-25%`).
- [ ] Replace raw unit/defense counts with real fleet combat power, cargo capacity, structure value, and raid combat losses (eliminates Light Fighter / Rocket Launcher arbitrage).
- [ ] Remove `r_invest` spending bribes in favor of pure OGame multi-horizon growth (weighted account points + net prod/h - real overflow/raid/blackout losses).
- [ ] Exact Gameforge mechanics: Fusion zero-deut shutoff, additive Plasma + Collector bonuses, multi-speed curriculum (`1x / 20x / 100x / 1000x`), realistic colony ramp-up, unified 4-tier + Moon + Lifeform curriculum across BC/DAgger/PPO, and `battle_ffi.py` unit/debris fixes (`ion_cannon`, Pathfinder/Reaper/Domes/Satellites, ship-only debris).

### Lot 4.2 — Clean V11 Training & Closed Live Loop (`train_bot_ai.py` + Trajectories)
- [ ] Remove broken clamped Gaussian PPO on `strategy[4]` (either couple into sim physics or keep clean lightweight supervision); couple `batch_scale` into sim unit batching and break the live self-echo loop.
- [ ] Align `gamma = 0.985` between `warmup_critic` and PPO, enable KL-anchor (`ref_model`) on fresh runs from Pass 2+, and mine hard Frigo/Bunker negatives for the Raid tower.
- [ ] Deferred completion-based live trajectory rewards (delta across ticks `t -> t+Δt`, not `+1ms`), fix raid report matching (`planet_type` + flights `> 2h`), and retire duplicate `ml/colab_api_runner.py`.

### Lot 4.3 — Statistical V11 Gate & Live Canary
- [ ] `216`-empire stratified tournament (`3 profiles × 3 sub-types × 4 tiers × 6 replicas`, `168h`, disjoint `seed=99901`) requiring paired bootstrap 95% CI lower bound `> 0` and median gain `>= +1.0%` (or major Raid surge with `<= 0.5%` econ drop).
- [ ] Hard vetoes: no `> -2.0%` drop on any Profile or Tier; `>= 99.5%` legal top-1; `>= 90%` energy OK; `1,200` shared FFI battles (`corr >= 0.92`, `mse <= 0.10`, `100%` Frigo/Bunker probes with `margin >= 0.50`); `24` Moon probes (`0` soft-locks) + `24` Lifeform probes (`0` housing/food spam); Python↔Rust ONNX parity `< 1e-4`; `bot:benchmark-ai --mode=autonomous --strict`.
- [ ] Post-deploy Live Canary check (1–2h Preprod/Prod live acceptance `>= 95%`, prod/h trajectory, attacker loss rate) with 1-command `.onnx` + `.champion.pt` rollback.

---

## Copy-Paste Launch Prompts (Next Sessions)

- **Phase 1.5 (Foundation Sanitation, 0 CU — required before V10):**
  > `Lis docs/BOT_AI_V11_AUDIT_AND_PHASE4_PLAN.md et docs/BOT_AI_V10_LIFEFORMS_MOONS_PLAN.md, puis exécute uniquement la Phase 1.5 (schéma partagé, skew PHP, Rust FFI v3, Gate sans fuite et scripts fail-closed).`
- **Quota-saver — Merge Phases 2 + 3 directly into `v10` (`194D -> 55`):**
  > `Lis docs/BOT_AI_V10_LIFEFORMS_MOONS_PLAN.md et implémente les Phases 2 et 3 ensemble directement en Bot AI v10 (194D -> 55 actions) avec un seul entraînement GPU RTX 5060 Ti et une seule compilation Rust.`
- **Phase 4 (`v11` Deep Overhaul):**
  > `Lis docs/BOT_AI_V11_AUDIT_AND_PHASE4_PLAN.md et docs/BOT_AI_V10_LIFEFORMS_MOONS_PLAN.md, puis implémente la Phase 4 (Simulateur Physique v2, Entraînement propre V11, Gate statistique 216 empires et Canari Live).`
