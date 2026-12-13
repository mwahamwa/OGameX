# Audit Complet Bot AI OGameX & Plan Phase 4 vers une V11 Propre

> **Statut (`2026-12-13`, implémenté & promu `v11+bc998dfe`) :** Audit réalisé sur la base `v9+29177842` puis exécuté intégralement (`0 CU` RTX 5060 Ti) :
> **Phase 1 (FAIT) → Phase 1.5 (FAIT) → Phase 2+3 Fusionnée (`194D -> 55`, FAIT) → Phase 4 (`v11+bc998dfe`, Physique v2 + Entraînement propre + Gate V11 216 empires, FAIT).** Voir [`BOT_AI_V10_LIFEFORMS_MOONS_PLAN.md`](BOT_AI_V10_LIFEFORMS_MOONS_PLAN.md) et [`BOT_AI_ARCHITECTURE.md`](BOT_AI_ARCHITECTURE.md).

---

## 1. Pourquoi corriger les fondations (Phase 1.5) AVANT Lifeforms & Lunes

Empiler Lifeforms (`184D -> 52`) et Lunes (`194D -> 55`) directement sur le code `v9` avant d'assainir la chaîne aurait provoqué 4 casse ou faux résultats immédiats :

1. **Sabotage silencieux du champion `v9` dans la Gate `--compare` :** `ml/benchmark_ai.py` tronquait les vecteurs d'entrée avec `feats[:expected_dim]`. Passer un état `194D` (`84` base + `55` légalité + `55` épargne) à `v9` (`168D`) décalait de `+12` colonnes tout `legal_mask` et `action_readiness` → le champion `v9` devenait aveugle et garantissait de fausses promotions.
2. **Fuite directe du jeu de test dans l'entraînement :** `ml/train_bot_ai.py` sélectionnait ses checkpoints sur `build_gate_states(episodes=108, seed=123)`, exactement les 72 mêmes empires (`seed=123`) que la Gate finale `ml/benchmark_ai.py`.
3. **Rejet silencieux / corruption des données :** `ml/merge_replay_buffer.py` rejetait tout vecteur dont la taille n'était pas dans `(64, 72, 168)` ; `ExportBotAiDataset.php` remplissait les 96 cases `[72..167]` de zéros sur 100 % des snapshots `macro` (à cause de `['incoming_threat' => ...]` non vide dans `$raidContext`) et paddait à droite les vieilles lignes `72D` en `168D`.
4. **Gate fail-open & sécurité PHP tautologique :** `scripts/run_colab_cli_training.sh` laissait `PROMOTE_OK=1` sur Prod ARM64 si `gate_verdict.json` manquait, écrasait `bot_brain.onnx` live avant la Gate, écrasait `bot_brain.champion.pt` avant `bot:benchmark-ai` / `d-test`, et testait `grep -qE 'Critical Safety Preserved.*100%'` (toujours vrai à cause de la colonne 2 `'100%'` de `BenchmarkBotAi.php`, qui en plus benchmarquait le mode `active` au lieu de `autonomous`).

---

## 2. Synthèse des failles auditées (5 couches)

### A. Promotion Gate (`ml/benchmark_ai.py`, `scripts/run_colab_cli_training.sh`, `BenchmarkBotAi.php`)
- **[CRITIQUE]** Fuite `seed=123` entre `train_bot_ai.py::_eval_gate_slice_score` et `benchmark_ai.py::eval_economy_policy`.
- **[CRITIQUE]** Slicing naïf `feats[:expected_dim]` cassant toute comparaison inter-versions (`168D` vs `184D/194D`).
- **[CRITIQUE]** Gate fail-open sur ARM64 (`|| true` sur download `gate_verdict.json` + fallback `PROMOTE_OK=1`), écrasement live avant validation, `champion.pt` sans backup, regex tautologique sur `bot:benchmark-ai` (`active` au lieu de `autonomous`).
- **[HAUT]** Aucun test statistique (promotion dès `+0,0001` sur 72 empires, soit du bruit pur), `include_profiles=False` en mode `--compare` (un profil ou un tier peut s'effondrer sans veto), et constantes d'échelle `v8` (`24h`) non recalibrées après le passage au tournoi `168h` (`max_masked_drop=0.05` = `0,04 %`, poids Raid noyé dans un cumul `~90–140`).

### B. Modèle & Entraînement (`ml/train_bot_ai.py`)
- **[CRITIQUE]** `ExIt` (`collect_expert_iteration_data`) tire des raids ennemis aléatoires **indépendants** sur chacune des `K` branches d'un même monde → sans Common Random Numbers (CRN), l'IA imite la chance plutôt que la meilleure stratégie.
- **[HAUT]** `_load_compatible_state_dict` rejette toute la tour Macro (5 ResBlocks) dès que la taille d'entrée ou de sortie change (`168 -> 194`, `48 -> 55`), empêchant un transfert de poids sans perte.
- **[HAUT]** Faux RL sur `strategy[4]` (PPO gaussien avec `.clamp(0, 1)` sur une récompense linéaire codée en dur sans effet dans `step()`) et boucle d'écho sur `batch_scale` (jamais utilisé dans `step()`, ré-imité depuis ses propres prédictions live).
- **[MOYEN]** Ancre KL (`ref_model`) inactive en fresh run (même passes 2..4), `best_raid_state` non restauré entre les passes Raid, `generate_synthetic_macro_dataset` limité à 3 tiers sans Tier 3 ni Terraformeur (`levels[12]=0`, `max_fields=180`).

### C. Simulateurs (`ml/ogame_sim.py`, `ml/ogame_vec_env.py`, `ml/battle_ffi.py`) & Parité PHP
- **[CRITIQUE]** Ordre d'exécution inversé dans `step()` : +1h de prod et `-12 %` de raid ennemi appliqués **avant** de vérifier `was_valid`, infligeant `-0,35` à des actions 100 % légales au moment du choix.
- **[CRITIQUE]** Exploit du comptage brut d'unités/défenses : 1 Chasseur léger (`4k`) rapporte autant en raid qu'1 Destructeur (`125k`), et 1 Lanceur de missiles (`2k`) défend autant qu'1 Lanceur de plasma (`130k`, ×65 moins cher).
- **[CRITIQUE]** `r_invest = 0.28 * w_type * log1p(spent_eq / prev_prod)` récompense la dépense brute même sur des technologies sans effet physique dans le simulateur, écrasant l'intérêt d'épargner (`save_resources`).
- **[CRITIQUE]** Skew PHP ↔ Python :
  - `[37, 38, 66]` : `BotAiFfiService.php` comptait `planets->all()` (planètes **+ lunes**) au lieu de `allPlanets()`.
  - `[48..50]` : Python calculait la prod à `100x` × `colony_mult` (tout l'empire), PHP envoyait la prod mono-planète à la vitesse serveur (`1000x` en Préprod).
  - `[27]` (`incoming_threat`) : toujours `0.0` en jeu live (`BotTurnService` ne la passait jamais à `predict()`).
  - `[7]` (`used_fields`) : Python excluait `terraformer` (`levels[:12]`) alors qu'en PHP il consomme 1 case.
- **[HAUT]** Physique simplifiée : construction/recherche instantanées dès le lancement, file chantier absente (`unit_queue_fill` gelé), Fusion fournissant 100 % d'énergie à `0` deutérium, Plasma + Collecteur multiplicatifs au lieu d'additifs, formule de temps sans `max(4 - lvl/2, 1)`, débris FFI incluant les défenses (`battle_ffi.py`), coût du Canon à ions inversé (`5000/3000` vs `2000/6000`).

### D. Runtime PHP/Rust, Trajectoires & Scripts Ops
- **[CRITIQUE]** `ExportBotAiDataset.php` passait `['incoming_threat' => ...]` non vide à `extractFeatures()` → 96 zéros sur `[72..167]` pour 100 % des snapshots `macro`.
- **[CRITIQUE]** Trajectoires live : `deltaProdMsu`/`energyAfter` mesurés 1 ms après mise en file (tous les secours énergétiques non instantanés reçoivent `-0,05` et sont jetés), `save_resources` (47) jamais loggué, actions non mappées écrasées en bucket `0` (`metal_mine`).
- **[CRITIQUE]** `BotCombatService::predict($raidContext)` écrasait `self::$lastStrategy` statique avec des prédictions hors-distribution (`[72..167]=0`) et fuitait en mode `shadow` (`allocateCombatEscort` sans garde de mode). Caps défenses divergents (`BotAiFfiService` vs `BotTurnService`).
- **[CRITIQUE]** `rust/bot_ai_ffi/src/lib.rs` verrouillait le `Mutex` global pendant toute l'inférence, tronquait silencieusement `.take(48)` au-delà de 48 actions, rejetait `184D/194D` en les forçant à `168D`, et ne rechargeait pas sur changement de `mtime`.
- **[CRITIQUE]** Zéro verrou partagé (`flock`) entre `run_colab_cli_training.sh`, `bot_ai_batch.sh`, `auto_train_if_due.sh` et `sync_preprod_replay_to_prod.sh` ; budget CU fail-open dans `bot_ai_batch.sh` ; chemin doublon non sécurisé `ml/colab_api_runner.py`.

---

## 3. Ce qui NE VAUT PAS le coup (anti-sur-ingénierie)

1. **Ne pas alourdir le réseau neuronal (Transformer, GNN, 10M+ params) :** `BotBrainNetV5` (`2,44 M` params, `< 0,2 ms` sur Rust ARM64) n'est pas limité par sa capacité.
2. **Ne pas continuer le faux PPO sur `strategy[4]`** tant que ces 4 scalaires ne modifient pas réellement la simulation physique.
3. **Ne pas maintenir deux pipelines Colab divergents :** supprimer ou déprécier `ml/colab_api_runner.py` au profit d'un seul pipeline canonique (**RTX 5060 Ti local `0 CU` par défaut**, Colab CLI en renfort).
4. **Ne pas brûler des CU nocturnes sur `.196` pour chasser `+0,01` de composite** (bruit pur sans impact visible en jeu).

---

## 4. Architecture du Plan Révisé (Phases 1.5 → 2+3 → 4)

```mermaid
flowchart LR
    P1["Phase 1 (FAIT)<br/>BotLifeformService PHP"] --> P15["Phase 1.5 (Pré-requis, 0 CU)<br/>Schéma, Skew PHP, Rust FFI,<br/>Gate sans fuite & Ops fail-closed"]
    P15 --> P23["Phase 2+3 Fusionnée (V10)<br/>Lifeforms + Lunes 194D -> 55<br/>1 seul run RTX 5060 Ti"]
    P23 --> P4["Phase 4 (V11 Parfaite)<br/>Simulateur Physique v2,<br/>Entraînement Propre, Gate Stat<br/>& Boucle Live Fermée"]
```

### Phase 1.5 — Assainissement Fondations (Pré-requis, `0 CU`, rétrocompatible `v9`)
1. **Schéma partagé versionné** (`ml/bot_ai_schema.json` + `ml/bot_ai_schema.py`) + adaptateur `project_features()` multi-dimensions (`72 / 168 / 184 / 194`) + tests *Golden Vectors* PHP ↔ Python.
2. **Correction skew PHP & isolation** (`BotAiFfiService`, `BotTurnService`, `BotCombatService`, `BotAiTrajectoryLogger`, `ExportBotAiDataset`) : `planetCount` hors lunes, `incoming_threat` découplé de `$raidContext` (fin des 96 zéros + feature `[27]` active en live), `predictRaid()` isolé de `self::$lastStrategy`, garde de mode `shadow` dans `allocateCombatEscort`, caps défenses unifiés, fin du mapping silencieux vers bucket `0`, logging `save_resources` + `mode`/`source` + `schema_version`, et `bot:benchmark-ai` en mode réel `autonomous` avec `--strict`.
3. **Rust FFI v3** (`rust/bot_ai_ffi/src/lib.rs`) : détection dynamique `bot_ai_input_dim()` + `bot_ai_action_dim()` (`48 / 52 / 55`), libération du `Mutex` avant `plan.run()`, reload automatique par `(path, mtime, size)`, vérification ABI côté PHP.
4. **Gate & Entraînement sans fuite** : séparation stricte des graines (`VAL_SEED=20261` interne vs `GATE_SEED=99901` finale), RNG par épisode, projections multi-dimensions pour `--compare`, breakdown par profil/tier + IC 95 % bootstrap apparié, Common Random Numbers dans `ExIt`, restauration `best_raid_state`, helper de transfert sans perte `expand_state_dict_for_schema()`.
5. **Scripts Ops fail-closed & atomiques** : verrou `flock` partagé, téléchargement en staging, Gate fail-closed, swap atomique conjoint `.onnx` + `.champion.pt` + manifeste de provenance `bot_brain.meta.json`, budget CU fail-closed + `H100`, correction badge ledger.

### Phase 2 + 3 Fusionnée — Bot AI `v10` (`194D -> 55 actions`)
Voir détail dans [`BOT_AI_V10_LIFEFORMS_MOONS_PLAN.md`](BOT_AI_V10_LIFEFORMS_MOONS_PLAN.md) : Lifeforms (`48..51`) + Lunes (`52..54`, anti-deadlock cases) en un seul entraînement RTX 5060 Ti (`0 CU`) avec transfert sans perte `v9 -> v10` et une seule compilation ARM64.

### Phase 4 — Bot AI `v11` Parfaite (Physique v2, Entraînement Propre, Gate V11 & Boucle Live)
1. **Lot 4.1 — Simulateur Physique OGame v2 (`ogame_sim.py` + `ogame_vec_env.py`) :**
   - Validation/débit de l'action à `t` **avant** de simuler l'heure `t -> t+1`.
   - Files de construction, recherche et chantier **non-instantanées** (avec `max(4 - lvl/2, 1)`, vrai RRI, Discoverer `-25 %`).
   - Puissance/coût réel des flottes et défenses + pertes en combat (fin des exploits Chasseur léger / Lanceur de missiles).
   - Objectif pur OGame multi-horizon (croissance réelle points OGame + prod/h nette - pertes réelles, suppression des pots-de-vin `r_invest`).
   - Physique exacte : Fusion coupée à `0` deutérium, Plasma + Collecteur additifs, vitesse paramétrable (`1x / 20x / 100x / 1000x`), montée en charge réaliste des colonies, débris/coûts `battle_ffi.py` corrigés (`ion_cannon`, Faucheur/Éclaireur/Boucliers/Satellites).
   - Unification du curriculum 4 tiers + lunes + Lifeforms entre BC, DAgger, PPO et validation.
2. **Lot 4.2 — Entraînement V11 & Trajectoires Live :**
   - Suppression du faux PPO gaussien clampé sur `strategy[4]` (soit couplage réel au sim, soit supervision légère propre) ; couplage réel de `batch_scale` au sim ou suppression de la boucle d'écho.
   - Alignement `gamma=0.985` Critic/PPO, bootstrap itératif du Critic, ancre KL active aussi en fresh run (dès Pass 2), paires dures (*hard negatives*) sur la tour Raid.
   - Récompenses de trajectoires live **différées à l'achèvement** (entre ticks `t` et `t+Δt`), matching battle reports incluant `planet_type` et vols `> 2h`.
   - Nettoyage/suppression du chemin doublon `ml/colab_api_runner.py`.
3. **Lot 4.3 — Promotion Gate V11 & Canari Live :**
   - Tournoi principal `216` empires (`3×3×4×6`) sur `168h`, `seed=99901` jamais vue à l'entraînement.
   - Promotion uniquement si **borne inférieure IC 95 % (bootstrap apparié 2 000 tirages) `> 0`** et **gain médian `>= +1,0 %`** en Points OGame / Prod/h (ou gain Raid majeur sans perte éco `> 0,5 %`).
   - **Vetos durs** : aucune régression `> -2,0 %` sur aucun Profil ni aucun Tier ; choix `#1` valides `>= 99,5 %` ; énergie OK `>= 90 %` ; `1 200` combats FFI partagés (`corr >= 0,92`, `mse <= 0,10`, probes Frigo/Bunker `100 %`, marge `>= 0,50`) ; **24 probes Lunes (`0` soft-lock)** + **24 probes Lifeforms (`0` spam pop)** ; parité ONNX Python ↔ Rust FFI `< 1e-4` ; `bot:benchmark-ai --mode=autonomous --strict` (`0` SQL, `p95 < 1 ms`).
   - **Canari Live Post-MEP** : vérification automatique après 1–2h sur Préprod/Prod (`Chosen == RawTopBucket >= 95 %`, croissance prod/h, taux de défaites offensives) avec rollback 1-commande (`.onnx` + `.champion.pt`).
