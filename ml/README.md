# OGameX Bot AI `v14` (`BotBrainNetV6` — `224D -> 60` active, Action-Aware ONNX + V14 Context Adapter + Rust `tract-onnx` FFI ABI v4)

Voir [`docs/BOT_AI_ARCHITECTURE.md`](file:///home/toor/ogamex_preprod/docs/BOT_AI_ARCHITECTURE.md), [`docs/BOT_AI_V14_PLAN.md`](file:///home/toor/ogamex_preprod/docs/BOT_AI_V14_PLAN.md) et [`ml/bot_ai_schema.json`](file:///home/toor/ogamex_preprod/ml/bot_ai_schema.json) pour la spécification complète des `224` entrées (`104` état : `0..71` classique, `72..79` Formes de vie, `80..83` Lunes, `84..89` Orion/Guerre/Classe d'alliance, `90..95` Guerre/ACS, `96..99` Vision Empire/Rôle planète, `100..103` `GalacticEvents`/ShipArchitect/Orion PvP + `60` masque légal + `60` disponibilité), `60` actions (`0..56` V12 + `57` ACS Attaque + `58` ACS Défense + `59` ShipArchitect), `strategy[6]` (`+acs_appetite`, `+war_posture`) et tour tactique Guerre/Raid `24D`.

## 1. Commandes principales

- **Exporter le jeu de données anonymisé (`224D -> 60`) :**
  ```bash
  d-artisan bot:export-ai-dataset
  ```
- **Synchroniser le replay buffer V14 (14j, purge des anciens `64/72D`) vers Prod `LXC 102` (`192.168.0.188`) :**
  ```bash
  ./scripts/sync_preprod_replay_to_prod.sh
  ```
- **Entraîner sur GPU local (`0 CU`, RTX 5060 Ti 16 Go BF16, `--rl-horizon 96` auto-scalé `24 576 × 96` + `gamma=0.992` + validation `168h`) :**
  ```bash
  COLAB_GPU=LOCAL BOT_ALLOW_LOCAL_FALLBACK=1 bash scripts/run_colab_cli_training.sh
  ```
- **Entraîner via Google Colab CLI (`L4` prioritaire → `T4` secours, avec Promotion Gate V14 `216` empires intégrée) :**
  ```bash
  # Dry-run 0 CU (vérifie le solde CU et la fenêtre)
  ./scripts/bot_ai_batch.sh --dry-run --runs 2 --window 00:00-18:00 --min-cu-balance 50
  # Batch réel
  ./scripts/bot_ai_batch.sh --runs 2 --window 00:00-18:00 --min-cu-balance 50 --note "Batch v14"
  ```
- **Lancer la Promotion Gate V14 (`216` empires × `168h` + 1 200 combats + probes Lunes/FV/Orion/Guerre/ACS) :**
  ```bash
  python3 ml/benchmark_ai.py --onnx Modules/Bots/resources/models/bot_brain.onnx --episodes 216 --horizon 168 --combat-samples 1200
  python3 ml/benchmark_ai.py --onnx scratch/bot_ai/candidat.onnx --compare Modules/Bots/resources/models/bot_brain.onnx --episodes 216 --horizon 168 --combat-samples 1200
  ```
- **API Colab directe (`bot:train-colab`, garde-fou T4 + teardown garanti) :**
  ```bash
  python3 ml/colab_api_runner.py --check   # 0 CU
  d-artisan bot:train-colab --run
  python3 ml/colab_api_runner.py --cleanup
  ```

## 2. Tests, Diagnostics & Déploiement
- **Tests Python (parité schéma PHP/Python `224D -> 60`, Physique v3 CPU/GPU, masquage ONNX, `merge_replay_buffer`, Gate V14 — `35/35`) :**
  ```bash
  python3 -m unittest discover -s ml/tests -v
  ```
- **Recompiler la FFI Rust ABI v4 (`x86_64` Preprod & Prod `LXC 102` — aucun rebuild ARM64 requis) :**
  ```bash
  d-rust
  ```
- **Benchmark live strict sur 100 % des bots & diagnostic flotte complète :**
  ```bash
  d-artisan bot:benchmark-ai --bots=500 --strict
  docker compose exec -T -e BOT_DIAG_LABEL=PREPROD -e BOT_DIAG_HOURS=6 ogamex-app php < scratch/diagnose_all_bots.php
  ```
