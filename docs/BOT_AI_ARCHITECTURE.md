# Architecture de l'IA OGameX (`BotBrainNetV4` / v7)

> **Référence technique complète** : fonctionnement de l'IA autonome des bots OGameX, architecture neuronale, moteur de décision PHP + Rust (`tract-onnx`), boucle d'apprentissage Google Colab GPU et points d'amélioration identifiés.

---

## 1. Vue d'ensemble du système (Boucle complète)

```mermaid
flowchart TD
    DB["MariaDB (Planètes, Files, Flottes, Techs)"] --> CTX["BotContext + BotAiFfiService::extractFeatures()"]
    CTX --> FEAT["Vecteur 72 floats normalisés (Empire + Planète + Tactique)"]
    FEAT --> FFI["Rust FFI libbot_ai_ffi.so (tract-onnx, CPU ~0.5-1.9 ms)"]
    FFI --> HEADS["4 Sorties ONNX: macro_logits[48], raid_score[1], batch_scale[1], strategy[4]"]
    HEADS --> MASK["Masquage Légal PHP (Ressources, Prérequis, Files, Caps, Énergie)"]
    MASK --> SOFTMAX["Masked Softmax + Top Action exécutée par BotTurnService"]
    HEADS --> COMBAT["BotCombatService (Veto raid_score + fleet_aggression + Escorte)"]
    TOP["Actions exécutées + Résultats combats"] --> LOG["BotAiTrajectoryLogger (bot_ai_trajectories.jsonl)"]
    LOG --> EXPORT["bot:export-ai-dataset (Streaming paginé 1000/bloc)"]
    DB --> EXPORT
    EXPORT --> RB["ReplayBuffer Préprod + Prod (.196)"]
    RB --> COLAB["Entraînement GPU Google Colab (G4 / A100 / L4 / T4)"]
    COLAB --> ONNX["Nouveau modèle candidat bot_brain.onnx (opset 14)"]
    ONNX --> GATE["Auto-Gate (benchmark_ai.py vs champion actuel)"]
    GATE -->|PROMOTE| DEPLOY["MEP Auto Préprod + Prod .196"]
    GATE -->|REJECT| ROLLBACK["Rollback champion + snapshot last_candidate.onnx"]
```

---

## 2. Schéma neuronal détaillé (`BotBrainNetV4`, ~1,82 M paramètres)

Le modèle ONNX exporté ([`train_bot_ai.py`](file:///home/toor/ogamex_preprod/ml/train_bot_ai.py)) est volontairement sans `LayerNorm` pour garantir une compatibilité 100 % native avec le moteur d'inférence Rust `tract-onnx` (`opset_version=14`). Il possède **deux tours spécialisées** : une **Tour Macro Résiduelle** (`384 × 5`) et une **Tour Tactique Raid Isolée** (`18 → 192 → 1`).

```mermaid
flowchart LR
    IN["Entrée features[72]"] --> STEM["Macro Stem: Linear(72 -> 384) + SiLU"]
    IN --> SLICE["Slice Tactique 18D: armes, menaces, butin, débris, défenses, flotte, classe, distance, fuel"]

    subgraph MACRO["Tour Macro Résiduelle (~1.7M params)"]
        STEM --> RB1["ResBlock 1 (384 -> 384 -> 384, x + 0.5*h)"]
        RB1 --> RB2["ResBlock 2"]
        RB2 --> RB3["ResBlock 3"]
        RB3 --> RB4["ResBlock 4"]
        RB4 --> RB5["ResBlock 5 -> Représentation h[384]"]
    end

    RB5 --> H_ACT["macro_head: 384 -> 288 -> SiLU -> 48 (Logits bruts 0..47)"]
    RB5 --> H_BS["batch_scale_head: 384 -> 64 -> SiLU -> 1 -> Sigmoid [0..1]"]
    RB5 --> DET["h.detach() (stop-gradient)"]
    DET --> H_ST["strategy_head: 384 -> 64 -> SiLU -> 4 -> Sigmoid [0..1]"]
    RB5 -.->|"Critique PPO (retiré à l'export ONNX)"| H_VAL["value_head: 384 -> 128 -> SiLU -> 1 (V(s))"]

    subgraph RAID["Tour Tactique Raid Isolée (~110k params)"]
        SLICE --> R_STEM["raid_stem: Linear(18 -> 192) + SiLU"]
        R_STEM --> R_BLK["raid_block: ResBlock(192)"]
        R_BLK --> R_OUT["raid_out: 192 -> 64 -> SiLU -> 1 -> Tanh [-1..1]"]
    end

    H_ACT --> OUT1["Sortie 1: macro_logits[48]"]
    R_OUT --> OUT2["Sortie 2: raid_score[1]"]
    H_BS --> OUT3["Sortie 3: batch_scale[1]"]
    H_ST --> OUT4["Sortie 4: strategy[4]"]
```

### Pourquoi cette architecture double tour ?
1. **Isolation tactique (`raid_score` sur `18D` uniquement) :** un bot `MINEUR` ou `RAIDEUR` voit le combat uniquement selon les forces militaires, technologies de combat, défense cible, fuel et rentabilité — **jamais biaisé par l'économie ou son humeur**.
2. **`h.detach()` sur `strategy[4]` :** empêche les 4 curseurs stratégiques continus (`expedition_appetite`, `merchant_urgency`, `colonize_priority`, `fleet_aggression`) d'injecter du bruit de gradient dans les représentations de construction (`macro_logits`).
3. **Logits bruts en sortie (`bot_ai_predict_v5`) :** l'IA ne renvoie pas des probabilités déjà normalisées, mais des scores bruts. C'est PHP qui met à `-inf` toutes les actions illégales avant le `Softmax` — garantissant **0 % d'actions impossibles** en jeu.

---

## 3. Ce que voit l'IA : les 72 dimensions en entrée (`features[72]`)

| Indices | Bloc | Contenu exact |
|---|---|---|
| `0 .. 5` | Ressources & Stockage | `log1p(M, C, D) / 20`, taux de remplissage des dépôts `(0 .. 2.0)` |
| `6 .. 7` | Énergie & Place | Solde énergétique `/ 5000` (`-1 .. 1`), ratio cases occupées / max |
| `8 .. 15` | Infrastructures | Mines M/C/D, Centrale solaire, Usine robots, Chantier, Labo, Nanites |
| `16 .. 20` | Techs & États | Astrophysique, Plasma, Armes, a-des-cargos, recherche en cours |
| `21 .. 27` | Profil & Menace | One-hot Profil (`Mineur/Raideur/Scientifique`), Sous-type (`Def/Éq/Off`), alerte menace |
| `28 .. 31` | Contexte Raid | Butin potentiel, débris attendus, défenses cibles, priorité cible (`0` hors raid) |
| `32 .. 44` | Avancé & Empire | Fusion, dépôts, temp., nb planètes, slots flottes/expé, énergie/ordi/propulseurs/combat |
| `45 .. 57` | Flotte & Prod | Logs quantités (combat, def, cargos, prod horaire M/C/D, sats, foreuses, recycleurs, sondes), files, lune |
| `58 .. 63` | Classe & Ratios | Collecteur/Général/Explorateur, ratio énergie `max/used`, déséquilibre `M vs 1.5C`, ratio deut |
| `64 .. 71` | Empire & Escorte `v6+` | Ratio éco planète/empire, RRI+Labo, marge colonisation, ratio vaisseaux lourds, défenses lourdes cible, capa, fuel, distance |

---

## 4. Les 48 actions Macro (`macro_logits[48]`)

- **`0 .. 12` (13 Bâtiments) :** Mines (`M=0, C=1, D=2`), Centrale solaire (`3`), Fusion (`4`), Hangars M/C/D (`5, 6, 7`), Robots (`8`), Chantier (`9`), Labo (`10`), Nanite (`11`), Terraformer (`12`).
- **`13 .. 27` (15 Recherches) :** Astrophysique (`13`), Énergie (`14`), Plasma (`15`), Ordinateur (`16`), Espionnage (`17`), Armes (`18`), Bouclier (`19`), Protection (`20`), Combustion (`21`), Impulsion (`22`), Hyperespace prop. (`23`), Laser (`24`), Ions (`25`), Hyperespace tech (`26`), RRI (`27`).
- **`28 .. 46` (19 Unités & Défenses) :** PT (`28`), GT (`29`), Ch.léger (`30`), Ch.lourd (`31`), Croiseur (`32`), VB (`33`), Traqueur (`34`), Bombardier (`35`), Destructeur (`36`), Recycleur (`37`), Sonde (`38`), Sat.solaire (`39`), Éclaireur (`40`), LM (`41`), LL (`42`), AL (`43`), Gauss (`44`), Plasma (`45`), Colo (`46`).
- **`47` (Stratégique) :** `save_resources` — économiser explicitement sans vider les ressources dans des vaisseaux.

---

## 5. Pipeline d'entraînement Multi-Passes (Google Colab GPU)

```mermaid
flowchart LR
    D["ReplayBuffer (Snapshots + Exemples RL 5-step AWR + Vrais Combats)"] --> P1_BC
    subgraph PASS1["Passe 1: Fondation"]
        P1_BC["Stage A1: Masked-Logit BC (60 epochs)"] --> P1_CR["Critic Warmup (5 epochs)"]
        P1_CR --> P1_R["Stage A2: Tour Raid FFI + DB (50 epochs)"]
        P1_R --> P1_PPO["Stage B: PPO Vectorisé 32k mondes + EMA 0.88"]
    end
    PASS1 --> CHECK["Meilleur checkpoint EMA"]
    subgraph PASSN["Passes 2 à 4: Auto-Amélioration Sans Oubli"]
        CHECK --> EXIT["ExIt: Lookahead 4096 mondes x 8 branches"]
        CHECK --> DAG["DAgger: États d'erreur vs Teacher"]
        EXIT --> MIX["Inline Replay GPU (ExIt + DAgger + Top-AWR)"]
        DAG --> MIX
        MIX --> PN_PPO["Stage B: PPO + Gaussian Strategy RL + Raid Holdout"]
    end
    PN_PPO --> EXPORT["Export ONNX CPU -> Auto-Gate -> BotAiFfiTest -> MEP Prod"]
```

### Mécanismes clés anti-oubli (`v5 → v7`)
- **Pas de réinitialisation BC en Passe 2+ :** les passes 2 à 4 repartent du meilleur modèle EMA et injectent un replay GPU (`ExIt` + `DAgger` plafonné + meilleures transitions réelles pondérées par `return_5step` AWR).
- **Avantage PPO dual découplé :** `macro_logits` apprend uniquement sur la récompense OGame pure (`b_adv`), tandis que `strategy[4]` apprend sur sa propre récompense contextuelle (`b_st_adv` pour expéditions/marchand/colos/agression).
- **Simulateur 1:1 synchronisé (`ogame_vec_env.py`) :** tourne à **`148 500+` pas complets/sec sur L4** (~1M+ en rollout pur sur RTX 5060 Ti) grâce à `F.one_hot`, TF32, `observe_step()` et `torch.compile(forward_with_value)`.
