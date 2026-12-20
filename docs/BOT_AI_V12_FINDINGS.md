# Bot AI v12 — Findings log (2026-12-19 audit)

Source: Prod `.196` (28 bots) + Preprod (220 bots) `bots.log`, DB audits, `/diagnose-bots`. Use this as the input list for v12 (schema/sim/reward). Re-run `/diagnose-bots` section 6 before trusting numbers.

## 1. `save_resources` (bucket 47) — ~80% of Prod decisions
- ~54% **forced** (`legal_candidates=1`, mostly moons: only lunar base/phalanx/jump gate possible) — not an AI choice.
- ~32% **free choice by the model** (always its own top bucket, `ai_prob` often 0.2–0.5 = hesitation, 150 cases at 1.0).
- Of free saves (1008 sampled): **61% with metal AND crystal storage >= 100%**, 71% with deut >= 100%; only 15% with stock < 25%. `saving_for_top_target` was never true.
- Docs: `BOT_AI_V11_AUDIT_AND_PHASE4_PLAN.md` — `r_invest` rewards raw spending; `save_resources` **is** logged in live `trajectories.jsonl` (see §8), but receives a risk-free `+0.15` reward instead of a deferred purchase-linked reward.
- **Done (PHP, `9b3540a4`)**: `legal[47]` blocked when metal+crystal fill >= 95% and another action is legal (`bots.save_overflow_guard`). Telemetry: `is_moon`, `saving_for_top_target`, `fill{m,c,d}`, `save_target`, `save_progress` (0.05 = cost above storage), `unreachable_targets`.
- **v12 TODO**: put the guard in `ogame_sim.py` legal mask + a waste-by-overflow penalty in the reward; fix the free `+0.15` save reward & sub-sample saves in `BotAiTrajectoryLogger`; remove train/serve skew.

## 2. Research "0%" — NOT an AI refusal
- Preprod avg tech levels 16–21 (not neglected). `launch_research` is legal only if affordable and no research in progress.
- 211/220 bots lack **crystal** for the next level (deut short for 30–175 depending on tech). Crystal is the bottleneck, likely consumed by laser/cannon units.
- **v12 TODO / to measure**: crystal spend by category over 24h; consider a crystal reserve for research in reward/sim.

## 3. Defense "spam" — mostly legacy outliers, not an active bug
- Median RL per planet = 6000 = the `EQUILIBRE` cap; p90 = 15000 = `DEFENSIF` cap. Caps (`getDefenseCapsForSubType`) are enforced in `BotTurnService` (~L1518, ~L2277) and `BotAiFfiService`.
- Averages (65k RL/planet) are skewed by 34 planets (10 `DEFENSIF` bots) with >50k RL (max 81.9M): legacy stock from before the caps (BotTurnService comment mentions "600M rocket launchers"). No active path found that exceeds caps.
- Caveat: defenses count in military score; check the v12 reward does not value them as pure points. Not cleaned (destroying player/bot assets deliberately avoided).

## 4. Mines / free fields — structural
- Terraformer present on 1683/2272 planets (avg 3.6). Few free fields is normal OGame saturation, no change proposed.

## 5. Lifeforms S1/S2 — low priority
- Already ROI-driven (`lf_roi`); 1–13% of decisions. Revisit only with measured ROI.

## 6. Anomalies to watch
- `fill.d` up to 48x storage (deut stock far above storage; probably fleet deliveries/expeditions, not a bug).
- Preprod `db_jobs=1521` pending, 50 old failed jobs.

## 7. Phase 5B (Orion neural, schema bump)
- 0 of 55 actions are Orion; rules in `BotOrionService`. See brain plan `phase_5b_plan.md`. Decide after the 24h save measurement.

## 8. Training stack audit (2026-12-19) — ROOT CAUSE of the "save" bias
- Live replay (`storage/app/bot_ai/trajectories.jsonl`, 80k transitions): **95% are `strategic:save_resources`** (kept at 100% by the logger sub-sampling rule), 1.3% `lifeform:tech_fleet`, <0.3% each for the rest. *(Note: `merge_replay_buffer.py` caps bucket 47 at `4,500` rows and `train_bot_ai.py` caps it at `1,500` rows, so the raw 95% bloats disk/export rather than dominating the training buffer directly — the main training bias is the free `+0.15` reward below.)*
- `BotAiTrajectoryLogger::computeTransitionReward()` gives a save `0 (prodGain) + 0.10 (energy >= 0) + 0.05 (executed) = 0.15`, i.e. **more than a unit build (0.11)** and equal to most buildings, because `prodGain` is ~0 at log time for slow-payoff actions. Saving is a free, risk-free +0.15 every cycle → the policy learns it.
- Fixes for v12: (1) drop/zero the unconditional `+0.10` energy bonus for no-op saves; (2) reward saves only when followed by a larger purchase (deferred), penalise overflow waste; (3) sub-sample saves (e.g. 5–10%) or class-balance the buffer; (4) measure with `ml/benchmark_ai.py` before promotion.
- **Done (Option 1, `2026-12-20`)**:
  - Live hotfixes: guarded `BotTurnService.php:939` `getObjectPrice()` against non-object pseudo-actions (`lifeform:tech_fleet`, fixing Prod `BOT_ERROR`) and wrapped `OrionAnomalyService::expireStaleAnomalies()` in `DB::transaction(..., 3)`.
  - Logger fix: removed free `+0.10` energy / `+0.05` exec rewards on passive `save_resources` (`47`) + added `-0.10` penalty when `fill.m/c >= 0.90` + added `bots.trajectory_save_sample_rate=10` (`trajectories.jsonl` was `93.6%` saves / `251.9 MB`).
  - Sim parity: mirrored `save_overflow_guard` (`metal+crystal >= 95%`) in `ml/ogame_sim.py`, `ml/ogame_vec_env.py`, and `ml/train_bot_ai.py`, plus `r_idle_opp` `-0.12 -> -0.18` (verified CPU↔GPU `ml/tests` `33/33`).
  - Local RTX 5060 Ti training (`0 CU`, `169.9M` PPO turns at `185k steps/s`, warm-start from `9e631778`): **Gate V12 REJECT** — `+226,882 -> +226,882 pts`, `composite 92.8769 -> 92.8613` (`raid_corr 0.9735 -> 0.9705`), proving `9e631778` is already optimal (`Épargne=0.3%` in the 7-day tournament) and live Prod saves are `86%` forced (`legal_candidates=1`) + `10.8%` free idle (mostly `>= 3` targets above storage capacity).
- Healthy parts: VecEnv 173k–185k steps/s on RTX 5060 Ti, schema parity tests, ONNX masking in-graph, Promotion Gate (216 empires x 168h), strict live benchmark.
