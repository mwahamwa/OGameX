# Phase 19 — OGameX Bot AI v3 (Colab API / T4 + Rust `tract-onnx` FFI)

## 1. Exporter le dataset anonymisé depuis OGameX
```bash
d-artisan bot:export-ai-dataset
```
Génère `storage/app/bot_ai/dataset.jsonl.gz` (~20 Ko, 100 % anonymisé).

## 2. Exécution automatisée par API Google Colab (`colaboratory.googleapis.com/v1beta`, `< 0.5 CU/run`)
[`ml/colab_api_runner.py`](file:///home/toor/ogamex_preprod/ml/colab_api_runner.py) (pilotable via `php artisan bot:train-colab`) utilise l'API REST officielle Google Colab + le proxy Jupyter (`X-Colab-Runtime-Proxy-Token`) :
- **Vérification gratuite (`0.00 CU`)** :
  ```bash
  export COLAB_OAUTH_TOKEN="ya29...."
  python3 ml/colab_api_runner.py --check
  ```
- **Entraînement complet par API** (provisionne **T4 STANDARD** uniquement — bloque A100/H100/V100/L4 — upload `dataset.jsonl.gz`, lance `train_bot_ai.py` max `8 min`, télécharge `Modules/Bots/resources/models/bot_brain.onnx`, puis appelle `DELETE /v1beta/{runtime}` dans un `finally:` même en cas d'erreur) :
  ```bash
  python3 ml/colab_api_runner.py
  # ou depuis Artisan / conteneur (avec COLAB_OAUTH_TOKEN) :
  d-artisan bot:train-colab --run
  ```
- **Nettoyage d'urgence** (supprime immédiatement tout runtime Colab actif) :
  ```bash
  python3 ml/colab_api_runner.py --cleanup
  ```
- **Alternative officielle `google-colab-cli`** (`uv tool install google-colab-cli && colab auth`) :
  ```bash
  d-artisan bot:train-colab --cli
  ```

## 3. Alternative Notebook manuel
Ouvrez [`ml/colab/OGameX_Phase19_BotAI_v3_Colab.ipynb`](file:///home/toor/ogamex_preprod/ml/colab/OGameX_Phase19_BotAI_v3_Colab.ipynb) sur Colab en **T4** (il bloque A100/V100/L4 et appelle `runtime.unassign()` automatiquement).

## 4. Activer le modèle ONNX dans OGameX
1. Vérifiez en mode `shadow` (`BOT_AI_MODE=shadow`, défaut) :
   ```bash
   d-artisan bot:run --bot=30 --test
   ```
   Consultez `BOT_AI_SHADOW` et `BOT_AI_RAID_SHADOW` dans `storage/logs/bots.log`.
2. Passez `BOT_AI_MODE=active` dans `.env` quand les métriques shadow sont validées.
