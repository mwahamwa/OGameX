# Architecture de l'IA OGameX (`BotBrainNetV5` / `v9`)

> **Référence technique à jour (`v9`)** : fonctionnement de l'IA autonome des bots OGameX (`168` entrées avec conscience des actions légales et de l'épargne), moteur d'inférence Rust (`tract-onnx`), simulateur physique multi-jours, Tournoi OGame 7 jours et boucle d'apprentissage Google Colab GPU.

---

## 1. Vue d'ensemble du système (Boucle complète)

```mermaid
flowchart TD
    DB["MariaDB (Planètes, Files, Flottes, Techs)"] --> CTX["BotContext + BotAiFfiService::extractFeatures()"]
    CTX --> FEAT["Vecteur 168 floats (72 état + 48 légalité + 48 avancement épargne)"]
    FEAT --> FFI["Rust FFI libbot_ai_ffi.so (tract-onnx, auto-détection 72/168D)"]
    FFI --> HEADS["4 Sorties ONNX: macro_logits[48] pré-masqués, raid_score[1], batch_scale[1], strategy[4]"]
    HEADS --> EXEC["BotAiFfiService::buildAutonomousActions() -> BotTurnService (97-100% choix #1 directs)"]
    HEADS --> COMBAT["BotCombatService (Veto raid_score + fleet_aggression + Escorte)"]
    EXEC --> LOG["BotAiTrajectoryLogger (trajectories.jsonl)"]
    LOG --> EXPORT["bot:export-ai-dataset (Streaming paginé)"]
    DB --> EXPORT
    EXPORT --> RB["ReplayBuffer Préprod + Prod (.196)"]
    RB --> COLAB["Entraînement GPU (Colab L4/T4 ou RTX 5060 Ti local)"]
    COLAB --> ONNX["Candidat bot_brain.onnx (opset 14, sans LayerNorm)"]
    ONNX --> GATE["Auto-Gate: Tournoi OGame 7 jours (168h) + 600 combats FFI"]
    GATE -->|PROMOTE| DEPLOY["Promotion bot_brain.onnx + bot_brain.champion.pt -> Prod .196"]
    GATE -->|REJECT| ROLLBACK["Rollback champion + snapshot last_candidate.onnx"]
```

---

## 2. Schéma neuronal détaillé (`BotBrainNetV5`, `2,44 M` paramètres)

Le modèle ONNX exporté ([`ml/train_bot_ai.py`](file:///home/toor/ogamex_preprod/ml/train_bot_ai.py)) est volontairement sans `LayerNorm`, `Where` ni `If` pour garantir une compatibilité 100 % native avec le moteur Rust `tract-onnx` (`opset_version=14`, `dynamo=False`).

```mermaid
flowchart LR
    IN["Entrée features[168]"] --> STEM["Macro Stem: Linear(168 -> 384) + SiLU"]
    IN --> LEG["legal_mask[48] (72..119)"]
    IN --> RDY["action_readiness[48] (120..167)"]
    IN --> SLICE["Slice Tactique 18D (extrait de 0..71)"]
    IN -.->|"Critique PPO découplé (exclu ONNX)"| CRIT["value_head: 168 -> 256 -> 2x ResBlock -> V(s)"]

    subgraph MACRO["Tour Macro Action-Aware"]
        STEM --> RB["5x ResBlock(384) -> h[384]"]
        RB --> H_BASE["macro_head(h) [48]"]
        RB --> H_RDY["readiness_gate_head(h) * readiness"]
        RB --> H_LEG["legal_gate_head(h) * legal_mask"]
        H_BASE --> SUM["raw_logits[48]"]
        H_RDY --> SUM
        H_LEG --> SUM
        SUM --> GMASK["Masque intégré: raw - (1 - legal) * has_mask * 1000"]
        RB --> H_BS["batch_scale_head -> Sigmoid [0..1]"]
        RB --> DET["h.detach()"] --> H_ST["strategy_head -> Sigmoid [4]"]
    end

    subgraph RAID["Tour Tactique Raid Isolée (18D)"]
        SLICE --> R_STEM["raid_stem: 18 -> 192 + SiLU"]
        R_STEM --> R_BLK1["raid_block: ResBlock(192)"]
        R_BLK1 --> R_BLK2["raid_block2: ZeroInitResBlock(192)"]
        R_BLK2 --> R_OUT["raid_out: 192 -> 64 -> 1 + Tanh [-1..1]"]
    end

    GMASK --> OUT1["Sortie 1: macro_logits[48]"]
    R_OUT --> OUT2["Sortie 2: raid_score[1]"]
    H_BS --> OUT3["Sortie 3: batch_scale[1]"]
    H_ST --> OUT4["Sortie 4: strategy[4]"]
```

### Pourquoi cette refonte `v9` change tout par rapport à `v7/v8`
1. **Conscience directe de la légalité et de l'avancement d'épargne (`168D`) :** en `v7/v8`, le réseau choisissait à l'aveugle parmi 48 boutons (`95,4%` de ses choix #1 étaient rejetés en Prod !). En `v9`, il voit exactement quelles actions sont faisables/payables maintenant (`legal_mask[48]`) et à quel pourcentage il approche de chaque mine/tech/bâtiment (`action_readiness[48]`).
2. **Masquage légal intégré dans le graphe ONNX :** toutes les actions illégales ou impayables reçoivent `-1000` dans le modèle lui-même → **`97,6%` à `100%` des choix #1 directement acceptés** en jeu réel.
3. **Critic PPO totalement découplé (`value_head(x)`) :** optimisé séparément (`3x` LR, retiré à l'export ONNX), donc les gradients de valeur ne polluent jamais les décisions de l'Actor.
4. **Isolation tactique Raid (`18D` + `Pairwise Margin Ranking`) :** la tour Raid ne lit que les 18 signaux de combat de `0..71` (insensible au profil Mineur/Raideur) et reconnaît un frigo rentable (`+0,997`) face à un bunker (`-1,000`) avec `100%` de séparation.

---

## 3. Ce que voit l'IA : les 168 entrées (`features[168]`)

| Indices | Bloc | Contenu exact |
| --- | --- | --- |
| `0 .. 5` | Ressources & Hangars | `log1p(M, C, D) / 20`, taux de remplissage des dépôts `(0 .. 2.0)` |
| `6 .. 7` | Énergie & Cases | Solde énergétique `/ 5000` (`-1 .. 1`), ratio cases occupées / max |
| `8 .. 15` | Bâtiments clés | Mines M/C/D, Centrale solaire, Robots, Chantier, Labo, Nanites |
| `16 .. 20` | Techs & États | Astrophysique, Plasma, Armes, cargos présents, recherche en cours |
| `21 .. 27` | Profil & Menace | One-hot Profil (`Mineur/Raideur/Scientifique`), Sous-type (`Def/Éq/Off`), menace entrante |
| `28 .. 31` | Contexte Raid | Butin potentiel, débris attendus, défenses cibles, priorité cible (`0` hors raid) |
| `32 .. 63` | Empire, Flotte, Classe | Fusion, dépôts, temp., nb planètes, slots, techs, flotte/défenses, prod/h, files, lune, classe |
| `64 .. 71` | Empire & Escorte | Ratio éco planète/empire, RRI+Labo, marge colos, ratio lourds, défenses lourdes, fuel, distance |
| `72 .. 119` | **`legal_mask[48]`** | `1.0` si l'action est légale, prérequis/plafonds/file OK et payable maintenant, sinon `0.0` (`0` en mode raid) |
| `120 .. 167` | **`action_readiness[48]`** | Avancement d'épargne `[0..1]` (`min(m/cm, c/cc, d/cd)`, `0.05` si dépasse le hangar) ; index `167` = meilleure cible d'épargne mine/tech/fusion/nanite |

---

## 4. Les 48 actions Macro (`macro_logits[48]`)

- **`0 .. 12` (13 Bâtiments) :** Mines (`M=0, C=1, D=2`), Solaire (`3`), Fusion (`4`), Hangars M/C/D (`5, 6, 7`), Robots (`8`), Chantier (`9`), Labo (`10`), Nanite (`11`), Terraformeur (`12`).
- **`13 .. 27` (15 Recherches) :** Astrophysique (`13`), Énergie (`14`), Plasma (`15`), Ordinateur (`16`), Espionnage (`17`), Armes (`18`), Bouclier (`19`), Protection (`20`), Combustion (`21`), Impulsion (`22`), Hyperespace prop. (`23`), Laser (`24`), Ions (`25`), Hyperespace tech (`26`), RRI (`27`).
- **`28 .. 46` (19 Unités & Défenses) :** PT (`28`), GT (`29`), Ch.léger (`30`), Ch.lourd (`31`), Croiseur (`32`), VB (`33`), Traqueur (`34`), Bombardier (`35`), Destructeur (`36`), Recycleur (`37`), Sonde (`38`), Sat.solaire (`39`), Éclaireur (`40`), LM (`41`), LL (`42`), AL (`43`), Gauss (`44`), Plasma (`45`), Vaisseau de colo (`46`).
- **`47` (Stratégique) :** `save_resources` — épargner délibérément pour une grosse mine, tech ou centrale plutôt que gaspiller en petites unités.

---

## 5. Simulateur multi-jours, Entraînement & Tournoi OGame 7 jours

- **Simulateur physique 1:1 PHP ↔ Python ↔ GPU ([`ml/ogame_sim.py`](file:///home/toor/ogamex_preprod/ml/ogame_sim.py) & [`ml/ogame_vec_env.py`](file:///home/toor/ogamex_preprod/ml/ogame_vec_env.py)) :**
  - Pas réel d'`1 heure` virtuelle (`SIM_SPEED = 20`, rollouts PPO de `48h` avec `gamma = 0.985`, Tournoi d'évaluation sur **`168h` = 7 jours complets**).
  - Règles exactes Gameforge & PHP : consommation de deutérium de la Centrale à Fusion, temps de construction (Robots + Nanite) et de recherche (Labo + RRI), pertes réelles par débordement de hangars, menaces de raids ennemis sur stocks non défendus, vrais points OGame (`1 pt = 1 000 ressources`) — **zéro bonus artificiel par bâtiment**.
  - Débit GPU mesuré : `~135 000–160 000` heures simulées/sec sur RTX 5060 Ti (`BF16` + `torch.compile`).
- **Résultats de référence (`v9+29177842` vs `v8+e05b6ccb` vs Bot Math ROI sur Tournoi 7 jours, 72 empires) :**
  - **Bot Math ROI :** `+222 077 pts` | `+3 089 040 prod/h`
  - **Ancienne IA `v8` :** `+252 033 pts` | `+3 286 480 prod/h` | `30,5%` choix #1 valides (`4,6%` en Prod)
  - **Nouvelle IA `v9` :** **`+296 840 pts` (`+17,8%` vs `v8`, `+33,7%` vs ROI)** | **`+3 680 276 prod/h` (`+12,0%`)** | **`100%` choix #1 valides (`97,6%` en Prod live)** | **Raid `100%` Frigo/Bunker**.
- **Hors périmètre neuronal actuel (`v9`, gérés par services PHP dédiés) :** lunes (`BotMoonService`), Formes de vie (`BotLifeformService` — Phase 1 déployée en Préprod), coordonnées de colonisation (`BotColonizationService`) et fleetsave (`BotFleetsaveService`).

---

## 6. Contrat d'ABI, Sécurité & Feuille de route (`v9 -> v10 -> v11`)

- **Contrat de schéma partagé :** [`ml/bot_ai_schema.json`](file:///home/toor/ogamex_preprod/ml/bot_ai_schema.json) définit la version du schéma (`schema_version`), les dimensions (`base_feature_dim`, `macro_action_dim`, `feature_dim`), les indices tactiques et les règles de projection inter-versions (`72D / 168D / 184D / 194D`) vérifiées par tests *Golden Vectors* PHP ↔ Python.
- **Rust FFI (`libbot_ai_ffi.so`, ABI v3) :** détecte dynamiquement `bot_ai_input_dim()` **et** `bot_ai_action_dim()` (`48 / 52 / 55`), libère le verrou global avant l'inférence (`Arc` cloné), et recharge automatiquement le modèle en cas de changement de `(path, mtime, size)`.
- **Promotion Gate fail-closed & atomique :** graine d'évaluation finale (`GATE_SEED=99901`) strictement disjointe de la validation interne d'entraînement (`VAL_SEED=20261`), projection multi-dimensions lors du `--compare`, vérification par profil/tier + bootstrap apparié, staging avant remplacement atomique (`.onnx` + `.champion.pt` + `bot_brain.meta.json`) et contrôle PHP réel `bot:benchmark-ai --strict` en mode `autonomous`.
- **Feuille de route complète :** voir [`BOT_AI_V10_LIFEFORMS_MOONS_PLAN.md`](BOT_AI_V10_LIFEFORMS_MOONS_PLAN.md) et l'audit détaillé [`BOT_AI_V11_AUDIT_AND_PHASE4_PLAN.md`](BOT_AI_V11_AUDIT_AND_PHASE4_PLAN.md) (Phase 1.5 Fondations → Phase 2+3 Lifeforms & Lunes `194D -> 55` → Phase 4 `v11` Physique v2 & Gate statistique).
