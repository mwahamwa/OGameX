"""Shared Bot AI feature/action schema manifest loader and lossless cross-version projection helpers."""

from __future__ import annotations

import json
import os
from dataclasses import dataclass
from typing import Any

_SCHEMA_PATH = os.path.join(os.path.dirname(os.path.abspath(__file__)), "bot_ai_schema.json")


@dataclass(frozen=True)
class SchemaLayout:
    name: str
    feature_dim: int
    base_feature_dim: int
    macro_action_dim: int
    has_action_signals: bool


def load_schema(path: str = _SCHEMA_PATH) -> dict[str, Any]:
    with open(path, "r", encoding="utf-8") as fh:
        return json.load(fh)


SCHEMA: dict[str, Any] = load_schema()
SCHEMA_VERSION: int = int(SCHEMA["schema_version"])
SCHEMA_MODEL_VERSION: str = str(SCHEMA["model_version"])
SCHEMA_BASE_FEATURE_DIM: int = int(SCHEMA["base_feature_dim"])
SCHEMA_MACRO_ACTION_DIM: int = int(SCHEMA["macro_action_dim"])
SCHEMA_FEATURE_DIM: int = int(SCHEMA["feature_dim"])
SCHEMA_STRATEGY_DIM: int = int(SCHEMA["strategy_dim"])
SCHEMA_TACTICAL_INDICES: tuple[int, ...] = tuple(int(i) for i in SCHEMA["tactical_indices"])
SCHEMA_MACRO_ACTIONS: list[str] = list(SCHEMA["macro_actions"])

LAYOUTS_BY_FEATURE_DIM: dict[int, SchemaLayout] = {
    int(row["feature_dim"]): SchemaLayout(
        name=str(row["name"]),
        feature_dim=int(row["feature_dim"]),
        base_feature_dim=int(row["base_feature_dim"]),
        macro_action_dim=int(row["macro_action_dim"]),
        has_action_signals=bool(row["has_action_signals"]),
    )
    for row in SCHEMA["layouts"]
}
SUPPORTED_FEATURE_DIMS: tuple[int, ...] = tuple(sorted(LAYOUTS_BY_FEATURE_DIM.keys()))


def resolve_layout(feature_dim: int, action_dim: int | None = None) -> SchemaLayout:
    """Resolve the (base_dim, action_dim, has_action_signals) layout for any supported ONNX/dataset feature vector."""
    if feature_dim in LAYOUTS_BY_FEATURE_DIM:
        layout = LAYOUTS_BY_FEATURE_DIM[feature_dim]
        if action_dim is None or layout.macro_action_dim == action_dim:
            return layout
    if action_dim is not None and feature_dim > 2 * action_dim:
        base_dim = feature_dim - 2 * action_dim
        return SchemaLayout(
            name=f"dynamic_{feature_dim}d_{action_dim}a",
            feature_dim=feature_dim,
            base_feature_dim=base_dim,
            macro_action_dim=action_dim,
            has_action_signals=True,
        )
    if feature_dim == 64:
        return SchemaLayout("v3_v5_legacy_64", 64, 64, 48, False)
    raise ValueError(f"Unsupported Bot AI feature_dim={feature_dim} (action_dim={action_dim})")


def project_features(
    feats: list[float],
    target_feature_dim: int,
    target_action_dim: int | None = None,
    source_action_dim: int | None = None,
) -> list[float]:
    """Losslessly project a feature vector across schema versions (64/72/168/184/194D) without shifting slices.

    Slices base features [0..base), legal_mask [base..base+A), and action_readiness [base+A..base+2A)
    independently, copying min(src, dst) elements and zero-padding any new slots.
    """
    src_dim = len(feats)
    if src_dim == target_feature_dim and (target_action_dim is None or source_action_dim is None or target_action_dim == source_action_dim):
        return list(feats)

    src = resolve_layout(src_dim, action_dim=source_action_dim)
    dst = resolve_layout(target_feature_dim, action_dim=target_action_dim)

    out = [0.0] * dst.feature_dim
    copy_base = min(src.base_feature_dim, dst.base_feature_dim)
    out[:copy_base] = feats[:copy_base]
    # Legacy 64D -> >=72D default for index 64 (planet_vs_empire_econ neutral 0.5)
    if src.base_feature_dim == 64 and dst.base_feature_dim > 64:
        out[64] = 0.5

    if src.has_action_signals and dst.has_action_signals:
        copy_act = min(src.macro_action_dim, dst.macro_action_dim)
        src_leg_off = src.base_feature_dim
        src_rdy_off = src.base_feature_dim + src.macro_action_dim
        dst_leg_off = dst.base_feature_dim
        dst_rdy_off = dst.base_feature_dim + dst.macro_action_dim
        out[dst_leg_off : dst_leg_off + copy_act] = feats[src_leg_off : src_leg_off + copy_act]
        out[dst_rdy_off : dst_rdy_off + copy_act] = feats[src_rdy_off : src_rdy_off + copy_act]

    return out
