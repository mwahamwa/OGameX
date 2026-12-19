# Bot AI v12 — Findings log (2026-12-19 audit)

Source: Prod `.196` (28 bots) + Preprod (220 bots) `bots.log`, DB audits, `/diagnose-bots`. Use this as the input list for v12 (schema/sim/reward). Re-run `/diagnose-bots` section 6 before trusting numbers.

## 1. `save_resources` (bucket 47) — ~80% of Prod decisions
- ~54% **forced** (`legal_candidates=1`, mostly moons: only lunar base/phalanx/jump gate possible) — not an AI choice.
- ~32% **free choice by the model** (always its own top bucket, `ai_prob` often 0.2–0.5 = hesitation, 150 cases at 1.0).
- Of free saves (1008 sampled): **61% with metal AND crystal storage >= 100%**, 71% with deut >= 100%; only 15% with stock < 25%. `saving_for_top_target` was never true.
- Docs: `BOT_AI_V11_AUDIT_AND_PHASE4_PLAN.md` — `r_invest` rewards raw spending; `save_resources` was never logged in live trajectories → the model never learned useful saving.
- **Done (PHP, `9b3540a4`)**: `legal[47]` blocked when metal+crystal fill >= 95% and another action is legal (`bots.save_overflow_guard`). Telemetry: `is_moon`, `saving_for_top_target`, `fill{m,c,d}`, `save_target`, `save_progress` (0.05 = cost above storage), `unreachable_targets`.
- **v12 TODO**: put the guard in `ogame_sim.py` legal mask + a waste-by-overflow penalty in the reward; log `save_resources` in trajectories; remove train/serve skew.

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
