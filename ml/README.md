# OGameX Bot AI `v12` (`BotBrainNetV5` — `204D -> 57` active, Action-Aware ONNX + Rust `tract-onnx` FFI ABI v3)

Voir [`docs/BOT_AI_ARCHITECTURE.md`](file:///home/toor/ogamex_preprod/docs/BOT_AI_ARCHITECTURE.md) et [`ml/bot_ai_schema.json`](file:///home/toor/ogamex_preprod/ml/bot_ai_schema.json) pour la spécification complète des `204` entrées (`90` état : `0..71` classique, `72..79` Formes de vie, `80..83` Lunes, `84..89` Orion/Guerre/Classe d'alliance + `57` masque légal + `57` disponibilité) et `57` actions (`0..47` classique, `48..51` Formes de vie, `52..54` Lunes, `55..56` Orion).

## 1. Commandes principales

- **Exporter le jeu de données anonymisé (`204D -> 57`) :**
  ```bash
  d-artisan bot:export-ai-dataset
  ```
- **Synchroniser le replay buffer V12 (14j, purge des anciens `64/72D`) vers Prod `LXC 102` (`192.168.0.188`) :**
  ```bash
  ./scripts/sync_preprod_replay_to_prod.sh
  ```
- **Entraîner sur GPU local (`0 CU`, RTX 5060 Ti 16 Go BF16 saturée ~93% / 11.5 GiB) :**
  ```bash
  COLAB_GPU=LOCAL BOT_ALLOW_LOCAL_FALLBACK=1 bash scripts/run_colab_cli_training.sh
  ```
- **Entraîner via Google Colab CLI (`L4` prioritaire → `T4` secours, avec Promotion Gate V11 `216` empires intégrée) :**
  ```bash
  # Dry-run 0 CU (vérifie le solde CU et la fenêtre)
  ./scripts/bot_ai_batch.sh --dry-run --runs 2 --window 00:00-18:00 --min-cu-balance 50
  # Batch réel
  ./scripts/bot_ai_batch.sh --runs 2 --window 00:00-18:00 --min-cu-balance 50 --note "Batch v11"
  ```
- **Lancer la Promotion Gate V11 (`216` empires × `168h` + 1 200 combats + probes Lunes & Formes de vie) :**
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
- **Tests Python (parité schéma PHP/Python `204D -> 57`, Physique v2 CPU/GPU, masquage ONNX, `merge_replay_buffer`, Gate V12 — `35/35`) :**
  ```bash
  python3 -m unittest discover -s ml/tests -v
  ```
- **Recompiler la FFI Rust ABI v3 (`x86_64` Preprod & Prod `LXC 102` — aucun rebuild ARM64 requis) :**
  ```bash
  d-rust
  ```
- **Benchmark live strict sur 100 % des bots & diagnostic flotte complète :**
  ```bash
  d-artisan bot:benchmark-ai --bots=500 --strict
  docker compose exec -T -e BOT_DIAG_LABEL=PREPROD -e BOT_DIAG_HOURS=6 ogamex-app php < scratch/diagnose_all_bots.php
  ```
