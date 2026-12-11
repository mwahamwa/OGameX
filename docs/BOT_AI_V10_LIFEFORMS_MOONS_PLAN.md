# Plan d'implémentation IA Bot — Formes de vie & Lunes (Phases 1 / 2 / 3)

> [!TIP]
> **Conseil d'économie de quota & d'entraînement GPU :**
> - **Phase 1** est 100 % PHP déterministe (aucun changement de format ONNX, aucun entraînement requis) et corrige immédiatement les plus grosses pertes des bots en jeu.
> - **Astuce quota :** Après la Phase 1, tu peux lancer **Phase 2 puis Phase 3 séparément** (`v10` `184D → 52` puis `v11` `194D → 55`), **OU** fusionner **Phases 2+3 d'un coup (`v10` directement à `194D → 55` actions)** pour ne payer qu'**un seul entraînement local RTX 5060 Ti (`0 CU`)** et **une seule cross-compilation ARM64**.

---

## 0. Périmètre définitif : dans l'IA vs hors IA

| Domaine | Dans le réseau de neurones ? | Rôle exact |
|---|---|---|
| **Économie, Mines, Techs, Flotte, Défense, Éco (`0..47`)** | **OUI (`v9` actif)** | Décision stratégique + masquage légal `-1000` en graphe |
| **Formes de vie (`48..51`)** | **OUI (Phase 2)** | **4 macro-actions** (`unlock_pop`, `econ_building`, `tech_econ`, `tech_fleet`) ; le micro-choix par ROI/espèce/artefacts reste en PHP |
| **Infrastructures lunaires (`52..54`)** | **OUI (Phase 3)** | `lunar_base`, `sensor_phalanx`, `jump_gate` (+ `robot_factory` / `shipyard` déjà dans `0..47`) |
| **Fleetsave (`BotFleetsaveService`)** | **NON (PHP définitif)** | Règle critique de survie (0 % d'erreur tolérée) |
| **Coordonnées colonisation (`BotColonizationService`)** | **NON (PHP définitif)** | Règles OGame fixes (slots 8/15/1 ; l'IA pilote déjà Astro + Colo + `colonize_priority`) |
| **Opérations lunaires (`BotMoonService` hors build)** | **NON (PHP définitif)** | Transferts Porte de saut, scans Phalange, destruction lune M9 |

---

## Phase 1 — Assainissement Lifeforms PHP (`BotLifeformService`, 0 ML, impact immédiat)

### Audit réel (BDD Preprod `2 795` lignes `planet_lifeforms` + code)
1. **Spam Logement/Nourriture (Slots 1–2 à niv. 51–60)** : `BotTurnService::processBotLifeforms()` ([`BotTurnService.php#L2544-L2757`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotTurnService.php#L2544-L2757)) trie par `slot_index` croissant (`1..12`) et fait `break` sur le premier abordable `<= 50 %` des stocks. En base Preprod : Rock'tal S1/S2 sont en moyenne à **niv. 59,0 / 59,7** (**8,75 billions** de pop = **17 500×** le seuil max OGame `500M` du Slot 18 dans [`LifeformService.php#L52`](file:///home/toor/ogamex_preprod/app/Services/LifeformService.php#L52)), Mechas à **51,4 / 57,0**, Kaelesh à **50,6 / 50,6**, pendant que les Slots 11–12 stagnent à **0,4–2,0**.
2. **Sabotage de `save_resources` (`v9`)** : [`BotTurnService.php#L1027`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotTurnService.php#L1027) ne vérifie pas `$shouldSaveResources` et siphonne jusqu'à `50 %` (bâtiment) + `40 %` (tech) quand l'IA économisait.
3. **Zéro garde-fou d'énergie** : [`BotTurnService.php#L2616`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotTurnService.php#L2616) ignore [`LifeformService::getBuildingEnergyCost()`](file:///home/toor/ogamex_preprod/app/Services/LifeformService.php#L662) et le déficit d'énergie.
4. **Arbre tech `1 → 18` 100 % natif (zéro cross-species)** : pas de tri ROI ni d'utilisation de `swapTechWithArtifacts()` (`200/400/600` artefacts) alors que la méta OGame croise les espèces selon le profil.
5. **Risque de reset espèce + bug moteur découvert** :
   - [`BotTurnService.php#L2577`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotTurnService.php#L2577) appelle `chooseSpecies()` même sur une planète Humains déjà montée, ce qui efface `buildings=[]` et `techs=[]` à zéro ([`LifeformService.php#L152-L153`](file:///home/toor/ogamex_preprod/app/Services/LifeformService.php#L152-L153)).
   - Bug moteur dans [`LifeformBuildingObjects.php#L81`](file:///home/toor/ogamex_preprod/app/GameObjects/LifeformBuildingObjects.php#L81) : Rock'tal S11 (`mineral_research_centre`) déclare `'mine_production'` alors que [`LifeformService.php#L1520-L1558`](file:///home/toor/ogamex_preprod/app/Services/LifeformService.php#L1520-L1558) et [`GameObjectProduction.php#L617-L619`](file:///home/toor/ogamex_preprod/app/GameObjects/Models/Fields/GameObjectProduction.php#L617-L619) n'écoutent que `'all_mine_production'` (bonus actuellement `0 %`).

### Changements à réaliser
- **Créer `Modules/Bots/app/Services/BotLifeformService.php`** :
  - `selectOptimalSpecies()` avec garde **anti-wipe** (ne convertir Humains → spécialisée que si la planète a un investissement FV négligeable, somme niveaux `< 8` ; les nouvelles colonies adoptent directement l'espèce cible).
  - `computePopulationUnlockTarget()` : plafond démographique strict aligné sur `LifeformService::TECH_SLOT_THRESHOLDS` (`T1/T2/T3` + marge `+20 %`), ciblant le vrai goulot (`S1/S9/S11` logement, `S2` ferme, `S4/S10` écoles, `S12` modulateur). Fini le spam niv. 59.
  - `rankBuildingCandidatesByRoi()` & `rankTechCandidatesByRoi()` : classement par ROI réel (`+prod/h` ou poids profil / coût), vérification `getBuildingEnergyCost() <=` marge d'énergie nette, et blocage strict si `$shouldSaveResources === true` ou en déficit énergétique.
  - `selectBestCrossSpeciesTech()` + `swapTechWithArtifacts()` : sélection inter-espèces selon le profil (`MINER`: Rock'tal mines + Humain S8 `plasma_igniters` + S18 `class_bonus` ; `RAIDER`: Mechas combat/vaisseaux ; `SCIENTIST`: Kaelesh expéditions/recherche) dès que l'espèce est découverte et les artefacts disponibles (`200/400/600`).
  - Exposer `evaluateLifeformState()` et `executeMacroAction()` prêtes pour la Phase 2 (zéro SQL via `LifeformService::preloadForPlanets()`).
- **Modifier [`BotTurnService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotTurnService.php)** : déléguer `processBotLifeforms()` à `BotLifeformService` en passant `$shouldSaveResources`.
- **Corriger [`LifeformBuildingObjects.php#L81`](file:///home/toor/ogamex_preprod/app/GameObjects/LifeformBuildingObjects.php#L81)** : `'mine_production'` → `'all_mine_production'` (ou alias dans `LifeformService::getPlanetBonuses()`).
- **Créer `tests/Feature/BotLifeformServiceTest.php`** : tester plafond pop, garde-fou énergie, respect `$shouldSaveResources`, protection anti-wipe, sélection inter-espèces/artefacts et fix `mineral_research_centre`.

### Validation Phase 1
```bash
d-cs && d-rector app/GameObjects/LifeformBuildingObjects.php Modules/Bots/app/Services/BotLifeformService.php Modules/Bots/app/Services/BotTurnService.php
d-stan app/GameObjects/LifeformBuildingObjects.php Modules/Bots/app/Services/BotLifeformService.php Modules/Bots/app/Services/BotTurnService.php
d-artisan optimize:clear && d-test --filter "BotLifeformServiceTest|LifeformServiceTest|BotAiFfiTest" && d-cleanup && d-reload
```

---

## Phase 2 — Lifeforms dans l'IA (`Bot AI v10` : `184D → 52` actions)

*(Option : si fusionnée avec Phase 3, passer directement au contrat `194D → 55` ci-dessous.)*

### Contrat neural (`+8` état, `+4` actions = `80 + 52×2 = 184D`)
- **Features base (`[72..79]`)** :
  - `72`: `has_lifeform` (`0/1`)
  - `73`: `lf_unlocked_slots / 18.0`
  - `74`: `lf_pop_bottleneck` (manque pop/nourriture bloquant le prochain slot)
  - `75`: `lf_metal_bonus`, `76`: `lf_crystal_bonus`, `77`: `lf_deut_bonus`
  - `78`: `lf_combat_exp_bonus` (somme normalisée bonus flotte/expé)
  - `79`: `lf_best_roi_vs_mine_ratio` (permet au réseau d'arbitrer entre mine classique `lvl 35` et investissement FV)
- **Actions macro (`48..51`)** :
  - `48`: `lifeform:unlock_pop` (masquée si aucun palier bloqué)
  - `49`: `lifeform:econ_building` (meilleur bâtiment éco/énergie/stockage FV en ROI)
  - `50`: `lifeform:tech_econ` (meilleure tech FV prod/énergie/recherche débloquée)
  - `51`: `lifeform:tech_fleet` (meilleure tech FV combat/vaisseaux/expé/classe débloquée)

### Fichiers à modifier
- **[`rust/bot_ai_ffi/src/lib.rs`](file:///home/toor/ogamex_preprod/rust/bot_ai_ffi/src/lib.rs)** : rendre `output_action_dim` dynamique au chargement ONNX (exporter `bot_ai_action_dim()` en plus de `bot_ai_input_dim()`), accepter `72/168/184/194` en entrée et `48/52/55` en sortie avec rétro-compatibilité stricte `v7/v8/v9`.
- **[`Modules/Bots/app/Services/BotAiFfiService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotAiFfiService.php)** & **[`BotTurnService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotTurnService.php)** :
  - Injecter `evaluateLifeformState()` dans `evaluatePlanetActionState()` (`0` SQL grâce à `preloadForPlanets()`).
  - Construire les actions `lifeform:*` dans `buildAutonomousActions()` et les exécuter dans `BotTurnService::executeAction()`.
  - En mode `autonomous`, ne plus exécuter de dépenses bâtiment/tech FV dans le post-pass `processBotLifeforms()` (ne garder en post-pass que l'adoption initiale d'espèce, les découvertes galactiques et les swaps artefacts gratuits/opportunistes).
- **[`ml/ogame_sim.py`](file:///home/toor/ogamex_preprod/ml/ogame_sim.py)** & **[`ml/ogame_vec_env.py`](file:///home/toor/ogamex_preprod/ml/ogame_vec_env.py)** : ajouter l'état FV fidèle aux formules OGameX (`getBuildingPrice`, `getTechPrice`, pop/tiers `1..18`, énergie FV, bonus `%`) et les actions `48..51`.
- **[`ml/train_bot_ai.py`](file:///home/toor/ogamex_preprod/ml/train_bot_ai.py)** & **[`ml/benchmark_ai.py`](file:///home/toor/ogamex_preprod/ml/benchmark_ai.py)** : étendre `BotBrainNetV5` (`N_FEATURES`, `N_ACTIONS`) avec **transfert sans perte des poids `v9`** (zéro-init des nouvelles colonnes, tour Raid préservée), entraînement GPU local RTX 5060 Ti (`0 CU`) et tournoi 7 jours **`v10 vs v9`**.
- Adapter [`scripts/run_colab_cli_training.sh`](file:///home/toor/ogamex_preprod/scripts/run_colab_cli_training.sh), `ml/tests/`, [`tests/Feature/BotAiFfiTest.php`](file:///home/toor/ogamex_preprod/tests/Feature/BotAiFfiTest.php).

### Validation Phase 2
- `cargo test` (`rust/bot_ai_ffi`), `python3 -m unittest discover -s ml/tests -v`.
- Tournoi 7 jours `v10 > v9` en points & `prod/h`, `100 %` acceptation brute, Raid préservé.
- QA PHP + `BotAiFfiTest` + `d-cleanup` + `bot:benchmark-ai --bots=20` (`0` SQL), puis `./scripts/build_rust_arm64.sh --push` lors du déploiement Prod.

---

## Phase 3 — Lunes dans l'IA (`+3` actions `52..54` → `194D / 55` actions)

### Contrat neural (`+4` état, `+3` actions = `84 + 55×2 = 194D`)
- **Features base (`[80..83]`)** (`is_moon` déjà à `[57]`, `used/maxFields` déjà à `[7]`):
  - `80`: `lunar_base_level / 15.0`
  - `81`: `sensor_phalanx_level / 12.0`
  - `82`: `jump_gate_level / 3.0`
  - `83`: `empire_moon_count / 10.0`
- **Actions bâtiments lunaires (`52..54`)** :
  - `52`: `build_building:lunar_base`
  - `53`: `build_building:sensor_phalanx`
  - `54`: `build_building:jump_gate`
  - *(Rappel : `robot_factory` [8] et `shipyard` [9] sont déjà gérés sur lune dans `0..47`.)*

### Invariants OGame critiques sur lune
1. **Anti-deadlock de cases** : une lune démarre à `maxFields = 1` et `lunar_base` coûte `1` case pour en ouvrir `3` (`+2` net). Dès que `remainingFields <= 1` sur une lune, **seule `lunar_base` doit rester légale** — bloquer `robot_factory`, `shipyard`, `sensor_phalanx` et `jump_gate` pour ne jamais verrouiller la lune à `0` case libre.
2. **Masquage strict planète vs lune** : `52..54` sont masquées à `0.0` sur les planètes normales ; inversement, sur lune (`isMoon === true`), toutes les mines, centrales, labo, terraformer et `48..51` (Lifeforms) sont masqués à `0.0`.
3. **Prérequis réels** : `sensor_phalanx` requiert `lunar_base >= 1` (`moon` uniquement) ; `jump_gate` requiert `lunar_base >= 1` + `hyperspace_technology >= 7`, et n'est utile/légale en pratique que si `empire_moon_count >= 2` et `jump_gate === 0` (ou niv. supérieur).
4. **Rôle conservé de [`BotMoonService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotMoonService.php)** : `processBotJumpGateTransfers()`, `processBotPhalanxScans()` et `processMoonDestruction()` restent 100 % en PHP ; seule `processMoonInfrastructure()` est sautée quand `ai_mode === 'autonomous'` (gardée en fallback sinon).

### Fichiers à modifier
- [`BotAiFfiService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotAiFfiService.php) : ajouter `52..54` à `MACRO_ACTIONS` / `BUILDING_BUCKETS`, logique anti-deadlock lunaire dans `isBuildingCandidateAllowed()`, features `80..83`.
- [`BotTurnService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotTurnService.php) & [`BotMoonService.php`](file:///home/toor/ogamex_preprod/Modules/Bots/app/Services/BotMoonService.php) : inclure `$playerService->planets->allMoons()` dans la boucle IA en mode `autonomous`, et court-circuiter `processMoonInfrastructure()` si géré par l'IA.
- [`ml/ogame_sim.py`](file:///home/toor/ogamex_preprod/ml/ogame_sim.py), [`ml/ogame_vec_env.py`](file:///home/toor/ogamex_preprod/ml/ogame_vec_env.py), [`ml/train_bot_ai.py`](file:///home/toor/ogamex_preprod/ml/train_bot_ai.py), [`ml/benchmark_ai.py`](file:///home/toor/ogamex_preprod/ml/benchmark_ai.py) : curriculum et scénarios lunaires + tournoi + transfert sans perte des poids.
- Tests : `tests/Feature/BotMoonAndDestructionTest.php`, `tests/Feature/BotPhalanxAndJumpGateTest.php`, `tests/Feature/BotAiFfiTest.php`, `ml/tests/`.

### Validation Phase 3
- Zéro lune bloquée à `0` case libre ; séquence `lunar_base → robot_factory → sensor_phalanx / jump_gate` prouvée par PHPUnit.
- `BotAiFfiTest` + `BotMoonAndDestructionTest` + `BotPhalanxAndJumpGateTest` + `ml/tests` + `cargo test` 100 % verts, tournoi 7j validé, `bot:benchmark-ai` `0` SQL.

---

## Prompts prêts à copier-coller pour tes prochaines sessions

- **Lancer Phase 1 (gain immédiat, 0 ML)** :
  > `Lis docs/BOT_AI_V10_LIFEFORMS_MOONS_PLAN.md et exécute uniquement la Phase 1 (BotLifeformService, fix mineral_research_centre, tests et benchmark Preprod).`
- **Lancer Phase 2 seule** :
  > `Lis docs/BOT_AI_V10_LIFEFORMS_MOONS_PLAN.md et exécute uniquement la Phase 2 (Lifeforms IA 184D -> 52 actions, entraînement RTX 5060 Ti et tournoi v10 vs v9).`
- **Lancer Phase 3 seule** :
  > `Lis docs/BOT_AI_V10_LIFEFORMS_MOONS_PLAN.md et exécute uniquement la Phase 3 (Lunes dans l'IA -> 194D / 55 actions, anti-deadlock cases et tests lunaires).`
- **Astuce quota — Fusionner Phases 2 + 3 en un seul entraînement (`v10` `194D → 55`)** :
  > `Lis docs/BOT_AI_V10_LIFEFORMS_MOONS_PLAN.md et implémente les Phases 2 et 3 ensemble directement en Bot AI v10 (194D -> 55 actions) avec un seul entraînement GPU RTX 5060 Ti et une seule compilation Rust.`
