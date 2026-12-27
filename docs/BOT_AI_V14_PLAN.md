# Plan Directeur — Bot AI V14 (`BotBrainNetV6` — Guerre, ACS, Vision Empire & Modules Custom)

> **Statut :** ✅ **TERMINÉ & PROMU le `2026-12-27`** — Champion actif **`v14+d6dc78e2`** (`BotBrainNetV6`, `224D → 60`, `strategy[6]`, tour tactique `24D`, `v14_context_head` résiduel + `strategy_head` à entrée directe `[0..103]`, Rust FFI `ABI v4`, entraîné `429 M` tours PPO à horizon `96 h` / `gamma=0,992` sur RTX 5060 Ti `0 CU`).
> **Verdict Gate V14 (`216` empires × `168h`, `seed=99901`) :** **`PROMOTE` (`+1,7926`, `94,1503 → 95,9429`, IC 95 % `[+1,3186 ; +2,2336]`)**, **`+3 271 790 prod/h` (`+153 103 prod/h` / `+4,9 %` vs V12)**, Guerre/Paix **`+0,840`** (`88,3 %` vs `4,3 %`), Sondes ACS **`100 %`** (`+0,631` / `+0,743`), Lunes `0` blocage / `100 %`, Orion `0` IAS interdit / `100 %`, Formes de Vie `0` spam pop / `95,8 %`.

---

## 1. Pourquoi V14 (et non un 4e micro-réglage de V12)

Les 3 essais V13 (`Opt A`, `Opt 1`, `V13b`) ont prouvé deux faits chiffrés :
1. **Les données `204D` fraîches fonctionnent** (erreur raids `-12,3 %`, bonus Formes de Vie `+6 %`), mais **repartir des poids V12 avec l'ancre KL bloque le modèle dans le bassin d'épargne `6,3–6,9 %`** (perte de `-3,3 %` à `-4,5 %` de prod/h vs V11).
2. **Trois angles morts structurels empêchent V12 de briller sur les mécaniques avancées :**
   - La tour de raid (`18D`) **ne lit même pas `in_active_war` ni `alliance_class`** (`[88..89]`), et la guerre n'augmente pas encore la pression militaire dans le simulateur → `Probes Guerre/Paix = +0,000`.
   - Les attaques/défenses groupées (**ACS**), les **événements galactiques** et **ShipArchitect** ne sont pas visibles ni pilotés par le réseau neuronal.
   - L'IA évalue chaque planète presque isolément (sans rôle de température/slot ni statut *jeune colonie*).

---

## 2. Architecture cible V14 (`BotBrainNetV6`, ABI Rust `v4`, rétro-compatible `v3`)

```mermaid
flowchart LR
    IN["features[224] = 104 base + 60 legal + 60 readiness"] --> MACRO["Tour Macro (5x ResBlock 384) + Masque légal intégré"]
    IN --> TAC["Tour Tactique Guerre/Raid/ACS (24D -> 2x ResBlock 192)"]
    MACRO --> O1["macro_logits[60] (0..56 V12 + 57 ACS Attaque + 58 ACS Défense + 59 ShipArchitect)"]
    MACRO --> O2["batch_scale[1] (couplé sim)"]
    MACRO --> O3["strategy[6] (4 V12 + acs_appetite + war_posture)"]
    TAC --> O4["raid_score[1] (Tanh [-1..1] sensible guerre/ennemi)"]
```

### 2.1 Les 4 Briques concrètes (`+14` entrées base, `+3` actions, `+2` sorties stratégie, `+6D` tour tactique)

| Brique | Nouvelles entrées (`[90..103]`, `0 SQL` en hot-path) | Nouvelles sorties / actions | Impact concret visible en jeu |
| --- | --- | --- | --- |
| **1. Guerre & ACS** | `90: war_enemy_in_range`<br>`91: war_enemy_fleet_ratio`<br>`92: ally_under_attack`<br>`93: open_acs_union_available`<br>`94: alliance_war_damage_balance`<br>`95: target_is_war_enemy` | Actions `57: acs:launch_or_join_attack`, `58: acs:defend_ally`<br>Stratégie `4: acs_appetite`, `5: war_posture`<br>Tour tactique **`18D → 24D`** (`+ [88, 89, 91, 92, 94, 95]`) | En guerre (`[APEX]` vs `[RAID]`), les bots montent plus de flotte de combat, lancent/rejoignent des **ACS** sur les cibles trop fortes en solo et défendent leurs alliés attaqués. |
| **2. Vision Empire** | `96: is_young_colony` (`M<30 \|\| C<25 \|\| D<25`)<br>`97: planet_slot_temp_role` (`-1` froid/deut … `+1` chaud/sat)<br>`98: empire_resource_surplus`<br>`99: sector_threat_density` (24h) | Pilotage naturel dans `macro_logits[60]` | Planètes spécialisées (colonies froides orientées deut/fusion, jeunes colonies axées mines, secteurs chauds protégés) au lieu de 10 clones identiques. |
| **3. Modules Custom** | `100: event_research_speed_bonus` (`GalacticEventService`)<br>`101: event_combat_debris_moon_bonus`<br>`102: event_expedition_bonus`<br>`103: custom_blueprint_or_pvp_orion` | Action `59: ship_architect:build_custom_ship` (`CustomShipProductionService`) | Les bots accélèrent recherches/expéditions/raids pendant les `GalacticEvents`, disputent les anomalies PvP Orion et produisent des vaisseaux `ShipArchitect` quand disponibles. |
| **4. Sortie du plafond V12** | — | **Zéro ancre KL vers V12** : warm-start depuis `bot_brain.v11_9e631778.pt.bak` (`0,3 %` épargne, `+3,23M prod/h`) élargi `194D → 224D` + heuristique `ogame_sim.py:1053` alignée (`0,45 → 0,65`) | Récupération des **`+3–4 % prod/h`** perdus depuis V11 (`Épargne <= 3 %`), tout en gardant `0` blocage lune, `0` spam FV et `0` IAS interdit. |

### 2.2 Invariants de sécurité & performance (non négociables)
- **Zéro SQL supplémentaire par planète** : toutes les nouvelles entrées `[90..103]` sont préchargées une seule fois par tour bot via `preloadOrionAndAllianceForPlayer()` et `SettingsService` (Valkey) — vérifié par `bot:benchmark-ai --bots=500 --strict` (`0 SQL`).
- **Rétro-compatibilité FFI Rust (`ABI_VERSION = 4`)** : `rust/bot_ai_ffi/src/lib.rs` accepte `72/168/184/194/204/224D`, `48/52/55/57/60` actions et `bot_ai_strategy_dim()` (`4` ou `6`), permettant un rollback instantané vers V12 sans recompiler.
- **Ce qu'on NE confie PAS au neuronal** : fleetsave d'évitement (`BotFleetsaveService`), garde-fous de cases/lunes, renommage (`BotPlanetNamer`), contraintes légales strictes (masque dur PHP + in-graph `-1000`).

---

## 3. Découpage en Phases (Exécution post-collecte `J+4/5`)

### Phase 0 — Collecte Prod `LXC 102` (En cours : `2026-12-22 → 2026-12-27`, `4–5 jours`)
- **Rien à toucher en Prod** pendant la fenêtre : `66` bots actifs (`145 ms/42 SQL`), `BOT_AI_TRAJECTORY_LOG=true` actif, `trajectories.jsonl` déjà à `58 Mo` (`~45 Mo/jour` → `~225–250 Mo` sur 5 jours, `36 Go` SSD libres, rotation interne sûre).
- **Ce qu'on veut observer avant de démarrer Phase 1** (vérification rapide via `/diagnose-bots` à J+4/5) :
  - `war#6` (`[APEX]` vs `[RAID]`) a dépassé le stade `0` bataille (premiers raids & combats réels de guerre).
  - Les `39` jeunes bots (`<50k`) ont commencé à combler la tranche milieu de partie `50k–500k` en Prod.
  - `failed_jobs = 0`, RAM `LXC 102 < 2,2 / 4,0 Go`, `0` soft-lock lune.
- **Bonus calendrier (`2026-12-28`, J+7 migration)** : couper le cron `backup_prod_dr.sh` et supprimer les conteneurs arrêtés sur l'ancienne `.196`.

### Phase 1 — Schéma `224D → 60`, Rust FFI `ABI v4` & Contrôleurs PHP (`1 session`)
1. Mettre à jour [`ml/bot_ai_schema.json`](file:///home/toor/ogamex_preprod/ml/bot_ai_schema.json) (`schema_version=14`, `224D → 60`, `strategy_dim=6`, `tactical_indices` `24D`).
2. Étendre [`rust/bot_ai_ffi/src/lib.rs`](file:///home/toor/ogamex_preprod/rust/bot_ai_ffi/src/lib.rs) (`ABI_VERSION=4`, `bot_ai_strategy_dim()`, support `224D/60/6` + compat `204D/57/4`) et recompiler en `x86_64` via `d-rust` (`cargo test`).
3. Étendre [`BotAiFfiService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotAiFfiService.php) (`[90..103]` en `0 SQL` via `preloadOrionAndAllianceForPlayer()`, `GalacticEventService` et `ShipArchitectService`), puis brancher :
   - `acs_appetite` + `war_posture` dans [`BotAcsService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotAcsService.php), [`BotAcsDefendService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotAcsDefendService.php) et [`BotCombatService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotCombatService.php).
   - Actions `57` (ACS attaque), `58` (ACS défense) et `59` (ShipArchitect) dans `BotTurnService.php` (gardées via `app()->bound(...)`).
4. QA complète PHP : `d-cs` → `d-rector` & `d-stan` (niveau 8 = `0`) → `d-artisan optimize:clear` → tests ciblés (`BotAiFfiTest`, `BotAcs*`, `BotOrionServiceTest`, `BotCombat*`) → `d-cleanup` → `d-reload` → `bot:benchmark-ai --bots=500 --strict` (doit rester **`PASS`** avec l'ONNX V12 existant grâce à la projection rétro-compatible !).

### Phase 2 — Simulateur Physique v3 (Guerre réelle, ACS, Rôles & Événements) + Gate V14 (`1 session`)
1. Mettre à jour en **parité exacte 1:1** [`ml/ogame_sim.py`](file:///home/toor/ogamex_preprod/ml/ogame_sim.py) et [`ml/ogame_vec_env.py`](file:///home/toor/ogamex_preprod/ml/ogame_vec_env.py) :
   - **Pression réelle de guerre** : quand `in_active_war=True` et `war_enemy_in_range=True`, probabilité d'attaque ennemie `×2` (et pertes réduites par flotte/défense) + vrai gain de butin/débris de guerre sur `raid_power` et actions `57/58` (ACS attaque/défense).
   - **Heuristique experte alignée** : `readiness[47] >= 0.65` (fin de l'ancienne fuite `0.45` dans `ogame_sim.py:1053`), cibles supervisées propres pour `strategy[4..5]` (`acs_appetite`, `war_posture`).
   - **Rôles & événements** : simuler planètes froides/chaudes, jeunes colonies et `GalacticEvents` dans le curriculum (`random_curriculum`).
2. Étendre [`ml/train_bot_ai.py`](file:///home/toor/ogamex_preprod/ml/train_bot_ai.py) (`_slice_tactical` `18D → 24D`, `expand_state_dict_for_schema` `194D/204D → 224D` sans perte, option propre `--warm-start-no-kl` pour s'affranchir du bassin V12 si besoin) et [`ml/merge_replay_buffer.py`](file:///home/toor/ogamex_preprod/ml/merge_replay_buffer.py) (rétention `204D` + `224D`).
3. Étendre [`ml/benchmark_ai.py`](file:///home/toor/ogamex_preprod/ml/benchmark_ai.py) (**Gate V14**) avec les nouveaux vetos durs :
   - **Veto Guerre/Paix** : `war_minus_peace_delta >= +0.05` (l'IA construit *vraiment* plus de flotte de combat en guerre !).
   - **Veto ACS (16 sondes appariées)** : `acs_appetite` élevé sur cible de guerre forte ou allié attaqué, bas sur frigo solo trivial (`100 %`).
   - **Maintien de tous les garde-fous** : `0` blocage lune, `0` spam FV, `0` IAS interdit, `100 %` Frigo/Bunker (`min_margin >= 0.50`), IC 95 % bootstrap `> 0`, `prod/h >= +3,20M`, `Épargne <= 3 %`, parité Python ↔ Rust `< 5e-4`.
4. Valider **`python3 -m unittest discover -s ml/tests -v`** (parité CPU ↔ GPU `224D`, `strategy[6]`, `24D` tactique, Gate V14).

### Phase 3 — Entraînement Local RTX 5060 Ti (`0 CU`) & Gate V14 (`1–2 runs × 45–60 min`)
1. Exporter et fusionner les **4–5 jours de données fraîches Prod `LXC 102` (`~200+ Mo` `204D` avec `war#6` réelle)** + Preprod (`220` bots) → `scratch/bot_ai/dataset-v14.jsonl.gz`.
2. **Run 1 (`0 CU`, RTX 5060 Ti, `--rl-horizon 48`, `--lr 0.001`)** : partir de **`bot_brain.v11_9e631778.pt.bak`** (`0,3 %` épargne, `+3,23M prod/h`) élargi sans perte `194D → 224D` (zéro ancre V12 !).
3. Évaluer sur **Gate V14 (`216` empires × `168h`, `seed=99901`)** contre V12 (`73cbe079`) — **jamais de promotion forcée** ; calibrer si un probe échoue puis relancer Run 2 si besoin.

### Phase 4 — Promotion Atomique, Déploiement `LXC 102` & Sync Docs (`15 min`)
1. Sauvegarder V12 (`bot_brain.v12_73cbe079.{onnx,pt}.bak`), promouvoir V14 atomiquement (`bot_brain.onnx` + `bot_brain.meta.json` + `bot_brain.champion.pt`).
2. Vérifier Preprod : `d-artisan optimize:clear && d-artisan bot:benchmark-ai --bots=500 --strict && d-test --filter "BotAiFfiTest|BotAcs|BotOrionServiceTest" && d-cleanup && d-reload`.
3. Déployer sur **Prod `LXC 102` (`192.168.0.188`, `x86_64`)** : `./scripts/push_to_prod.sh --apply`, `scp storage/rust-libs/libbot_ai_ffi.so` + `bot_brain.{onnx,meta.json}`, reload Octane/workers, vérifier `sha256sum`, `bot:benchmark-ai --bots=500 --strict` (`0 SQL`, `PASS`) et `/diagnose-bots`.
4. Mettre à jour dans le même commit `ml/README.md`, `docs/BOT_AI_ARCHITECTURE.md`, `.agents/workflows/*`, `.agents/skills/ogame-bot-*`, `HANDOFF.md` et `ROADMAP.md` (`AGENTS.md`).

---

## 4. Critères de réussite V14 (en français concret)

Un modèle V14 n'est promu **que s'il bat V12 sur du concret visible en jeu** :
- **Économie** : récupère la puissance de V11 (**`>= +3 200 000 prod/h`**, **`Épargne <= 3 %`**) sans perdre en points 7j (`>= +228 000 pts`).
- **Guerre active** : écart mesuré **positif et net** (`>= +5 pts` de probabilité flotte de combat en guerre vs paix, fini le `+0,000`).
- **ACS** : les bots lancent et rejoignent des ACS pertinents sur des cibles solides / défendent leurs alliés attaqués (`100 %` des 16 sondes ACS).
- **Raids** : séparation Frigo/Bunker `100 %` (`marge >= 1,5`), précision raids `<= 0,035`.
- **Sécurité & perfs** : `0` lune bloquée, `0` spam Formes de Vie, `0` IAS interdit, `0 SQL`, `< 200 ms` par tour bot sur `LXC 102`.
