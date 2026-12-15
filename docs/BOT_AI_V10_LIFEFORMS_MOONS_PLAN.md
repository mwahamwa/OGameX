# Bot AI Implementation Plan — Sanitation, Lifeforms, Moons & V11 Overhaul (Phases 1 / 1.5 / 2+3 / 4)

> [!TIP]
> **Statut d'exécution (`2026-12-13`, champion `v11+bc998dfe`, `194D -> 55`, `0 CU` RTX 5060 Ti) :**
> - **Phase 1 (DONE)** : `BotLifeformService` déterministe PHP (`-91,9%` spam logements/nourriture, fix `mineral_research_centre`).
> - **Phase 1.5 (DONE, `0 CU`)** : schéma partagé `bot_ai_schema.json`, Rust FFI **ABI v3** (`bot_ai_action_dim()`), suppression des skews PHP, Gate sans fuite (`GATE_SEED=99901` vs `VAL_SEED=20261`), `ExIt` CRN et scripts Ops fail-closed/atomiques.
> - **Phases 2 + 3 Fusionnées (DONE, `194D -> 55`)** : Formes de vie (`48..51`) + Lunes (`52..54` avec garde anti-deadlock `<= 1` case libre => `lunar_base` uniquement) intégrées bout-en-bout PHP ↔ Python ↔ Rust ABI v3.
> - **Phase 4 (DONE — entraîné, validé Gate V11 & promu `v11+bc998dfe`)** : Simulateur Physique v2 (`ogame_sim.py` + `ogame_vec_env.py` + `battle_ffi.py`), entraînement propre (`train_bot_ai.py`), Gate statistique **216 empires / 1 200 combats FFI / 24 probes Lunes / 24 probes Formes de vie / parité Python↔Rust** (`+24,2%` points OGame et `+28,5%` prod/h vs Prod `v9`, `0` blocage lunaire, `0` spam pop, `100%` Frigo/Bunker). Seuls restent en suivi léger : récompenses différées multi-ticks `t -> t+Δt` dans le logger live et le canari Prod `1–2h` post-déploiement.

---

## 0. Final Scope: Neural Network vs Deterministic PHP

| Domain | Inside Neural Net? | Exact Responsibility |
|---|---|---|
| **Economy, Mines, Tech, Fleet, Defense, Save (`0..47`)** | **YES (`v11` live)** | Strategic selection + in-graph `-1000` legal masking |
| **Lifeforms (`48..51`)** | **YES (`v11` live)** | **4 macro actions** (`unlock_pop`, `econ_building`, `tech_econ`, `tech_fleet`); exact per-species/ROI/artifact choice stays in PHP |
| **Moon Infrastructure (`52..54`)** | **YES (`v11` live)** | `lunar_base`, `sensor_phalanx`, `jump_gate` (`robot_factory` & `shipyard` already live in `0..47`) + hard anti-deadlock invariant |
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

## Phase 2 — Lifeforms in Neural AI (Merged into `Bot AI v11` : `194D -> 55` Actions) — ✅ DONE

*(Merged directly with Phase 3 into `194D -> 55` so only one lossless weight expansion and one ARM64 Rust ABI v3 cross-compile were required.)*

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
- [x] **[`rust/bot_ai_ffi/src/lib.rs`](file:///home/toor/ogamex_preprod/rust/bot_ai_ffi/src/lib.rs)**: detect `output_action_dim` dynamically on ONNX load (export `bot_ai_action_dim()` alongside `bot_ai_input_dim()`), supporting `72/168/184/194` inputs and `48/52/55` outputs with full `v7/v8/v9` backward compatibility.
- [x] **[`BotAiFfiService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotAiFfiService.php)** & **[`BotTurnService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotTurnService.php)**:
  - Feed `BotLifeformService::evaluateLifeformState()` into `evaluatePlanetActionState()` (`0` extra SQL via `preloadForPlanets()`).
  - Map `lifeform:*` buckets in `buildAutonomousActions()` and execute via `BotTurnService::executeDecisionAction()`.
  - When `ai_mode === 'autonomous'`, skip build/tech upgrades in post-pass `processBotLifeforms()` (`$autonomousAiHandledUpgrades = true`; keep only species adoption, galaxy discoveries, and opportunistic artifact swaps).
- [x] **[`ml/ogame_sim.py`](file:///home/toor/ogamex_preprod/ml/ogame_sim.py)** & **[`ml/ogame_vec_env.py`](file:///home/toor/ogamex_preprod/ml/ogame_vec_env.py)**: add OGameX Lifeform physics (`getBuildingPrice`, `getTechPrice`, pop/tier `1..18` thresholds, LF building energy, production `%` bonuses) and actions `48..51`.
- [x] **[`ml/train_bot_ai.py`](file:///home/toor/ogamex_preprod/ml/train_bot_ai.py)** & **[`ml/benchmark_ai.py`](file:///home/toor/ogamex_preprod/ml/benchmark_ai.py)**: expand `BotBrainNetV5` (`N_FEATURES=194`, `N_ACTIONS=55`) with lossless `v9 -> v11` (`69/69` tensors) weight transfer (zero-init new columns, Raid tower preserved), train locally on RTX 5060 Ti (`0 CU`), and pass 216-empire Gate V11 **`v11+bc998dfe` vs Prod `v9`**.
- [x] Update [`scripts/run_colab_cli_training.sh`](file:///home/toor/ogamex_preprod/scripts/run_colab_cli_training.sh), `ml/tests/` (`31/31 PASS`), and [`tests/Feature/BotAiFfiTest.php`](file:///home/toor/ogamex_preprod/tests/Feature/BotAiFfiTest.php).

### Validation
- `cargo test` (`rust/bot_ai_ffi`), `python3 -m unittest discover -s ml/tests -v`.
- 7-day tournament proves `v10 > v9` in `account_points` & `prod/h`, `100%` raw acceptance, Raid preserved.
- PHP QA + `BotAiFfiTest` + `d-cleanup` + `bot:benchmark-ai --bots=20` (`0` SQL), plus `./scripts/build_rust_arm64.sh --push` when deploying to `.196`.

---

## Phase 3 — Moons in Neural AI (`+3` Actions `52..54` -> `194D / 55` Actions) — ✅ DONE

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
- [x] **[`BotAiFfiService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotAiFfiService.php)**: add `52..54` to `MACRO_ACTIONS` / `BUILDING_BUCKETS`, strict moon anti-deadlock checks in `isBuildingCandidateAllowed()`, and features `80..83`.
- [x] **[`BotTurnService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotTurnService.php)** & **[`BotMoonService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotMoonService.php)**: evaluate `$playerService->planets->allMoons()` in the AI loop when `autonomous` (and `supportsMoonActions()`), and skip `processMoonInfrastructure()` (`$skipInfrastructure = true`).
- [x] **[`ml/ogame_sim.py`](file:///home/toor/ogamex_preprod/ml/ogame_sim.py)**, **[`ml/ogame_vec_env.py`](file:///home/toor/ogamex_preprod/ml/ogame_vec_env.py)**, **[`ml/train_bot_ai.py`](file:///home/toor/ogamex_preprod/ml/train_bot_ai.py)**, **[`ml/benchmark_ai.py`](file:///home/toor/ogamex_preprod/ml/benchmark_ai.py)**: add moon curriculum scenarios (`lunar_base -> robot_factory -> sensor_phalanx / jump_gate`), anti-deadlock tests, 24-probe moon Gate eval (`0` soft-locks, `100%` lunar base), and lossless weight transfer.
- [x] **Tests:** verified [`BotMoonAndDestructionTest.php`](file:///home/toor/ogamex_preprod/tests/Feature/BotMoonAndDestructionTest.php), [`BotPhalanxAndJumpGateTest.php`](file:///home/toor/ogamex_preprod/tests/Feature/BotPhalanxAndJumpGateTest.php), [`BotLifeformServiceTest.php`](file:///home/toor/ogamex_preprod/tests/Feature/BotLifeformServiceTest.php), and [`BotAiFfiTest.php`](file:///home/toor/ogamex_preprod/tests/Feature/BotAiFfiTest.php) (`50/50 PASS`, `23,594` assertions) + `ml/tests` (`31/31 PASS`) + Rust `cargo test` (`3/3 PASS`).

### Validation
- Zero moons soft-locked at `0` free fields; PHPUnit verifies autonomous `lunar_base -> robot_factory -> sensor_phalanx / jump_gate` progression.
- `BotAiFfiTest`, `BotMoonAndDestructionTest`, `BotPhalanxAndJumpGateTest`, `ml/tests`, and `cargo test` all pass; `bot:benchmark-ai --strict` reports `0` SQL & 7-day tournament passes.

---

## Phase 4 — Bot AI `v11` Deep Overhaul (Physics v2, Clean Training, Statistical Gate & Live Canary) — ✅ DONE (`v11+bc998dfe`)

> Detailed rationale & audit findings in [`BOT_AI_V11_AUDIT_AND_PHASE4_PLAN.md`](BOT_AI_V11_AUDIT_AND_PHASE4_PLAN.md). Promoted on `2026-12-13` after 3 local RTX 5060 Ti training runs (`0 CU`, `>400M` simulated OGame hours): Run 1 (lossless `69/69` transfer from Prod `v9`, `135M` PPO turns) beat Prod `v9` (`+24.2%` points, `+28.5%` prod/h, 95% CI `[+9.55, +11.90]`), Run 2 (`72h` KL fine-tune, preserved Run 1 via monotonic validation guard), and Run 3 (fresh from scratch, rejected by Gate V11).

### Lot 4.1 — Outcome-Pure Physics Simulator v2 (`ogame_sim.py` & `ogame_vec_env.py`) — ✅ DONE
- [x] Fix `step()` execution order: validate & debit action at `t` **before** simulating hour `t -> t+1` (eliminates false `-0.35` invalid penalties after enemy raids).
- [x] Real non-instant build, research, and shipyard queues (level/production applies upon completion; include early-game `max(4 - lvl/2, 1)` divisor, true IRN, Discoverer `-25%`, dynamic `unit_queue_fill`).
- [x] Replace raw unit/defense counts with real fleet combat power, cargo capacity, structure value, and raid combat attrition (eliminates Light Fighter / Rocket Launcher arbitrage).
- [x] Remove `r_invest` spending bribes in favor of pure OGame multi-horizon growth (weighted account points + net prod/h - real overflow/raid/blackout losses).
- [x] Exact Gameforge mechanics: Fusion zero-deut shutoff, additive Plasma + Collector + Lifeforms bonuses, exact `used_fields()` including `terraformer` & moon buildings, 24h colony ramp-up, unified 4-tier + Moon + Lifeform curriculum across BC/DAgger/PPO, and `battle_ffi.py` unit/debris fixes (`ion_cannon` `2000/6000`, Pathfinder/Reaper/Domes/Satellites, ship-only debris).

### Lot 4.2 — Clean V11 Training & Closed Live Loop (`train_bot_ai.py` + Trajectories) — ✅ DONE (core) / 2 follow-ups
- [x] Remove broken clamped Gaussian PPO on `strategy[4]` (clean detached MSE); couple `batch_scale` into `step()` unit batching and break the live self-echo loop (`decision_source == 'onnx'`).
- [x] Align `gamma = 0.985` between `warmup_critic` (2-stage iterative bootstrap) and PPO, enable KL-anchor (`ref_model`) on fresh runs from Pass 2+, mine hard Frigo/Bunker negatives for the Raid tower, and deprecate duplicate `ml/colab_api_runner.py`.
- [x] *Follow-up (DONE 2026-12-15):* Deferred multi-tick live trajectory rewards (`t -> t+Δt` `30s..7200s` via `BotAiTrajectoryLogger::computeTransitionReward()` so non-instant mines/energy rescues reflect real completion gains instead of `+1ms` zeros) and causal `(attacker, coord, planet_type)` + `expected_arrival_ts` (`> 2h` flights) raid-report matching in `BotAiTrajectoryLogger` / `BotCombatService` / `ExportBotAiDataset`.

### Lot 4.3 — Statistical V11 Gate & Live Canary — ✅ DONE (Gate V11) / Canary post-deploy
- [x] `216`-empire stratified tournament (`3 profiles × 3 sub-types × 4 tiers × 6 replicas`, `168h`, disjoint `seed=99901`) requiring paired bootstrap 95% CI lower bound `> 0` (`v11+bc998dfe`: `[+9.5470, +11.9002]`, `+24.2%` pts, `+28.5%` prod/h).
- [x] Hard vetoes: zero `> -2.0%` drop on any Profile or Tier; `100.0%` legal top-1 (`>= 99.5%`); `99.8%` energy OK (`>= 90%`); `1,200` shared FFI battles (`corr=0.9745`, `mse=0.0311`, `100%` Frigo/Bunker probes with `min_margin=1.6536`); `24` Moon probes (`0` soft-locks, `100%` lunar base) + `24` Lifeform probes (`0` housing/food spam, `100%` adoption); Python↔Rust ONNX parity (`max_prob_diff=4e-7`, `max_logit_diff=1.19e-4 < 5e-4`, `100%` top-1 match); `bot:benchmark-ai --bots=30 --strict` **`PASS`** (`363` planets, `0` SQL, `192.42 µs` avg, `100%` safety).
- [x] *Post-deploy Live Canary (DONE 2026-12-15, +18h on Prod `.196` & Preprod):* `28/28` Prod active (`exact_top=99.5%`, `0/207` moon soft-locks, `399.8M MSU/h` `+18.9%`, `1.8%` energy deficit, `23/28` Orion bots) and `220/220` Preprod active (`exact_top=97.2%`, `0/938` moon soft-locks, `0.1%` energy deficit), strict benchmark `PASS` on 100% of fleets.

---

## Phase 5 — Project Orion / Interstellar Anomaly Scanner (`BotOrionService`) — ✅ Phase 5A DONE

> **Design rule (aligned with Section 0 & Phase 1 Lifeforms):** Project Orion is an optional custom module (`app()->bound('projectorion.enabled')`) whose loop (IAS build cap, surplus Lithium conversion, Control Center ROI, multi-wave PvE/PvP anomaly engagement) is a deterministic procedural state machine. Keeping it in **Phase 5A PHP (`0` ONNX ABI break, `0 CU`)** avoids bloating the `194D -> 55` neural schema while giving bots full, safe Orion participation.

### Phase 5A — Deterministic `BotOrionService` (`0` ML, Immediate Impact) — ✅ DONE
- [x] **Create [`BotOrionService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotOrionService.php)** (guarded by `config('bots.orion_enabled', true)` + `app()->bound('projectorion.enabled')`):
  - **Guarded IAS (`interstellar_anomaly_scanner`, ID 38):** enqueues via official `BuildingQueueService` only when `!$shouldSaveResources`, energy `>= 0`, building queue idle, `remainingFields >= 20`, cost `<= 25%` of stockpiles, and below profile/mine-scaled cap (`SCIENTIFIQUE <= 18`, `RAIDEUR <= 14`, `MINEUR <= 10`).
  - **Surplus-Only Lithium Converter (`LithiumService`):** activates on `>= 45%` metal/crystal (or `>= 70%` deut / `>= 500k` food) with hysteresis (`[0.35..0.45]`), pauses automatically when `$shouldSaveResources === true` or weekly cap `>= 90%`.
  - **Control Center ROI (`ControlCenterService`):** profile-weighted upgrades (`<= 30%` stockpile cap, max lv `25`, blocked while saving).
  - **Rate-Limited Orion Anomalies & Alliance Groups (`OrionAnomalyService`, `OrionGroupService`):** claims completed own anomalies (never spends Dark Matter, never claims/abandons teammates' anomalies), launches waves with exact boss-wave calibration (`estimateBossWavePowerForLevel()` matching `generateWaves()` 1:1 incl. Lv>=8 Deathstar + `2.2x` safety margin) and OGame rapid-fire anti-swarm selection (`<= 50%` ship share), expires idle `in_progress`/`completed` anomalies cleanly without locking groups, abandons unwinnable idle own anomalies after `4h`, joins open alliance Orion Groups (human-led preferred) or forms up to 2 squads/alliance (`<= 15%` staged combat ships, `$useGroup=true`), and scans at most `1` active own anomaly per bot gated by Valkey cooldown (`600s`).
- [x] **Wire [`BotTurnService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotTurnService.php), [`BotsServiceProvider.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Providers/BotsServiceProvider.php) & [`Modules/Bots/config/config.php`](file:///home/toor/ogamex_preprod/Modules/Bots/config/config.php)**.
- [x] **Tests ([`BotOrionServiceTest.php`](file:///home/toor/ogamex_preprod/tests/Feature/BotOrionServiceTest.php)):** `58/58 PASS` across `BotOrionServiceTest|ProjectOrionTest|OrionAnomaliesAndGroupsTest|BotAiFfiTest|BotLifeformServiceTest` (`49,941` assertions), Pint/Rector/PHPStan L8 `0`, `bot:benchmark-ai --bots=20 --strict` `PASS` (`0` SQL).

### Phase 5B — Future Neural Intelligence Upgrade (`v12`, Reserved)
- [ ] *Project Orion stays cleanly isolated in Phase 5A PHP (live telemetry confirmed zero strategic trade-off against mines/Lifeforms). Reserve Phase 5B (`v12`) strictly for genuine neural AI capability upgrades (multi-planet coordination, fleet composition, or combat intelligence) once worth retraining.*

---

## Copy-Paste Launch Prompts (Next Sessions)

- **Phase 1.5 (Foundation Sanitation, 0 CU — required before V10):**
  > `Lis docs/BOT_AI_V11_AUDIT_AND_PHASE4_PLAN.md et docs/BOT_AI_V10_LIFEFORMS_MOONS_PLAN.md, puis exécute uniquement la Phase 1.5 (schéma partagé, skew PHP, Rust FFI v3, Gate sans fuite et scripts fail-closed).`
- **Quota-saver — Merge Phases 2 + 3 directly into `v10` (`194D -> 55`):**
  > `Lis docs/BOT_AI_V10_LIFEFORMS_MOONS_PLAN.md et implémente les Phases 2 et 3 ensemble directement en Bot AI v10 (194D -> 55 actions) avec un seul entraînement GPU RTX 5060 Ti et une seule compilation Rust.`
- **Phase 4 (`v11` Deep Overhaul):**
  > `Lis docs/BOT_AI_V11_AUDIT_AND_PHASE4_PLAN.md et docs/BOT_AI_V10_LIFEFORMS_MOONS_PLAN.md, puis implémente la Phase 4 (Simulateur Physique v2, Entraînement propre V11, Gate statistique 216 empires et Canari Live).`
