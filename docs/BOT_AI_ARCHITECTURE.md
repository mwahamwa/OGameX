# Architecture de l'IA OGameX (`BotBrainNetV6` / `v14`)

> **Référence technique à jour (`v14+d6dc78e2`)** : fonctionnement de l'IA autonome des bots OGameX (`224` entrées : `104` état incluant Formes de vie, Lunes, Project Orion, Guerre/ACS, Vision Empire & Modules Custom + `60` légalité + `60` avancement épargne → `60` actions, `strategy[6]`, tour tactique Guerre/Raid `24D`), moteur d'inférence Rust **ABI v4** (`tract-onnx`, rétro-compatible `72/168/184/194/204/224D`), simulateur **Physique v3** multi-jours (`--rl-horizon 96`, `gamma=0.992`), **Gate V14 statistique** (`216` empires × `168h` / `1 200` combats FFI / sondes Lunes, Formes de vie, Orion, Guerre/Paix & ACS) et pipeline GPU local RTX 5060 Ti (`0 CU`) / Prod `LXC 102` (`192.168.0.188`, `x86_64`).

---

## 1. Vue d'ensemble du système (Boucle complète)

```mermaid
flowchart TD
    DB["MariaDB (Planètes, Lunes, Formes de vie, Files, Flottes, Techs)"] --> CTX["BotContext + BotAiFfiService::evaluatePlanetActionState() (0 SQL)"]
    CTX --> FEAT["Vecteur 224 floats (104 état + 60 légalité + 60 avancement épargne)"]
    FEAT --> FFI["Rust FFI libbot_ai_ffi.so ABI v4 (tract-onnx, lock-free Arc, 72..224D, strategy 4/6)"]
    FFI --> HEADS["4 Sorties ONNX: macro_logits[60] pré-masqués, raid_score[1], batch_scale[1], strategy[6]"]
    HEADS --> EXEC["BotAiFfiService::buildAutonomousActions() -> BotTurnService (100% choix #1 directs, anti-deadlock Lunes, Orion, ACS, ShipArchitect)"]
    HEADS --> COMBAT["BotCombatService + BotAcsService (Veto raid_score 24D + war_posture + acs_appetite)"]
    EXEC --> LOG["BotAiTrajectoryLogger (trajectories.jsonl + schema_version=14)"]
    LOG --> EXPORT["bot:export-ai-dataset (Planètes + Lunes, 168..224D)"]
    DB --> EXPORT
    EXPORT --> RB["ReplayBuffer Préprod + Prod (LXC 102 / 192.168.0.188)"]
    RB --> COLAB["Entraînement GPU (RTX 5060 Ti local 0 CU, horizon 96h, gamma=0.992)"]
    COLAB --> ONNX["Candidat bot_brain.onnx (opset 14, sans LayerNorm, staging)"]
    ONNX --> GATE["Gate V14 fail-closed: 216 empires (168h) + 1 200 combats FFI + 100 probes Lunes/FV/Orion/Guerre/ACS + parité Rust"]
    GATE -->|PROMOTE| DEPLOY["Promotion atomique bot_brain.onnx + bot_brain.meta.json + champion.pt -> Prod LXC 102"]
    GATE -->|REJECT| ROLLBACK["Rollback atomique champion + snapshot last_candidate.onnx"]
```

---

## 2. Schéma neuronal détaillé (`BotBrainNetV5` `v11`, `194D -> 55`, `8,4 Mo` ONNX)

Le modèle ONNX exporté ([`ml/train_bot_ai.py`](file:///home/toor/ogamex_preprod/ml/train_bot_ai.py)) est volontairement sans `LayerNorm`, `Where` ni `If` pour garantir une compatibilité 100 % native avec le moteur Rust `tract-onnx` (`opset_version=14`, `dynamo=False`, parité PyTorch ↔ Rust mesurée à `4×10⁻⁷` sur les probabilités et `100 %` d'accord top-1).

```mermaid
flowchart LR
    IN["Entrée features[194]"] --> STEM["Macro Stem: Linear(194 -> 384) + SiLU"]
    IN --> LEG["legal_mask[55] (84..138)"]
    IN --> RDY["action_readiness[55] (139..193)"]
    IN --> SLICE["Slice Tactique 18D (extrait de 0..71)"]
    IN -.->|"Critique PPO découplé (exclu ONNX)"| CRIT["value_head: 194 -> 256 -> 2x ResBlock -> V(s)"]

    subgraph MACRO["Tour Macro Action-Aware (Planètes + Formes de vie + Lunes)"]
        STEM --> RB["5x ResBlock(384) -> h[384]"]
        RB --> H_BASE["macro_head(h) [55]"]
        RB --> H_RDY["readiness_gate_head(h) * readiness"]
        RB --> H_LEG["legal_gate_head(h) * legal_mask"]
        H_BASE --> SUM["raw_logits[55]"]
        H_RDY --> SUM
        H_LEG --> SUM
        SUM --> GMASK["Masque intégré: raw - (1 - legal) * has_mask * 1000"]
        RB --> H_BS["batch_scale_head -> Sigmoid [0..1] (couplé sim)"]
        RB --> DET["h.detach()"] --> H_ST["strategy_head -> Sigmoid [4] (MSE supervisé)"]
    end

    subgraph RAID["Tour Tactique Raid Isolée (18D)"]
        SLICE --> R_STEM["raid_stem: 18 -> 192 + SiLU"]
        R_STEM --> R_BLK1["raid_block: ResBlock(192)"]
        R_BLK1 --> R_BLK2["raid_block2: ZeroInitResBlock(192)"]
        R_BLK2 --> R_OUT["raid_out: 192 -> 64 -> 1 + Tanh [-1..1]"]
    end

    GMASK --> OUT1["Sortie 1: macro_logits[55]"]
    R_OUT --> OUT2["Sortie 2: raid_score[1]"]
    H_BS --> OUT3["Sortie 3: batch_scale[1]"]
    H_ST --> OUT4["Sortie 4: strategy[4]"]
```

### Ce que la refonte `v11` (`194D -> 55`) apporte par rapport à `v9`
1. **Conscience directe de la légalité, de l'épargne, des Formes de vie et des Lunes (`194D -> 55`) :** transfert sans perte (`69/69` tenseurs) depuis `v9`, masque légal `-1000` dans le graphe ONNX, et **invariant dur anti-deadlock lunaire** (dès qu'une lune n'a plus que `<= 1` case libre, seule `lunar_base` est légale).
2. **Simulateur Physique v2 sans triche (`ml/ogame_sim.py` & `ml/ogame_vec_env.py`) :** validation/débit avant l'heure simulée `t -> t+1`, vraies files de construction/recherche/chantier non instantanées (`max(4 - lvl/2, 1)`, RRI, Explorateur `-25%`), puissance réelle de flotte/défense + attrition (fin de l'exploit Chasseur léger / Lanceur de missiles), coupure Fusion sans deutérium, bonus Plasma + Collecteur + Formes de vie additifs, suppression des pots-de-vin `r_invest`.
3. **Critic PPO découplé & têtes propres :** `value_head(x)` aligné à `gamma=0.985` (bootstrap 2 étapes), fin du faux PPO gaussien sur `strategy[4]`, `batch_scale` couplé à la simulation et protégé contre l'auto-écho live, ancre KL active dès la Passe 2 en fresh run, `ExIt` avec Common Random Numbers (CRN).
4. **Isolation tactique Raid (`18D` + `Pairwise Margin Ranking` + hard negatives Frigo/Bunker) :** `corr=0,9745`, `mse=0,0311`, `100 %` de séparation Frigo (`+0,949`) vs Bunker (`-0,807`), `bot_combat` totalement isolé de `self::$lastStrategy` en PHP.

---

## 3. Ce que voit l'IA : les 194 entrées (`features[194]`)

| Indices | Bloc | Contenu exact |
| --- | --- | --- |
| `0 .. 5` | Ressources & Hangars | `log1p(M, C, D) / 20`, taux de remplissage des dépôts `(0 .. 2.0)` |
| `6 .. 7` | Énergie & Cases | Solde énergétique `/ 5000` (`-1 .. 1`), ratio cases occupées / max (Terraformeur + bâtiments lunaires inclus) |
| `8 .. 15` | Bâtiments clés | Mines M/C/D, Centrale solaire, Robots, Chantier, Labo, Nanites |
| `16 .. 20` | Techs & États | Astrophysique, Plasma, Armes, cargos présents, recherche en cours |
| `21 .. 27` | Profil & Menace | One-hot Profil (`Mineur/Raideur/Scientifique`), Sous-type (`Def/Éq/Off`), menace entrante live (`[27]`) |
| `28 .. 31` | Contexte Raid | Butin potentiel, débris attendus, défenses cibles, priorité cible (`0` hors raid) |
| `32 .. 63` | Empire, Flotte, Classe | Fusion, dépôts, temp., nb planètes (hors lunes), slots, techs, flotte/défenses, prod/h, files, lune, classe |
| `64 .. 71` | Empire & Escorte | Ratio éco planète/empire, RRI+Labo, marge colos, ratio lourds, défenses lourdes, fuel, distance |
| `72 .. 79` | **Formes de vie (`8D`)** | `has_lifeform`, `lf_unlocked_slots / 18`, goulot pop/nourriture, bonus M/C/D, bonus combat/expédition (`0` SQL), meilleur ratio ROI FV vs mines |
| `80 .. 83` | **Lunes (`4D`)** | `lunar_base / 15`, `sensor_phalanx / 12`, `jump_gate / 3`, `empire_moon_count / 10` (`is_moon` déjà en `[57]`) |
| `84 .. 138` | **`legal_mask[55]`** | `1.0` si l'action est légale, prérequis/plafonds/file/anti-deadlock OK et payable maintenant, sinon `0.0` (`0` en mode raid) |
| `139 .. 193` | **`action_readiness[55]`** | Avancement d'épargne `[0..1]` (`min(m/cm, c/cc, d/cd)`, `0.05` si dépasse le hangar) ; index `186` = meilleure cible d'épargne |

---

## 4. Les 55 actions Macro (`macro_logits[55]`)

- **`0 .. 12` (13 Bâtiments) :** Mines (`M=0, C=1, D=2`), Solaire (`3`), Fusion (`4`), Hangars M/C/D (`5, 6, 7`), Robots (`8`), Chantier (`9`), Labo (`10`), Nanite (`11`), Terraformeur (`12`).
- **`13 .. 27` (15 Recherches) :** Astrophysique (`13`), Énergie (`14`), Plasma (`15`), Ordinateur (`16`), Espionnage (`17`), Armes (`18`), Bouclier (`19`), Protection (`20`), Combustion (`21`), Impulsion (`22`), Hyperespace prop. (`23`), Laser (`24`), Ions (`25`), Hyperespace tech (`26`), RRI (`27`).
- **`28 .. 46` (19 Unités & Défenses) :** PT (`28`), GT (`29`), Ch.léger (`30`), Ch.lourd (`31`), Croiseur (`32`), VB (`33`), Traqueur (`34`), Bombardier (`35`), Destructeur (`36`), Recycleur (`37`), Sonde (`38`), Sat.solaire (`39`), Éclaireur (`40`), LM (`41`), LL (`42`), AL (`43`), Gauss (`44`), Plasma (`45`), Vaisseau de colo (`46`).
- **`47` (Stratégique) :** `save_resources` — épargner délibérément pour une grosse mine, tech ou centrale plutôt que gaspiller en petites unités (parité stricte 1:1 `legal[47]`).
- **`48 .. 51` (4 Macro-actions Formes de vie) :** `lifeform:unlock_pop` (`48`, masqué si paliers débloqués), `lifeform:econ_building` (`49`), `lifeform:tech_econ` (`50`), `lifeform:tech_fleet` (`51`) — le choix exact d'espèce/ROI/artefacts reste en PHP dans `BotLifeformService`.
- **`52 .. 54` (3 Infrastructures Lunaires) :** `build_building:lunar_base` (`52`), `build_building:sensor_phalanx` (`53`), `build_building:jump_gate` (`54`) — masqués sur planètes ; sur lune à `<= 1` case libre, **seul `52` est autorisé**.

---

## 5. Simulateur Physique v2, Entraînement & Gate V11 (216 empires)

- **Simulateur Physique v2 1:1 PHP ↔ Python ↔ GPU ([`ml/ogame_sim.py`](file:///home/toor/ogamex_preprod/ml/ogame_sim.py) & [`ml/ogame_vec_env.py`](file:///home/toor/ogamex_preprod/ml/ogame_vec_env.py)) :**
  - Pas réel d'`1 heure` virtuelle (`SIM_SPEED = 20`, rollouts PPO de `48h` avec `gamma = 0.985`, Tournoi Gate V11 sur **`216` empires × `168h` = 7 jours complets**, `seed=99901` strictement disjoint de `VAL_SEED=20261`).
  - Règles exactes Gameforge & PHP : débit avant tick `t -> t+1`, files non instantanées (`max(4 - lvl/2, 1)`, RRI, Explorateur `-25%`), coupure Fusion sans deutérium, bonus Plasma + Collecteur + Formes de vie additifs, puissance réelle de flotte/défense + attrition, débris FFI navires uniquement (`battle_ffi.py`), curriculum unifié 4 tiers + Lunes + Formes de vie, zéro pot-de-vin `r_invest`.
  - Débit GPU mesuré : `~129 000–156 000` heures simulées/sec sur RTX 5060 Ti (`BF16` + `torch.compile`).
- **Résultats de référence Gate V11 (`216` empires, `1 200` combats FFI, `seed=99901`, `0 CU` sur RTX 5060 Ti) :**
  - **Bot Math ROI :** `+159 724 pts` | `+2 857 807 prod/h`
  - **Ancien champion Prod `v9` (`4c02aa08786d`, `168D -> 48`) :** `+180 598 pts` | `+2 509 127 prod/h` | Raid `corr=0,9534`, `mse=0,0664`
  - **Nouveau champion `v11+bc998dfe` (`194D -> 55`, transfert sans perte depuis `v9`) :** **`+224 388 pts` (`+24,2%` vs `v9`, `+40,5%` vs ROI)** | **`+3 224 555 prod/h` (`+28,5%` vs `v9`, `+12,8%` vs ROI)** | **`100,0%` choix #1 valides**, **`99,8%` énergie OK** | **24 probes Lunes : `0` blocages / `100%` bases lunaires** | **24 probes Formes de vie : `0` spam pop / `100%` adoption** | **Raid `corr=0,9745`, `mse=0,0311`, `100%` Frigo/Bunker (marge min `1,65`)** | **IC 95% bootstrap `[+9,55 ; +11,90]`**, zéro régression profil/tier.
  - **Benchmark live Préprod (`bot:benchmark-ai --bots=30 --strict`) :** `363` planètes, **`0` SQL**, **`192,42 µs` avg / `272,6 µs` p95**, **`363/363` (100 %) sécurité**, Frigo `+0,9990` vs Bunker `-0,5260`.
- **Hors périmètre neuronal (volontairement déterministes en PHP) :** opérations lunaires tactiques (`BotMoonService` : Porte de saut, Phalange, Destruction de lune), adoption/artefacts détaillés (`BotLifeformService`), coordonnées de colonisation (`BotColonizationService`) et fleetsave (`BotFleetsaveService`).

---

## 6. Contrat d'ABI, Sécurité & Opérations (`v11`)

- **Contrat de schéma partagé :** [`ml/bot_ai_schema.json`](file:///home/toor/ogamex_preprod/ml/bot_ai_schema.json) (`schema_version: 11`, `model_version: "v11"`, `84 / 55 / 194`) définit les dimensions, les indices tactiques et les règles de projection inter-versions (`72D / 168D / 184D / 194D`) vérifiées par tests *Golden Vectors* PHP ↔ Python (`ml/tests` `31/31`, `BotAiFfiTest` `50/50`).
- **Rust FFI (`libbot_ai_ffi.so`, ABI v3) :** détecte dynamiquement `bot_ai_input_dim()` (`72/168/184/194`) **et** `bot_ai_action_dim()` (`48/52/55`), libère le verrou global avant l'inférence (`Arc` cloné), et recharge automatiquement le modèle en cas de changement de `(path, mtime, size)`.
- **Promotion Gate V11 fail-closed & atomique :** graine d'évaluation finale (`GATE_SEED=99901`) strictement disjointe (`VAL_SEED=20261`), projection multi-dimensions lors du `--compare`, `216` empires + bootstrap 95% CI + vetos profil/tier (`-2,0%`) + `48` probes Lunes/Formes de vie + `1 200` combats FFI + parité Python↔Rust (`< 5e-4`), staging avant remplacement atomique (`.onnx` + `bot_brain.meta.json` + `.champion.pt`) et contrôle PHP réel `bot:benchmark-ai --strict` en mode `autonomous`.
- **Documentation & plan complet :** [`BOT_AI_V10_LIFEFORMS_MOONS_PLAN.md`](BOT_AI_V10_LIFEFORMS_MOONS_PLAN.md) et [`BOT_AI_V11_AUDIT_AND_PHASE4_PLAN.md`](BOT_AI_V11_AUDIT_AND_PHASE4_PLAN.md).
