# Phase 19 — OGameX Bot AI v3 (Colab API / T4 + Rust `tract-onnx` FFI)

## 1. Export Anonymized Dataset from OGameX
```bash
d-artisan bot:export-ai-dataset
```
Generates `storage/app/bot_ai/dataset.jsonl.gz` (~20 KB, 100% anonymized).

## 2. Automated Google Colab API Execution (`colaboratory.googleapis.com/v1beta`, `< 0.5 CU/run`)
[`ml/colab_api_runner.py`](file:///home/toor/ogamex_preprod/ml/colab_api_runner.py) (invoked via `php artisan bot:train-colab`) uses the official Google Colab REST API + Jupyter proxy (`X-Colab-Runtime-Proxy-Token`):
- **Free quota check (`0.00 CU`)**:
  ```bash
  export COLAB_OAUTH_TOKEN="ya29...."
  python3 ml/colab_api_runner.py --check
  ```
- **Full API training run** (provisions **T4 STANDARD** only — blocks A100/H100/V100/L4 — uploads `dataset.jsonl.gz`, runs `train_bot_ai.py` max `8 min`, downloads `Modules/Bots/resources/models/bot_brain.onnx`, then calls `DELETE /v1beta/{runtime}` in `finally:` even on error):
  ```bash
  python3 ml/colab_api_runner.py
  # or via Artisan / container (with COLAB_OAUTH_TOKEN):
  d-artisan bot:train-colab --run
  ```
- **Emergency cleanup** (immediately deletes any active Colab runtime):
  ```bash
  python3 ml/colab_api_runner.py --cleanup
  ```
- **Official `google-colab-cli` alternative** (`uv tool install google-colab-cli && colab auth`):
  ```bash
  d-artisan bot:train-colab --cli
  ```

## 3. Manual Notebook Alternative
Open [`ml/colab/OGameX_Phase19_BotAI_v3_Colab.ipynb`](file:///home/toor/ogamex_preprod/ml/colab/OGameX_Phase19_BotAI_v3_Colab.ipynb) on Colab in **T4** (blocks A100/V100/L4 and calls `runtime.unassign()` automatically).

## 4. Enable the ONNX Model in OGameX
1. Verify in `shadow` mode (`BOT_AI_MODE=shadow`, default):
   ```bash
   d-artisan bot:run --bot=30 --test
   ```
   Inspect `BOT_AI_SHADOW` and `BOT_AI_RAID_SHADOW` in `storage/logs/bots.log`.
2. Switch `BOT_AI_MODE=active` (or `autonomous`) in `.env` once shadow metrics are validated.
