# OGameX Bot AI `v9` (`BotBrainNetV5` — 168D Action-Aware ONNX + Rust `tract-onnx` FFI)

Voir [`docs/BOT_AI_ARCHITECTURE.md`](file:///home/toor/ogamex_preprod/docs/BOT_AI_ARCHITECTURE.md) pour les schémas complets et la spécification des `168` entrées / `48` actions.

## 1. Commandes principales

- **Exporter le jeu de données anonymisé :**
  ```bash
  d-artisan bot:export-ai-dataset
  ```
- **Entraîner sur GPU local (`0 CU`, RTX 5060 Ti / CUDA) :**
  ```bash
  COLAB_GPU=LOCAL BOT_ALLOW_LOCAL_FALLBACK=1 bash scripts/run_colab_cli_training.sh
  ```
- **Entraîner via Google Colab CLI (`L4` prioritaire → `T4` secours, avec Promotion Gate 7 jours intégrée) :**
  ```bash
  # Dry-run 0 CU (vérifie le solde CU et la fenêtre)
  ./scripts/bot_ai_batch.sh --dry-run --runs 2 --window 00:00-18:00 --min-cu-balance 50
  # Batch réel
  ./scripts/bot_ai_batch.sh --runs 2 --window 00:00-18:00 --min-cu-balance 50 --note "Batch v9"
  ```
- **Lancer le Tournoi OGame 7 jours (`168h`) & comparer deux modèles ONNX :**
  ```bash
  python3 ml/benchmark_ai.py --onnx Modules/Bots/resources/models/bot_brain.onnx --episodes 72 --horizon 168
  python3 ml/benchmark_ai.py --onnx scratch/bot_ai/candidat.onnx --compare Modules/Bots/resources/models/bot_brain.onnx --episodes 72 --horizon 168
  ```
- **API Colab directe (`bot:train-colab`, garde-fou T4 + teardown garanti) :**
  ```bash
  python3 ml/colab_api_runner.py --check   # 0 CU
  d-artisan bot:train-colab --run
  python3 ml/colab_api_runner.py --cleanup
  ```

## 2. Tests & Déploiement
- **Tests Python (parité CPU/GPU 168D, masquage ONNX, migration Raid, Gate 7 jours) :**
  ```bash
  python3 -m unittest discover -s ml/tests -v
  ```
- **Recompiler la FFI Rust (`x86_64` Preprod + `aarch64` Prod) :**
  ```bash
  d-rust
  ./scripts/build_rust_arm64.sh --push
  ```
- **Benchmark live Laravel (`BOT_AI_MODE=autonomous` par défaut en Prod/Preprod) :**
  ```bash
  d-artisan bot:benchmark-ai --bots=20
  ```
