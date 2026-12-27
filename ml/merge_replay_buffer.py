"""Merge preprod, prod, and rolling replay JSONL.gz bot telemetry into a clean deduplicated dataset."""

from __future__ import annotations

import argparse
import gzip
import json
import os
import sys
import time
from collections import Counter, defaultdict

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from bot_ai_schema import (  # noqa: E402
    SCHEMA_FEATURE_DIM,
    SCHEMA_MACRO_ACTION_DIM,
    SCHEMA_VERSION,
    SUPPORTED_FEATURE_DIMS,
    project_features,
    resolve_layout,
)

ACTION_AWARE_DIMS: tuple[int, ...] = tuple(d for d in SUPPORTED_FEATURE_DIMS if d >= 168)
DIM_TO_SCHEMA_VERSION: dict[int, int] = {168: 9, 184: 10, 194: 11, 204: 12, 224: 14}


def merge_replay_sources(
    preprod_path: str | None,
    prod_path: str | None,
    replay_path: str,
    out_path: str,
    retention_days: int = 14,
) -> dict[str, int]:
    """Filter legacy action-blind rows, deduplicate across 168/184/194D schemas, and write rolling JSONL.gz."""
    now_ts = int(time.time())
    cutoff_ts = now_ts - max(1, retention_days) * 86400

    # Newest sources first so recency wins bucket caps while retaining historical diversity.
    sources: list[tuple[str, str, int | None]] = []
    if prod_path and os.path.isfile(prod_path):
        sources.append(("prod", prod_path, now_ts))
    if preprod_path and os.path.isfile(preprod_path):
        sources.append(("preprod", preprod_path, now_ts))
    if os.path.isfile(replay_path) and os.path.getsize(replay_path) > 0:
        sources.append(("replay", replay_path, None))

    macro_rows: list[dict] = []
    seen_macro: set[tuple] = set()
    trans_buckets: dict[int, list[dict]] = defaultdict(list)
    seen_trans: set[tuple] = set()
    raid_real_rows: list[dict] = []
    raid_fallback_rows: list[dict] = []
    seen_raid: set[tuple] = set()
    origin_counts: Counter[str] = Counter()
    dim_counts: Counter[int] = Counter()
    v11_buckets: Counter[int] = Counter()

    for origin, path, stamp_ts in sources:
        try:
            with gzip.open(path, "rt", encoding="utf-8") as fh:
                for raw in fh:
                    s = raw.strip()
                    if not s:
                        continue
                    row = json.loads(s)
                    seen_at = int(row.get("seen_at", stamp_ts or now_ts))
                    if seen_at < cutoff_ts:
                        continue
                    row["seen_at"] = seen_at
                    kind = row.get("kind")
                    feats = row.get("features", [])
                    valid_dims = (64, *SUPPORTED_FEATURE_DIMS)
                    if not isinstance(feats, list) or len(feats) not in valid_dims:
                        continue

                    if kind == "raid":
                        if len(feats) == 64:
                            feats = project_features([float(v) for v in feats], 72)
                        if len(feats) != SCHEMA_FEATURE_DIM:
                            feats = project_features([float(v) for v in feats], SCHEMA_FEATURE_DIM)
                        row["features"] = feats
                        row["schema_version"] = SCHEMA_VERSION
                        row["feature_dim"] = len(feats)
                        row["action_dim"] = SCHEMA_MACRO_ACTION_DIM
                    elif kind in ("macro", "macro_transition"):
                        # Drop action-blind 64D/72D rows (train_bot_ai.py skips them anyway; keeping them steals cap slots from 194D V11 rows).
                        if len(feats) not in ACTION_AWARE_DIMS:
                            continue
                        layout = resolve_layout(len(feats))
                        row["features"] = feats
                        row["schema_version"] = DIM_TO_SCHEMA_VERSION.get(len(feats), SCHEMA_VERSION)
                        row["feature_dim"] = len(feats)
                        row["action_dim"] = layout.macro_action_dim
                    else:
                        continue

                    if kind == "macro":
                        bucket = int(row.get("action_bucket", -1))
                        if bucket < 0 or bucket >= int(row["action_dim"]):
                            continue
                        if 5 <= bucket <= 7 and float(feats[bucket - 2]) < 0.72:
                            continue
                        lf_moon_sig = (
                            tuple(feats[72:104])
                            if len(feats) >= 224
                            else (tuple(feats[72:90]) if len(feats) >= 204 else (tuple(feats[72:84]) if len(feats) >= 184 else ()))
                        )
                        sig = (len(feats), bucket, tuple(feats[:24]), lf_moon_sig)
                        if sig in seen_macro or len(macro_rows) >= 12000:
                            continue
                        seen_macro.add(sig)
                        macro_rows.append(row)
                        origin_counts[f"{origin}:macro"] += 1
                        dim_counts[len(feats)] += 1
                        if bucket >= 48:
                            v11_buckets[bucket] += 1
                    elif kind == "macro_transition":
                        bucket = int(row.get("action_bucket", -1))
                        if bucket < 0 or bucket >= int(row["action_dim"]):
                            continue
                        next_feats = row.get("next_features")
                        if not isinstance(next_feats, list) or len(next_feats) != len(feats):
                            continue
                        if float(row.get("reward", 0.0)) < 0.05 or not bool(row.get("executed", True)):
                            continue
                        if 5 <= bucket <= 7 and float(feats[bucket - 2]) < 0.72:
                            continue
                        if bucket == 38 and float(feats[54]) > 0.45:
                            continue
                        if bucket == 37 and float(feats[53]) > 0.55:
                            continue
                        if bucket == 39 and float(feats[6]) >= 0.05:
                            continue
                        if 28 <= bucket <= 45:
                            if bucket != 39 and float(feats[6]) < 0.0:
                                continue
                            if bucket not in (28, 39) and float(feats[8]) < 0.14:
                                continue
                        lf_moon_sig = (
                            tuple(feats[72:104])
                            if len(feats) >= 224
                            else (tuple(feats[72:90]) if len(feats) >= 204 else (tuple(feats[72:84]) if len(feats) >= 184 else ()))
                        )
                        sig = (len(feats), bucket, tuple(feats[:20]), lf_moon_sig)
                        if sig in seen_trans:
                            continue
                        cap = 6000 if 13 <= bucket <= 27 else (4500 if (bucket <= 12 or bucket >= 46) else 300)
                        if len(trans_buckets[bucket]) >= cap:
                            continue
                        seen_trans.add(sig)
                        trans_buckets[bucket].append(row)
                        origin_counts[f"{origin}:trans"] += 1
                        dim_counts[len(feats)] += 1
                        if bucket >= 48:
                            v11_buckets[bucket] += 1
                    elif kind == "raid":
                        if not row.get("real_features"):
                            continue
                        if int(row.get("won", 1)) == 0 and float(feats[30]) <= 0.001:
                            continue
                        sig = (tuple(feats[:72]), row.get("raid_target"))
                        if sig in seen_raid:
                            continue
                        seen_raid.add(sig)
                        if len(raid_real_rows) < 100000:
                            raid_real_rows.append(row)
                            origin_counts[f"{origin}:raid_real"] += 1
                            dim_counts[len(feats)] += 1
        except Exception as exc:
            print(f"[ReplayBuffer] Warning reading {path}: {exc}")

    kept = list(macro_rows)
    for bucket in sorted(trans_buckets.keys()):
        kept.extend(trans_buckets[bucket])
    kept.extend(raid_real_rows)
    kept.extend(raid_fallback_rows)

    targets = [replay_path]
    if os.path.abspath(out_path) != os.path.abspath(replay_path):
        targets.append(out_path)
    for target in targets:
        os.makedirs(os.path.dirname(os.path.abspath(target)), exist_ok=True)
        tmp = f"{target}.{os.getpid()}.tmp"
        with gzip.open(tmp, "wt", encoding="utf-8", compresslevel=6) as out:
            for row in kept:
                out.write(json.dumps(row, separators=(",", ":")) + "\n")
        os.replace(tmp, target)

    trans_total = sum(len(v) for v in trans_buckets.values())
    print(
        f"[ReplayBuffer] macro={len(macro_rows)} trans={trans_total} "
        f"raid_real={len(raid_real_rows)} raid_fb={len(raid_fallback_rows)} "
        f"| dims={dict(sorted(dim_counts.items()))} | v11_lf_moon={dict(sorted(v11_buckets.items()))} "
        f"| sources={dict(origin_counts)}"
    )
    return {
        "macro": len(macro_rows),
        "trans": trans_total,
        "raid_real": len(raid_real_rows),
        "v11_194d": int(dim_counts.get(194, 0)),
        "v12_204d": int(dim_counts.get(204, 0)),
        "v14_224d": int(dim_counts.get(SCHEMA_FEATURE_DIM, 0)),
    }


def main() -> int:
    p = argparse.ArgumentParser(description="Merge anonymized OGameX replay buffer sources.")
    p.add_argument("--preprod", type=str, default=None)
    p.add_argument("--prod", type=str, default=None)
    p.add_argument("--replay", type=str, required=True)
    p.add_argument("--out", type=str, required=True)
    p.add_argument("--retention-days", type=int, default=14)
    args = p.parse_args()
    merge_replay_sources(args.preprod, args.prod, args.replay, args.out, retention_days=args.retention_days)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
