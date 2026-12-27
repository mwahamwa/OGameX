"""OGameX Bot AI v11 — Action-Aware 194D/55 ResNet + In-Graph Legal Masking + Physics v2 Outcome PPO Trainer.

Architecture (`BotBrainNetV5`, backward-aliased as `BotBrainNetV4`):
- Input: 194-float vector = [0..83] Empire/Planet/Lifeforms/Moons/Tactical + [84..138] live legal_mask + [139..193] action_readiness
- Shared Action-Aware Macro Residual Backbone (`ResBlock` x 5, `hidden_dim=384`) + Bilinear Readiness/Legal Gates ->
    1) `macro_logits[55]`: in-graph legally masked logits over all 55 OGame actions (48 base + 4 Lifeforms + 3 Moons)
    2) `batch_scale[1]` in [0, 1]: dynamic fleet/defense batch sizing coupled to Physics v2 unit batches
    3) `strategy[4]` in [0, 1]: [expedition_appetite, merchant_urgency, colonize_priority, fleet_aggression] (clean detached supervision)
- Decoupled Action-Aware Value Critic (`194 -> critic_dim -> 2x ResBlock -> 1`, training-only, never exported to ONNX)
- Dedicated Tactical Raid Residual Tower (`18 -> raid_hid -> 2x ResBlock -> 64 -> 1 + Tanh`) -> `raid_score` in [-1, 1]
"""

from __future__ import annotations

import argparse
import gzip
import json
import math
import os
import random
import re
import time
from typing import Any

import torch
import torch.nn as nn
import torch.nn.functional as F

from battle_ffi import BattleEngineFfi
from bot_ai_schema import (
    SCHEMA_TACTICAL_INDICES,
    SUPPORTED_FEATURE_DIMS,
    project_features,
    resolve_layout,
)
from ogame_sim import (
    BASE_FEATURE_DIM,
    FEATURE_DIM,
    MACRO_ACTION_DIM,
    STRATEGY_DIM,
    SimPlanetState,
    generate_combat_rollouts,
    generate_synthetic_macro_dataset,
    heuristic_teacher_v4,
    valid_action_mask,
)
from ogame_vec_env import TorchOGameVecEnv

# Disjoint internal validation seeds (NEVER reuse benchmark_ai.py GATE_SEED=99901)
VAL_SEED = 20261
VAL_SLICE_SEED = 20269


class ResBlock(nn.Module):
    """Pre-export-safe residual MLP block (no LayerNorm dependency issues in ONNX/tract)."""

    def __init__(self, dim: int) -> None:
        super().__init__()
        self.fc1 = nn.Linear(dim, dim)
        self.fc2 = nn.Linear(dim, dim)

    def forward(self, x: torch.Tensor) -> torch.Tensor:
        h = F.silu(self.fc1(x))
        h = self.fc2(h)
        return F.silu(x + 0.5 * h)


class ZeroInitResBlock(nn.Module):
    """Identity-preserving residual block (alpha=0 at init) for seamless warm-start capacity expansion."""

    def __init__(self, dim: int) -> None:
        super().__init__()
        self.fc1 = nn.Linear(dim, dim)
        self.fc2 = nn.Linear(dim, dim)
        self.alpha = nn.Parameter(torch.zeros(1))

    def forward(self, x: torch.Tensor) -> torch.Tensor:
        h = self.fc2(F.silu(self.fc1(x)))
        return x + self.alpha * h


class BotBrainNetV5(nn.Module):
    """Action-Aware 168D Multi-Head Empire Brain (v9) exporting 4 pure tract-onnx-safe ONNX outputs."""

    def __init__(
        self,
        hidden_dim: int = 256,
        num_blocks: int = 3,
        base_feature_dim: int = BASE_FEATURE_DIM,
        macro_action_dim: int = MACRO_ACTION_DIM,
        strategy_dim: int | None = None,
    ) -> None:
        super().__init__()
        self.base_feature_dim = int(base_feature_dim)
        self.macro_action_dim = int(macro_action_dim)
        self.strategy_dim = int(strategy_dim) if strategy_dim is not None else (4 if self.macro_action_dim <= 57 else STRATEGY_DIM)
        self.feature_dim = self.base_feature_dim + 2 * self.macro_action_dim
        self.macro_stem = nn.Sequential(
            nn.Linear(self.feature_dim, hidden_dim),
            nn.SiLU(),
        )
        self.macro_blocks = nn.Sequential(*[ResBlock(hidden_dim) for _ in range(num_blocks)])

        head_hid = max(64, hidden_dim * 3 // 4)
        self.macro_head = nn.Sequential(
            nn.Linear(hidden_dim, head_hid),
            nn.SiLU(),
            nn.Linear(head_hid, self.macro_action_dim),
        )
        # Bilinear per-action gates: state-conditioned valuation of each action's readiness & legality
        self.readiness_gate_head = nn.Sequential(
            nn.Linear(hidden_dim, head_hid),
            nn.SiLU(),
            nn.Linear(head_hid, self.macro_action_dim),
        )
        self.legal_gate_head = nn.Sequential(
            nn.Linear(hidden_dim, head_hid),
            nn.SiLU(),
            nn.Linear(head_hid, self.macro_action_dim),
        )
        # V14 Zero-Init Context Residual Adapter: direct 2-layer path from V14 war/ACS/empire/events
        # features x[:, 88:base_feature_dim] to action logits. Zero-initialized at output so schema
        # expansion from V11/V12 is 100% lossless at step 0, while PPO gets undiluted wartime gradients.
        self.v14_ctx_start = min(88, self.base_feature_dim)
        self.v14_ctx_dim = max(0, self.base_feature_dim - self.v14_ctx_start)
        if self.v14_ctx_dim > 0:
            ctx_out = nn.Linear(64, self.macro_action_dim)
            nn.init.zeros_(ctx_out.weight)
            nn.init.zeros_(ctx_out.bias)
            self.v14_context_head: nn.Module | None = nn.Sequential(
                nn.Linear(self.v14_ctx_dim, 64),
                nn.SiLU(),
                ctx_out,
            )
        else:
            self.v14_context_head = None
        self.batch_scale_head = nn.Sequential(
            nn.Linear(hidden_dim, 64),
            nn.SiLU(),
            nn.Linear(64, 1),
            nn.Sigmoid(),
        )
        self.strategy_head = nn.Sequential(
            nn.Linear(hidden_dim + self.base_feature_dim, 64),
            nn.SiLU(),
            nn.Linear(64, self.strategy_dim),
            nn.Sigmoid(),
        )
        # Decoupled Action-Aware Value Critic used only during PPO training (never exported to ONNX)
        critic_dim = min(256, max(64, hidden_dim))
        self.value_head = nn.Sequential(
            nn.Linear(self.feature_dim, critic_dim),
            nn.SiLU(),
            ResBlock(critic_dim),
            ResBlock(critic_dim),
            nn.Linear(critic_dim, 1),
        )

        # Tactical raid/war tower reads SCHEMA_TACTICAL_INDICES (24D in v14: 18D classic + 6D war/ACS)
        self.tactical_indices = tuple(i for i in SCHEMA_TACTICAL_INDICES if i < self.base_feature_dim)
        raid_in_dim = len(self.tactical_indices)
        raid_hid = max(64, hidden_dim // 2)
        self.raid_stem = nn.Sequential(
            nn.Linear(raid_in_dim, raid_hid),
            nn.SiLU(),
        )
        self.raid_block = ResBlock(raid_hid)
        self.raid_block2 = ZeroInitResBlock(raid_hid)
        self.raid_out = nn.Sequential(
            nn.Linear(raid_hid, 64),
            nn.SiLU(),
            nn.Linear(64, 1),
            nn.Tanh(),
        )

    def _slice_tactical(self, x: torch.Tensor) -> torch.Tensor:
        return torch.stack([x[:, i] for i in self.tactical_indices], dim=1)

    def _score_actions(self, x: torch.Tensor, h: torch.Tensor) -> torch.Tensor:
        legal = x[:, self.base_feature_dim : self.base_feature_dim + self.macro_action_dim]
        readiness = x[:, self.base_feature_dim + self.macro_action_dim : self.feature_dim]
        ctx_delta = (
            self.v14_context_head(x[:, self.v14_ctx_start : self.base_feature_dim])
            if self.v14_context_head is not None
            else 0.0
        )
        raw_logits = torch.clamp(
            self.macro_head(h)
            + self.readiness_gate_head(h) * readiness
            + self.legal_gate_head(h) * legal
            + ctx_delta,
            -40.0,
            40.0,
        )
        # In-graph pure tract-onnx-safe legal masking (no Where/If/LayerNorm):
        # Clamping raw_logits to [-40, 40] guarantees illegal/unaffordable actions (-1000.0) can NEVER leak past the mask.
        # When legal_mask is all zeros (e.g. raid-only queries), leaves raw_logits untouched.
        has_mask = torch.clamp(legal.sum(dim=1, keepdim=True), 0.0, 1.0)
        return raw_logits - (1.0 - legal) * has_mask * 1000.0

    def _strategy_input(self, x: torch.Tensor, h: torch.Tensor) -> torch.Tensor:
        return torch.cat([h.detach(), x[:, : self.base_feature_dim]], dim=1)

    def forward_with_value(
        self, x: torch.Tensor
    ) -> tuple[torch.Tensor, torch.Tensor, torch.Tensor, torch.Tensor, torch.Tensor]:
        h = self.macro_blocks(self.macro_stem(x))
        tac = self.raid_block2(self.raid_block(self.raid_stem(self._slice_tactical(x))))
        return (
            self._score_actions(x, h),
            self.raid_out(tac),
            self.batch_scale_head(h),
            self.strategy_head(self._strategy_input(x, h)),
            self.value_head(x).squeeze(-1),
        )

    def forward(
        self, x: torch.Tensor
    ) -> tuple[torch.Tensor, torch.Tensor, torch.Tensor, torch.Tensor]:
        h = self.macro_blocks(self.macro_stem(x))
        tac = self.raid_block2(self.raid_block(self.raid_stem(self._slice_tactical(x))))
        return (
            self._score_actions(x, h),
            self.raid_out(tac),
            self.batch_scale_head(h),
            self.strategy_head(self._strategy_input(x, h)),
        )


BotBrainNetV4 = BotBrainNetV5
BotBrainNet = BotBrainNetV5


def _resolve_bot_ai_version() -> str:
    env_ver = os.environ.get("BOT_AI_VERSION", "").strip()
    if env_ver:
        return env_ver
    svc_path = os.path.join(
        os.path.dirname(os.path.dirname(os.path.abspath(__file__))),
        "Modules",
        "Bots",
        "app",
        "Services",
        "BotAiFfiService.php",
    )
    if os.path.isfile(svc_path):
        try:
            with open(svc_path, "r", encoding="utf-8") as fh:
                match = re.search(r"MODEL_VERSION\s*=\s*'([^']+)'", fh.read())
                if match:
                    return match.group(1)
        except OSError:
            pass
    return "v9"


BOT_AI_VERSION = _resolve_bot_ai_version()


def load_exported_dataset(
    path: str | None,
) -> tuple[list[tuple[list[float], int, float, list[float], float, float]], list[tuple[list[float], float]]]:
    macro_by_bucket: dict[int, list[tuple[list[float], int, float, list[float], float, float]]] = {}
    transition_by_bucket: dict[int, list[tuple[list[float], int, float, list[float], float, float]]] = {}
    real_raid_rows: list[tuple[list[float], float]] = []
    fallback_raid_rows: list[tuple[list[float], float]] = []
    if not path or not os.path.isfile(path):
        return [], real_raid_rows

    default_batch = 0.45
    default_strat = [0.45, 0.35, 0.45, 0.50, 0.35, 0.35][:STRATEGY_DIM]

    opener = gzip.open if path.endswith(".gz") else open
    with opener(path, "rt", encoding="utf-8") as fh:
        for line in fh:
            line = line.strip()
            if not line:
                continue
            row: dict[str, Any] = json.loads(line)
            feats = [float(v) for v in row.get("features", [])]
            kind = row.get("kind")
            if len(feats) == 64:
                feats = project_features(feats, 72)
            if kind == "raid":
                if len(feats) in SUPPORTED_FEATURE_DIMS:
                    feats = project_features(feats, FEATURE_DIM)
            elif len(feats) in (64, 72, BASE_FEATURE_DIM):
                # Skip legacy action-blind rows that lack live legal_mask & action_readiness
                continue
            elif len(feats) in SUPPORTED_FEATURE_DIMS and len(feats) != FEATURE_DIM:
                # Losslessly project older action-aware vectors (e.g., 168D -> 194D) across schema upgrades
                feats = project_features(feats, FEATURE_DIM, target_action_dim=MACRO_ACTION_DIM)
            if len(feats) != FEATURE_DIM:
                continue
            if kind == "macro":
                bucket = int(row["action_bucket"])
                if 0 <= bucket < MACRO_ACTION_DIM:
                    if 5 <= bucket <= 7 and feats[bucket - 2] < 0.72:
                        continue
                    has_aux = 1.0 if ("batch_scale" in row and "strategy" in row) else 0.0
                    bs = float(row.get("batch_scale", default_batch))
                    st = [float(v) for v in row.get("strategy", default_strat)]
                    if len(st) != STRATEGY_DIM:
                        st = list(default_strat)
                        has_aux = 0.0
                    macro_by_bucket.setdefault(bucket, []).append((feats, bucket, bs, st, has_aux, 1.0))
            elif kind == "macro_transition":
                if bool(row.get("executed", True)) and float(row.get("reward", 0.0)) >= 0.05:
                    bucket = int(row["action_bucket"])
                    if 0 <= bucket < MACRO_ACTION_DIM:
                        if 5 <= bucket <= 7 and feats[bucket - 2] < 0.72:
                            continue
                        if bucket == 38 and feats[54] > 0.45:
                            continue
                        if bucket == 37 and feats[53] > 0.55:
                            continue
                        if bucket == 39 and feats[6] >= 0.05:
                            continue
                        if 28 <= bucket <= 45:
                            if bucket != 39 and feats[6] < 0.0:
                                continue
                            if bucket not in (28, 39) and feats[8] < 0.14:
                                continue
                        # Prevent batch_scale / strategy self-echo loop on ONNX-generated live transitions
                        is_onnx_self = str(row.get("decision_source", "")) == "onnx"
                        has_aux = 1.0 if ((not is_onnx_self) and "batch_scale" in row and "strategy" in row) else 0.0
                        bs = float(row.get("batch_scale", default_batch))
                        st = [float(v) for v in row.get("strategy", default_strat)]
                        if len(st) != STRATEGY_DIM:
                            st = list(default_strat)
                            has_aux = 0.0
                        g5 = float(row.get("return_5step", row.get("reward", 0.0)))
                        transition_by_bucket.setdefault(bucket, []).append((feats, bucket, bs, st, has_aux, g5))
            elif kind == "raid":
                won_flag = int(row.get("won", 1))
                is_real_feat = bool(row.get("real_features", False))
                # Only train tactical head on verified pre-battle 64-float states;
                # fallback BattleReport reconstructions only see post-battle loot=0 on losses.
                if not is_real_feat:
                    continue
                # Drop legacy poisoned DB rows caused by pre-fix blind defense=null raids
                if won_flag == 0 and feats[30] <= 0.001:
                    continue
                real_raid_rows.append((feats, float(row["raid_target"])))

    balanced_snapshots: list[tuple[list[float], int, float, list[float], float, float]] = []
    balance_rng = random.Random(42)
    for bucket in sorted(macro_by_bucket.keys()):
        b_rows = macro_by_bucket[bucket]
        snap_cap = 80 if ((5 <= bucket <= 7) or (28 <= bucket <= 45)) else 350
        if len(b_rows) > snap_cap:
            b_rows = balance_rng.sample(b_rows, snap_cap)
        balanced_snapshots.extend(b_rows)

    sampled_transitions: list[tuple[list[float], int, float, list[float], float, float]] = []
    for bucket in sorted(transition_by_bucket.keys()):
        bucket_rows = transition_by_bucket[bucket]
        if 13 <= bucket <= 27:
            cap = 4500
        elif bucket <= 12 or bucket >= 48:
            cap = 3000
        elif bucket in (46, 47):
            cap = 1500
        else:
            cap = 80
        if len(bucket_rows) > cap:
            bucket_rows = balance_rng.sample(bucket_rows, cap)
        sampled_transitions.extend(bucket_rows)

    balanced_transitions: list[tuple[list[float], int, float, list[float], float, float]] = []
    if sampled_transitions:
        mean_g = sum(r[5] for r in sampled_transitions) / len(sampled_transitions)
        for feats, bucket, bs, st, has_aux, g5 in sampled_transitions:
            awr_w = min(3.5, max(0.25, math.exp(max(-10.0, min(10.0, 2.0 * (g5 - mean_g))))))
            balanced_transitions.append((feats, bucket, bs, st, has_aux, awr_w))

    ver = _resolve_bot_ai_version()
    print(
        f"[Dataset {ver}] snapshots={len(balanced_snapshots)} | balanced_rl_transitions={len(balanced_transitions)} "
        f"| real_state_raids={len(real_raid_rows)} | fallback_raids={len(fallback_raid_rows)}"
    )
    return (balanced_snapshots + balanced_transitions), (real_raid_rows + fallback_raid_rows)


def export_onnx(model: BotBrainNetV4, output_path: str) -> None:
    os.makedirs(os.path.dirname(os.path.abspath(output_path)), exist_ok=True)
    model_cpu = model.to("cpu").eval()
    dummy = torch.zeros(1, FEATURE_DIM, dtype=torch.float32)
    export_kwargs: dict[str, Any] = {
        "input_names": ["features"],
        "output_names": ["macro_logits", "raid_score", "batch_scale", "strategy"],
        "opset_version": 14,
        "do_constant_folding": True,
    }
    try:
        torch.onnx.export(model_cpu, (dummy,), output_path, dynamo=False, **export_kwargs)
    except TypeError:
        torch.onnx.export(model_cpu, (dummy,), output_path, **export_kwargs)


def infer_bc_legal_mask(feats: torch.Tensor, targets: torch.Tensor) -> torch.Tensor:
    """Use exact embedded legal_mask when present (168/184/194D), falling back to base-feature mask without CPU sync."""
    legal_in = feats[:, BASE_FEATURE_DIM : BASE_FEATURE_DIM + MACRO_ACTION_DIM]
    has_embedded = legal_in.sum(dim=1) > 0.5
    if feats.device.type == "cpu" and bool(has_embedded.all().item()):
        mask = legal_in > 0.5
        mask.scatter_(1, targets.unsqueeze(1), True)
        return mask

    b = feats.shape[0]
    mask = torch.zeros((b, MACRO_ACTION_DIM), dtype=torch.bool, device=feats.device)

    non_moon = feats[:, 57] < 0.5
    bqueue_ok = feats[:, 55] < 0.99
    uqueue_ok = feats[:, 56] < 0.99
    fields_ok = feats[:, 7] < 0.99
    res_idle = feats[:, 20] < 0.5
    eb_pos = feats[:, 6] > 0.0
    eb_nonneg = feats[:, 6] >= 0.0
    has_power = (feats[:, 11] > 0.0) | (feats[:, 32] > 0.0)

    d_mine = feats[:, 10] * 50.0
    rob = feats[:, 12] * 20.0
    sy = feats[:, 13] * 20.0
    lab = feats[:, 14] * 20.0
    nan = feats[:, 15] * 15.0
    e_tech = feats[:, 41] * 25.0
    comp = feats[:, 42] * 25.0

    # Buildings 0..12
    mine_ok = non_moon & fields_ok & bqueue_ok & eb_pos & has_power
    for mi in (0, 1, 2):
        mask[:, mi] = mine_ok
    bld_ok = non_moon & fields_ok & bqueue_ok
    for bi in (3, 5, 6, 7, 10):
        mask[:, bi] = bld_ok
    mask[:, 4] = bld_ok & (d_mine >= 4.9) & (e_tech >= 2.9)
    mask[:, 8] = fields_ok & bqueue_ok
    mask[:, 9] = fields_ok & bqueue_ok
    mask[:, 11] = bld_ok & (rob >= 9.9) & (comp >= 9.9)
    mask[:, 12] = bld_ok & (nan >= 0.9) & (e_tech >= 11.9) & eb_nonneg

    # Researches 13..27
    res_ok = non_moon & res_idle & (lab >= 0.9)
    mask[:, 13] = res_ok & (lab >= 2.9)
    mask[:, 14] = res_ok
    mask[:, 15] = res_ok & (lab >= 3.9) & (e_tech >= 7.9)
    mask[:, 16] = res_ok
    mask[:, 17] = res_ok & (lab >= 2.9)
    mask[:, 18] = res_ok & (lab >= 3.9)
    mask[:, 19] = res_ok & (lab >= 5.9) & (e_tech >= 2.9)
    mask[:, 20] = res_ok & (lab >= 1.9)
    mask[:, 21] = res_ok & (e_tech >= 0.9)
    mask[:, 22] = res_ok & (lab >= 1.9) & (e_tech >= 0.9)
    mask[:, 23] = res_ok & (lab >= 6.9)
    mask[:, 24] = res_ok & (e_tech >= 1.9)
    mask[:, 25] = res_ok & (lab >= 3.9) & (e_tech >= 3.9)
    mask[:, 26] = res_ok & (lab >= 6.9) & (e_tech >= 4.9)
    mask[:, 27] = res_ok & (lab >= 9.9) & (comp >= 7.9)

    # Units & Defenses 28..46
    u_ok = (sy >= 0.9) & uqueue_ok
    mask[:, 28] = u_ok & (sy >= 1.9)
    mask[:, 29] = u_ok & (sy >= 3.9)
    mask[:, 30] = u_ok
    mask[:, 31] = u_ok & (sy >= 2.9)
    mask[:, 32] = u_ok & (sy >= 4.9)
    mask[:, 33] = u_ok & (sy >= 6.9)
    mask[:, 34] = u_ok & (sy >= 7.9)
    mask[:, 35] = u_ok & (sy >= 8.9)
    mask[:, 36] = u_ok & (sy >= 7.9)
    mask[:, 37] = u_ok & (sy >= 3.9)
    mask[:, 38] = u_ok & (sy >= 2.9)
    mask[:, 39] = u_ok & non_moon
    mask[:, 40] = u_ok & (sy >= 4.9) & (feats[:, 60] > 0.5)
    mask[:, 41] = u_ok
    mask[:, 42] = u_ok & (sy >= 1.9) & (e_tech >= 0.9)
    mask[:, 43] = u_ok & (sy >= 3.9) & (e_tech >= 2.9)
    mask[:, 44] = u_ok & (sy >= 5.9) & (e_tech >= 5.9)
    mask[:, 45] = u_ok & (sy >= 7.9)
    mask[:, 46] = u_ok & (sy >= 3.9) & (feats[:, 38] > 0.0)

    # 47: save_resources (align with PHP save_overflow_guard: block when metal+crystal >= 95%)
    max_sr = feats[:, 3:6].max(dim=1).values
    mc_full = (feats[:, 3] >= 0.95) & (feats[:, 4] >= 0.95)
    mask[:, 47] = (~non_moon) | (eb_nonneg & (max_sr < 0.88) & (~mc_full))

    # 48..51: Lifeforms & 52..54: Moons (fallback when embedded legal_mask is absent)
    if MACRO_ACTION_DIM >= 52 and feats.shape[1] >= 80:
        has_lf = non_moon & (feats[:, 72] > 0.5) & eb_nonneg
        mask[:, 48] = has_lf & (feats[:, 73] < 0.999)
        mask[:, 49] = has_lf
        mask[:, 50] = has_lf & (feats[:, 73] >= (1.9 / 18.0))
        mask[:, 51] = has_lf & (feats[:, 73] >= (3.9 / 18.0))
    if MACRO_ACTION_DIM >= 55 and feats.shape[1] >= 84:
        is_moon = ~non_moon
        mask[:, 52] = is_moon & fields_ok & bqueue_ok
        mask[:, 53] = is_moon & fields_ok & bqueue_ok & (feats[:, 80] > 0.0)
        mask[:, 54] = is_moon & fields_ok & bqueue_ok & (feats[:, 80] > 0.0) & (feats[:, 83] >= 0.19) & (feats[:, 82] < 0.01)

    # Ground truth target is unconditionally legal; prefer embedded legal_mask where present
    mask = torch.where(has_embedded.unsqueeze(1), legal_in > 0.5, mask)
    mask.scatter_(1, targets.unsqueeze(1), True)
    return mask


def compute_masked_bc_loss(
    model: BotBrainNetV4,
    bx: torch.Tensor,
    by: torch.Tensor,
    b_bs: torch.Tensor,
    b_st: torch.Tensor,
    b_aux: torch.Tensor,
    b_w: torch.Tensor,
    use_bf16: bool = False,
    precomputed_mask: torch.Tensor | None = None,
    forward_fn: Any = None,
) -> torch.Tensor:
    """Compute Action-Aware Masked-Logit Cross-Entropy + AWR weighting (regularizing legal logits only)."""
    fwd = forward_fn if forward_fn is not None else model
    with torch.amp.autocast("cuda", dtype=torch.bfloat16, enabled=use_bf16):
        logits_raw, _, pred_bs_raw, pred_st_raw = fwd(bx)
    logits = logits_raw.float()
    pred_bs = pred_bs_raw.float()
    pred_st = pred_st_raw.float()
    bc_mask = precomputed_mask if precomputed_mask is not None else infer_bc_legal_mask(bx, by)
    masked_logits = logits.masked_fill(~bc_mask, -1e9)
    ce_per = F.cross_entropy(masked_logits, by, reduction="none")
    ce_loss = (ce_per * b_w).sum() / b_w.sum().clamp(min=1.0)
    aux_denom = b_aux.sum().clamp(min=1.0)
    bs_loss = (((pred_bs - b_bs) ** 2) * b_aux).sum() / aux_denom
    st_loss = (((pred_st - b_st) ** 2) * b_aux).sum() / (aux_denom * STRATEGY_DIM)
    legal_f = bc_mask.float()
    legal_cnt = legal_f.sum().clamp(min=1.0)
    logit_reg = 4e-4 * ((F.relu(logits - 7.5).pow(2) + F.relu(-7.5 - logits).pow(2)) * legal_f).sum() / legal_cnt
    return ce_loss + 0.65 * bs_loss + 0.65 * st_loss + logit_reg


def _pack_macro_tensors(
    rows: list[tuple[Any, ...]],
    device: torch.device,
) -> tuple[torch.Tensor, torch.Tensor, torch.Tensor, torch.Tensor, torch.Tensor, torch.Tensor]:
    if not rows:
        return (
            torch.empty((0, FEATURE_DIM), dtype=torch.float32, device=device),
            torch.empty((0,), dtype=torch.long, device=device),
            torch.empty((0, 1), dtype=torch.float32, device=device),
            torch.empty((0, STRATEGY_DIM), dtype=torch.float32, device=device),
            torch.empty((0, 1), dtype=torch.float32, device=device),
            torch.empty((0,), dtype=torch.float32, device=device),
        )
    mx = torch.tensor([r[0] for r in rows], dtype=torch.float32, device=device)
    my = torch.tensor([r[1] for r in rows], dtype=torch.long, device=device)
    m_bs = torch.tensor([r[2] for r in rows], dtype=torch.float32, device=device).unsqueeze(-1)
    m_st = torch.tensor([r[3] for r in rows], dtype=torch.float32, device=device)
    m_aux = torch.tensor([r[4] for r in rows], dtype=torch.float32, device=device).unsqueeze(-1)
    m_w = torch.tensor([r[5] if len(r) > 5 else 1.0 for r in rows], dtype=torch.float32, device=device)
    return mx, my, m_bs, m_st, m_aux, m_w


def _concat_macro_tensors(
    groups: list[tuple[torch.Tensor, torch.Tensor, torch.Tensor, torch.Tensor, torch.Tensor, torch.Tensor]],
) -> tuple[torch.Tensor, torch.Tensor, torch.Tensor, torch.Tensor, torch.Tensor, torch.Tensor]:
    non_empty = [g for g in groups if g[0].shape[0] > 0]
    if not non_empty:
        return groups[0]
    if len(non_empty) == 1:
        return non_empty[0]
    return tuple(torch.cat([g[i] for g in non_empty], dim=0) for i in range(6))  # type: ignore[return-value]


def _snapshot_macro_state(
    model: BotBrainNetV4,
    raid_prefixes: tuple[str, ...],
    to_cpu: bool = True,
) -> dict[str, torch.Tensor]:
    return {
        k: (v.detach().cpu().clone() if to_cpu else v.detach().clone())
        for k, v in model.state_dict().items()
        if not k.startswith(raid_prefixes)
    }


@torch.no_grad()
def _update_ema_state(
    ema_state: dict[str, torch.Tensor],
    model: BotBrainNetV4,
    decay: float = 0.995,
) -> None:
    for k, v in model.state_dict().items():
        if k in ema_state:
            src = v.detach().to(ema_state[k].device)
            if ema_state[k].is_floating_point():
                ema_state[k].mul_(decay).add_(src, alpha=1.0 - decay)
            else:
                ema_state[k].copy_(src)


def _supports_bf16_autocast(device: torch.device) -> bool:
    """Enable bfloat16 Tensor Core autocast on Ampere/Ada/Hopper+ GPUs (CC >= 8.0; off on T4/CPU)."""
    if device.type != "cuda":
        return False
    try:
        major, _ = torch.cuda.get_device_capability(device)
        return major >= 8 and bool(torch.cuda.is_bf16_supported())
    except Exception:
        return False


def _configure_cuda_perf(device: torch.device) -> None:
    """Enable TensorFloat-32 matmuls and skip redundant Distribution simplex syncs."""
    torch.distributions.Distribution.set_default_validate_args(False)
    if device.type == "cuda":
        torch.backends.cuda.matmul.allow_tf32 = True
        torch.backends.cudnn.allow_tf32 = True
        if hasattr(torch, "set_float32_matmul_precision"):
            torch.set_float32_matmul_precision("high")


def _try_compile_fn(fn: Any, device: torch.device) -> Any:
    """Compile a forward callable on CUDA without mutating `nn.Module` state for clean ONNX export."""
    if device.type != "cuda" or not hasattr(torch, "compile"):
        return fn
    try:
        return torch.compile(fn, mode="default")
    except Exception as exc:
        print(f"[BotAI] torch.compile fallback to eager ({exc})")
        return fn


def _try_compile_forward_with_value(model: BotBrainNetV4, device: torch.device) -> Any:
    """Compile only `model.forward_with_value` for PPO without mutating `model` for ONNX export."""
    return _try_compile_fn(model.forward_with_value, device)


def _make_adamw(
    params: Any,
    lr: float,
    weight_decay: float,
    device: torch.device,
) -> torch.optim.AdamW:
    """Use fused CUDA AdamW when available to eliminate per-parameter optimizer kernel launch overhead."""
    if device.type == "cuda":
        try:
            return torch.optim.AdamW(params, lr=lr, weight_decay=weight_decay, fused=True)
        except (TypeError, RuntimeError):
            pass
    return torch.optim.AdamW(params, lr=lr, weight_decay=weight_decay)


def _eval_ema_macro_score(
    model: BotBrainNetV4,
    ema_state: dict[str, torch.Tensor],
    raid_prefixes: tuple[str, ...],
    device: torch.device,
    seed: int = 555,
) -> tuple[float, float]:
    live_backup = _snapshot_macro_state(model, raid_prefixes, to_cpu=False)
    model.load_state_dict(ema_state, strict=False)
    score, tech_pct = evaluate_vec_rollout_score(model, device, seed=seed)
    model.load_state_dict(live_backup, strict=False)
    return score, tech_pct


def _load_compatible_state_dict(
    model: BotBrainNetV4,
    loaded_sd: dict[str, torch.Tensor],
) -> tuple[int, int]:
    """Load all shape-compatible weights (enables seamless warm-start with zero-init extensions)."""
    cur_sd = model.state_dict()
    matched: dict[str, torch.Tensor] = {}
    for k, v in loaded_sd.items():
        if k in cur_sd and cur_sd[k].shape == v.shape:
            matched[k] = v
    model.load_state_dict(matched, strict=False)
    return len(matched), len(cur_sd)


def expand_state_dict_for_schema(
    model: BotBrainNetV4,
    loaded_sd: dict[str, torch.Tensor],
) -> tuple[int, int]:
    """Losslessly transfer an older action-aware checkpoint (e.g. 168D/48 -> 184D/52 or 194D/55).

    Copies all shared ResBlocks/Raid weights verbatim and slice-copies base, legal_mask, and readiness
    columns/rows into zero-initialized expanded stem, value critic, and action heads.
    """
    cur_sd = model.state_dict()
    src_stem = loaded_sd.get("macro_stem.0.weight")
    src_head = loaded_sd.get("macro_head.2.weight")
    if src_stem is None or src_head is None:
        return _load_compatible_state_dict(model, loaded_sd)

    src_in_dim = int(src_stem.shape[1])
    src_act_dim = int(src_head.shape[0])
    dst_in_dim = int(cur_sd["macro_stem.0.weight"].shape[1])
    dst_act_dim = int(cur_sd["macro_head.2.weight"].shape[0])

    try:
        src_layout = resolve_layout(src_in_dim, action_dim=src_act_dim)
        dst_layout = resolve_layout(dst_in_dim, action_dim=dst_act_dim)
    except ValueError:
        return _load_compatible_state_dict(model, loaded_sd)

    if not src_layout.has_action_signals or not dst_layout.has_action_signals:
        return _load_compatible_state_dict(model, loaded_sd)

    matched: dict[str, torch.Tensor] = {}
    copy_base = min(src_layout.base_feature_dim, dst_layout.base_feature_dim)
    copy_act = min(src_layout.macro_action_dim, dst_layout.macro_action_dim)

    for k, dst_t in cur_sd.items():
        if k not in loaded_sd:
            continue
        src_t = loaded_sd[k].to(device=dst_t.device, dtype=dst_t.dtype)
        if src_t.shape == dst_t.shape:
            matched[k] = src_t
            continue
        # Input-expanded linear weights: [hidden, feature_dim]
        if k in ("macro_stem.0.weight", "value_head.0.weight") and src_t.ndim == 2 and src_t.shape[0] == dst_t.shape[0]:
            expanded = torch.zeros_like(dst_t)
            expanded[:, :copy_base] = src_t[:, :copy_base]
            expanded[:, dst_layout.base_feature_dim : dst_layout.base_feature_dim + copy_act] = src_t[
                :, src_layout.base_feature_dim : src_layout.base_feature_dim + copy_act
            ]
            s_rdy = src_layout.base_feature_dim + src_layout.macro_action_dim
            d_rdy = dst_layout.base_feature_dim + dst_layout.macro_action_dim
            expanded[:, d_rdy : d_rdy + copy_act] = src_t[:, s_rdy : s_rdy + copy_act]
            matched[k] = expanded
            continue
        # Output-expanded action heads: [action_dim, head_hid] or [action_dim]
        if k in (
            "macro_head.2.weight",
            "macro_head.2.bias",
            "readiness_gate_head.2.weight",
            "readiness_gate_head.2.bias",
            "legal_gate_head.2.weight",
            "legal_gate_head.2.bias",
        ):
            if src_t.ndim == 2 and src_t.shape[1] == dst_t.shape[1]:
                expanded = torch.zeros_like(dst_t)
                expanded[:copy_act, :] = src_t[:copy_act, :]
                matched[k] = expanded
            elif src_t.ndim == 1:
                expanded = torch.zeros_like(dst_t)
                expanded[:copy_act] = src_t[:copy_act]
                matched[k] = expanded
            continue
        # Input-expanded tactical raid stem (e.g. 18D -> 24D): [raid_hid, tactical_in]
        if k == "raid_stem.0.weight" and src_t.ndim == 2 and src_t.shape[0] == dst_t.shape[0]:
            expanded = torch.zeros_like(dst_t)
            copy_tac = min(src_t.shape[1], dst_t.shape[1])
            expanded[:, :copy_tac] = src_t[:, :copy_tac]
            matched[k] = expanded
            continue
        # Input/output-expanded V14 context residual head: [64, v14_ctx_dim] or [action_dim, 64]
        if k == "v14_context_head.0.weight" and src_t.ndim == 2 and src_t.shape[0] == dst_t.shape[0]:
            expanded = torch.zeros_like(dst_t)
            c_in = min(src_t.shape[1], dst_t.shape[1])
            expanded[:, :c_in] = src_t[:, :c_in]
            matched[k] = expanded
            continue
        if k in ("v14_context_head.2.weight", "v14_context_head.2.bias"):
            expanded = torch.zeros_like(dst_t)
            if src_t.ndim == 2 and src_t.shape[1] == dst_t.shape[1]:
                expanded[:copy_act, :] = src_t[:copy_act, :]
                matched[k] = expanded
            elif src_t.ndim == 1:
                expanded[:copy_act] = src_t[:copy_act]
                matched[k] = expanded
            continue
        # Input-expanded strategy_head.0.weight: [64, hidden_dim (+ base_feature_dim)]
        if k == "strategy_head.0.weight" and src_t.ndim == 2 and src_t.shape[0] == dst_t.shape[0]:
            expanded = torch.zeros_like(dst_t)
            hid_dim = int(cur_sd["macro_stem.0.weight"].shape[0])
            copy_hid = min(hid_dim, src_t.shape[1], dst_t.shape[1])
            expanded[:, :copy_hid] = src_t[:, :copy_hid]
            if src_t.shape[1] > hid_dim and dst_t.shape[1] > hid_dim:
                copy_sb = min(src_t.shape[1] - hid_dim, dst_t.shape[1] - hid_dim)
                expanded[:, hid_dim : hid_dim + copy_sb] = src_t[:, hid_dim : hid_dim + copy_sb]
            matched[k] = expanded
            continue
        # Output-expanded strategy head (e.g. 4D -> 6D): [strategy_dim, 64] or [strategy_dim]
        if k in ("strategy_head.2.weight", "strategy_head.2.bias"):
            copy_st = min(src_t.shape[0], dst_t.shape[0])
            expanded = torch.zeros_like(dst_t)
            if src_t.ndim == 2 and src_t.shape[1] == dst_t.shape[1]:
                expanded[:copy_st, :] = src_t[:copy_st, :]
                matched[k] = expanded
            elif src_t.ndim == 1:
                expanded[:copy_st] = src_t[:copy_st]
                matched[k] = expanded

    model.load_state_dict(matched, strict=False)
    return len(matched), len(cur_sd)


def _compute_raid_loss(pred: torch.Tensor, target: torch.Tensor) -> torch.Tensor:
    """Sync-free MSE + Pairwise Margin Ranking + hard Frigo-vs-Bunker negative pair mining."""
    mse = F.mse_loss(pred, target)
    n = pred.shape[0]
    if n < 4:
        return mse
    perm = torch.randperm(n, device=pred.device)
    dy = target - target[perm]
    dp = pred - pred[perm]
    sig = (dy.abs() > 0.15).float()
    rank_loss = (F.relu(0.08 - torch.sign(dy) * dp) * sig).sum() / sig.sum().clamp(min=1.0)

    # Explicit Frigo (> +0.35) vs Bunker (< -0.25) margin enforcement (hard negative mining)
    is_frigo = target.squeeze(-1) > 0.35
    is_bunker = target.squeeze(-1) < -0.25
    hard_loss = torch.zeros((), dtype=pred.dtype, device=pred.device)
    if bool(is_frigo.any().item()) and bool(is_bunker.any().item()):
        f_pred = pred.squeeze(-1)[is_frigo]
        b_pred = pred.squeeze(-1)[is_bunker]
        k = min(64, f_pred.numel(), b_pred.numel())
        # Worst-scoring frigos vs highest-scoring bunkers (hardest negatives!)
        hard_f = torch.topk(f_pred, k, largest=False).values
        hard_b = torch.topk(b_pred, k, largest=True).values
        hard_loss = F.relu(0.65 - (hard_f - hard_b)).mean()

    return 0.86 * mse + 0.08 * rank_loss + 0.06 * hard_loss


@torch.no_grad()
def _eval_gate_vec_score(
    model: BotBrainNetV4,
    candidate_state: dict[str, torch.Tensor],
    raid_prefixes: tuple[str, ...],
    val_states: list[SimPlanetState],
    device: torch.device,
    horizon: int = 168,
    seed: int = 777,
) -> float:
    """Ultra-fast GPU-vectorized 7-day (168h) 4-tier holdout validation (~90ms on GPU, disjoint from final Gate)."""
    live_backup = _snapshot_macro_state(model, raid_prefixes, to_cpu=False)
    was_training = model.training
    model.load_state_dict(candidate_state, strict=False)
    model.eval()
    gen = torch.Generator(device=device)
    gen.manual_seed(seed)
    env = TorchOGameVecEnv.from_sim_states(val_states, device=device)
    total_rew = torch.zeros(env.batch_size, dtype=torch.float32, device=device)
    use_bf16 = _supports_bf16_autocast(device)
    for _ in range(horizon):
        feats, masks, _, _, step_ctx = env.observe_step(include_strategy_targets=False)
        with torch.amp.autocast("cuda", dtype=torch.bfloat16, enabled=use_bf16):
            logits_raw, _, pred_bs_raw, pred_st_raw = model(feats)
        acts = torch.argmax(logits_raw.float().masked_fill(~masks, -1e9), dim=1)
        total_rew += env.step(
            acts,
            strategy_actions=pred_st_raw.float(),
            batch_scales=pred_bs_raw.float(),
            generator=gen,
            precomputed=step_ctx,
        )
    model.load_state_dict(live_backup, strict=False)
    if was_training:
        model.train()
    return float(total_rew.mean().item())


def _eval_gate_slice_score(
    model: BotBrainNetV4,
    candidate_state: dict[str, torch.Tensor],
    raid_prefixes: tuple[str, ...],
    device: torch.device,
    episodes: int = 216,
    seed: int = VAL_SLICE_SEED,
    horizon: int = 168,
) -> float:
    """Evaluate a macro state across two disjoint internal 7-day slices (strictly disjoint from Gate seed=99901)."""
    from benchmark_ai import build_gate_states

    scores = [
        _eval_gate_vec_score(
            model,
            candidate_state,
            raid_prefixes,
            build_gate_states(episodes=episodes, seed=s),
            device,
            horizon=horizon,
            seed=s,
        )
        for s in (seed, seed + 1009)
    ]
    return sum(scores) / len(scores)


def warmup_critic(
    model: BotBrainNetV4,
    device: torch.device,
    seed: int,
    batch_envs: int = 8192,
    horizon: int = 32,
    epochs: int = 12,
    lr: float = 3e-3,
    gamma: float = 0.985,
) -> None:
    """Warm up decoupled value_head under frozen policy with 2-stage iterative bootstrap aligned to PPO gamma=0.985."""
    gen = torch.Generator(device=device)
    gen.manual_seed(seed)
    vec_env = TorchOGameVecEnv.random_curriculum(min(8192, batch_envs), device=device, generator=gen)
    obs_buf: list[torch.Tensor] = []
    rew_buf: list[torch.Tensor] = []
    use_bf16 = _supports_bf16_autocast(device)
    model.eval()
    with torch.no_grad():
        for _ in range(horizon):
            feats_t, masks_t, _, _, step_ctx = vec_env.observe_step(include_strategy_targets=False)
            with torch.amp.autocast("cuda", dtype=torch.bfloat16, enabled=use_bf16):
                logits_r, _, pred_bs_r, _ = model(feats_t)
            logits = logits_r.float()
            pred_bs = pred_bs_r.float()
            acts = torch.distributions.Categorical(
                logits=logits.masked_fill(~masks_t, -1e9), validate_args=False
            ).sample()
            obs_buf.append(feats_t)
            rew_buf.append(vec_env.step(acts, batch_scales=pred_bs, generator=gen, precomputed=step_ctx))
        term_obs = vec_env.to_features()

    w_obs = torch.cat(obs_buf, dim=0)
    critic_opt = _make_adamw(list(model.value_head.parameters()), lr=lr, weight_decay=1e-4, device=device)
    n_w = w_obs.size(0)
    mb = min(32768 if device.type == "cuda" else 16384, n_w)

    # 2-stage iterative bootstrap so value_head converges to true infinite-horizon gamma=0.985 returns
    stage_epochs = [max(1, epochs // 2), max(1, epochs - epochs // 2)]
    for ep_cnt in stage_epochs:
        model.eval()
        with torch.no_grad():
            next_v = model.value_head(term_obs).squeeze(-1)
        returns = []
        running_v = next_v
        for rew_t in reversed(rew_buf):
            running_v = rew_t + gamma * running_v
            returns.append(running_v)
        returns.reverse()
        w_ret = torch.cat(returns, dim=0)

        model.train()
        for _ in range(ep_cnt):
            perm = torch.randperm(n_w, device=device)
            for start in range(0, n_w, mb):
                idx = perm[start : start + mb]
                vals = model.value_head(w_obs[idx]).squeeze(-1)
                v_loss = F.smooth_l1_loss(vals, w_ret[idx], beta=2.5)
                critic_opt.zero_grad(set_to_none=True)
                v_loss.backward()
                torch.nn.utils.clip_grad_norm_(model.value_head.parameters(), 1.0)
                critic_opt.step()


def collect_dagger_hard_states(
    model: BotBrainNetV4,
    device: torch.device,
    n_candidates: int = 24000,
    seed: int = 2026,
    return_tensors: bool = False,
    max_rows: int = 0,
) -> tuple[Any, int]:
    """Generate fresh synthetic states and oversample hard masked mistakes against teacher v4."""
    synth_candidates = generate_synthetic_macro_dataset(n_samples=n_candidates, seed=seed)
    x_cand = torch.tensor([r[0] for r in synth_candidates], dtype=torch.float32, device=device)
    y_cand = torch.tensor([r[1] for r in synth_candidates], dtype=torch.long, device=device)

    was_training = model.training
    model.eval()
    pred_chunks: list[torch.Tensor] = []
    with torch.no_grad():
        for start in range(0, x_cand.shape[0], 4096):
            bx = x_cand[start : start + 4096]
            by = y_cand[start : start + 4096]
            logits, _, _, _ = model(bx)
            masked_logits = logits.masked_fill(~infer_bc_legal_mask(bx, by), -1e9)
            pred_chunks.append(torch.argmax(masked_logits, dim=1))
    pred_t = torch.cat(pred_chunks, dim=0)
    if was_training:
        model.train()

    dis_mask = pred_t != y_cand
    disagreements = int(dis_mask.sum().item())

    if return_tensors:
        bs_cand = torch.tensor([r[2] for r in synth_candidates], dtype=torch.float32, device=device)
        st_cand = torch.tensor([r[3] for r in synth_candidates], dtype=torch.float32, device=device)
        dis_idx = torch.nonzero(dis_mask, as_tuple=False).squeeze(1)
        all_idx = torch.cat([torch.arange(x_cand.shape[0], device=device), dis_idx, dis_idx], dim=0)
        if max_rows > 0 and all_idx.numel() > max_rows:
            pgen = torch.Generator(device=device)
            pgen.manual_seed(seed + 99)
            perm = torch.randperm(all_idx.numel(), device=device, generator=pgen)[:max_rows]
            all_idx = all_idx[perm]
        n_sel = int(all_idx.numel())
        tensors = (
            x_cand[all_idx],
            y_cand[all_idx],
            bs_cand[all_idx].unsqueeze(-1),
            st_cand[all_idx],
            torch.ones((n_sel, 1), dtype=torch.float32, device=device),
            torch.ones((n_sel,), dtype=torch.float32, device=device),
        )
        return tensors, disagreements

    hard_rows: list[tuple[list[float], int, float, list[float], float, float]] = []
    preds = pred_t.cpu().tolist()
    for (feats, target_act, bs, st), pred_act in zip(synth_candidates, preds):
        row = (feats, target_act, bs, st, 1.0, 1.0)
        hard_rows.append(row)
        if pred_act != target_act:
            hard_rows.append(row)
            hard_rows.append(row)

    return hard_rows, disagreements


@torch.no_grad()
def eval_raid_mse(
    model: BotBrainNetV4,
    raid_rows: list[tuple[list[float], float]],
    device: torch.device,
) -> float:
    """Evaluate tactical Raid head MSE on held-out FFI + DB battles."""
    if not raid_rows:
        return 0.0
    was_training = model.training
    model.eval()
    rx = torch.tensor([r[0] for r in raid_rows], dtype=torch.float32, device=device)
    ry = torch.tensor([r[1] for r in raid_rows], dtype=torch.float32, device=device).unsqueeze(-1)
    sq_sum = 0.0
    for start in range(0, rx.shape[0], 2048):
        _, r_pred, _, _ = model(rx[start : start + 2048])
        sq_sum += float(((r_pred - ry[start : start + 2048]) ** 2).sum().item())
    if was_training:
        model.train()
    return sq_sum / max(1, len(raid_rows))


@torch.no_grad()
def collect_expert_iteration_data(
    model: BotBrainNetV4,
    device: torch.device,
    n_worlds: int = 2048,
    k_branches: int = 6,
    horizon: int = 16,
    seed: int = 3030,
    return_tensors: bool = False,
) -> tuple[Any, int, float]:
    """GPU K-branch lookahead self-play: harvest trajectories strictly beating greedy baseline."""
    k = max(2, k_branches)
    was_training = model.training
    model.eval()

    gen = torch.Generator(device=device)
    gen.manual_seed(seed)
    worlds = TorchOGameVecEnv.random_curriculum(n_worlds, device=device, generator=gen)
    b_env = worlds.repeat_interleave(k)

    sm, sc, sd = b_env.hourly_prod()
    start_prod = sm + 1.5 * sc + 2.5 * sd
    start_tech = b_env.techs.float().sum(dim=1)

    temp_cycle = [0.65, 0.95, 1.25, 1.60, 2.00]
    temps = torch.tensor(
        [1.0] + [temp_cycle[(i - 1) % len(temp_cycle)] for i in range(1, k)],
        dtype=torch.float32,
        device=device,
    )
    branch_ids = torch.arange(b_env.batch_size, device=device) % k
    branch_temps = temps[branch_ids].unsqueeze(-1)
    is_greedy = branch_ids == 0
    is_explore = branch_ids >= max(2, k // 2)

    feats_steps: list[torch.Tensor] = []
    acts_steps: list[torch.Tensor] = []
    bs_steps: list[torch.Tensor] = []
    st_steps: list[torch.Tensor] = []
    total_rew = torch.zeros(b_env.batch_size, dtype=torch.float32, device=device)

    use_bf16 = _supports_bf16_autocast(device)
    for step_idx in range(horizon):
        feats_t, masks_t, bs_tgt_t, st_tgt_t, step_ctx = b_env.observe_step(include_strategy_targets=True)
        assert bs_tgt_t is not None and st_tgt_t is not None

        with torch.amp.autocast("cuda", dtype=torch.bfloat16, enabled=use_bf16):
            logits_r, _, _, _ = model(feats_t)
        logits = logits_r.float()
        masked_logits = logits.masked_fill(~masks_t, -1e9)
        greedy_acts = masked_logits.argmax(dim=1)
        sampled_acts = torch.distributions.Categorical(
            logits=masked_logits / branch_temps, validate_args=False
        ).sample()
        acts = torch.where(is_greedy, greedy_acts, sampled_acts)

        if step_idx <= 1:
            valid_probs = masks_t.float()
            row_sums = valid_probs.sum(dim=1, keepdim=True).clamp(min=1.0)
            rand_acts = torch.distributions.Categorical(
                probs=valid_probs / row_sums, validate_args=False
            ).sample()
            do_rand = is_explore & (torch.rand(b_env.batch_size, device=device, generator=gen) < 0.35)
            acts = torch.where(do_rand, rand_acts, acts)

        chosen_ok = masks_t.gather(1, acts.unsqueeze(1)).squeeze(1)
        acts = torch.where(chosen_ok, acts, greedy_acts)

        feats_steps.append(feats_t)
        acts_steps.append(acts)
        bs_steps.append(bs_tgt_t)
        st_steps.append(st_tgt_t)
        # Common Random Numbers (CRN): all K branches of each world share the exact same enemy threat roll
        shared_threat = (torch.rand(n_worlds, device=device, generator=gen) < 0.08).repeat_interleave(k)
        total_rew += b_env.step(acts, next_threat=shared_threat, generator=gen, precomputed=step_ctx)

    em, ec, ed = b_env.hourly_prod()
    end_prod = em + 1.5 * ec + 2.5 * ed
    scores = (
        total_rew
        + 0.05 * torch.log1p((end_prod - start_prod).clamp(min=0.0) / 1000.0)
    ).view(n_worlds, k)

    greedy_scores = scores[:, 0]
    mean_scores = scores.mean(dim=1)
    best_branch = scores.argmax(dim=1)
    best_scores = scores.gather(1, best_branch.unsqueeze(1)).squeeze(1)
    win_mask = (best_branch > 0) & (best_scores > greedy_scores + 0.05) & (best_scores > mean_scores + 0.06)

    win_worlds = int(win_mask.sum().item())
    if win_worlds == 0:
        if was_training:
            model.train()
        if return_tensors:
            empty = (
                torch.empty((0, FEATURE_DIM), dtype=torch.float32, device=device),
                torch.empty((0,), dtype=torch.long, device=device),
                torch.empty((0, 1), dtype=torch.float32, device=device),
                torch.empty((0, STRATEGY_DIM), dtype=torch.float32, device=device),
                torch.empty((0, 1), dtype=torch.float32, device=device),
                torch.empty((0,), dtype=torch.float32, device=device),
            )
            return empty, 0, 0.0
        return [], 0, 0.0

    adv_vals = best_scores - greedy_scores
    mean_adv = float(adv_vals[win_mask].mean().item())
    world_ids = torch.nonzero(win_mask, as_tuple=False).squeeze(1)
    if world_ids.numel() > 1024:
        top_idx = torch.topk(adv_vals[world_ids], 1024).indices
        world_ids = world_ids[top_idx]
    win_flat = world_ids * k + best_branch[world_ids]
    win_weights = (1.0 + 0.8 * adv_vals[world_ids]).clamp(0.5, 3.0)

    t_feats = torch.cat([f[win_flat] for f in feats_steps], dim=0)
    t_acts = torch.cat([a[win_flat] for a in acts_steps], dim=0)
    t_bs = torch.cat([b[win_flat] for b in bs_steps], dim=0)
    t_st = torch.cat([s[win_flat] for s in st_steps], dim=0)
    t_w = win_weights.repeat(len(feats_steps))
    if was_training:
        model.train()

    if return_tensors:
        n_ex = int(t_acts.shape[0])
        tensors = (
            t_feats,
            t_acts,
            t_bs,
            t_st,
            torch.ones((n_ex, 1), dtype=torch.float32, device=device),
            t_w,
        )
        return tensors, win_worlds, mean_adv

    w_feats = t_feats.cpu().tolist()
    w_acts = t_acts.cpu().tolist()
    w_bs = t_bs.squeeze(-1).cpu().tolist()
    w_st = t_st.cpu().tolist()

    expert_rows = [(f, int(a), float(bs), st, 1.0) for f, a, bs, st in zip(w_feats, w_acts, w_bs, w_st)]
    return expert_rows, win_worlds, mean_adv


def evaluate_vec_rollout_score(
    model: BotBrainNetV4,
    device: torch.device,
    seed: int = 7777,
    n_worlds: int = 2048,
    horizon: int = 48,
) -> tuple[float, float]:
    """Fast GPU policy check over 2048 diverse empires x 48 virtual hours (2 days) on pure outcome reward."""
    gen = torch.Generator(device=device)
    gen.manual_seed(seed)
    env = TorchOGameVecEnv.random_curriculum(n_worlds, device=device, generator=gen)
    total_rew = torch.zeros(n_worlds, dtype=torch.float32, device=device)
    tech_picks_t = torch.zeros((), dtype=torch.long, device=device)
    total_picks = 0
    use_bf16 = _supports_bf16_autocast(device)
    model.eval()
    with torch.no_grad():
        for _ in range(horizon):
            feats, masks, _, _, step_ctx = env.observe_step(include_strategy_targets=False)
            with torch.amp.autocast("cuda", dtype=torch.bfloat16, enabled=use_bf16):
                logits_raw, _, pred_bs_raw, pred_st_raw = model(feats)
            masked_logits = logits_raw.float().masked_fill(~masks, -1e9)
            acts = torch.argmax(masked_logits, dim=1)
            tech_picks_t += ((acts >= 13) & (acts <= 27)).sum()
            total_picks += n_worlds
            total_rew += env.step(
                acts,
                strategy_actions=pred_st_raw.float(),
                batch_scales=pred_bs_raw.float(),
                generator=gen,
                precomputed=step_ctx,
            )
    return float(total_rew.mean().item()), 100.0 * int(tech_picks_t.item()) / max(1, total_picks)


def resolve_gpu_schedule(
    device: torch.device,
    requested_batch_envs: int,
    requested_episodes: int,
) -> tuple[int, int, int, int, int]:
    """Choose `(rl_batch_envs, rl_episodes, rl_mb_size, bc_batch, raid_batch)` sized to saturate available VRAM."""
    req_eps = max(1, int(requested_episodes))
    if requested_batch_envs > 0:
        if device.type == "cuda":
            mb = min(131072, max(8192, requested_batch_envs * 2))
            return requested_batch_envs, req_eps, mb, 4096, 2048
        return requested_batch_envs, req_eps, min(8192, max(2048, requested_batch_envs * 2)), 1024, 512

    if device.type == "cuda":
        vram_gb = torch.cuda.get_device_properties(device).total_memory / (1024 ** 3)
        bf16_ok = _supports_bf16_autocast(device)
        if vram_gb >= 38.0:
            batch = 65536
            eff_eps = max(48, round(req_eps * 4096 / batch * 2.4))
            return batch, eff_eps, 131072, 8192, 4096
        if vram_gb >= 20.0:
            batch = 49152 if bf16_ok else 32768
            mb = 98304 if bf16_ok else 65536
            eff_eps = max(48, round(req_eps * 4096 / batch * (2.6 if bf16_ok else 1.9)))
            return batch, eff_eps, mb, 8192 if bf16_ok else 4096, 4096 if bf16_ok else 2048
        if vram_gb >= 14.0:
            if bf16_ok:
                batch = 49152
                eff_eps = max(48, round(req_eps * 4096 / batch * 2.6))
                return batch, eff_eps, 98304, 8192, 4096
            batch = 32768
            eff_eps = max(48, round(req_eps * 4096 / batch * 2.1))
            return batch, eff_eps, 65536, 4096, 2048
        if vram_gb >= 8.0:
            batch = 16384
            eff_eps = max(35, round(req_eps * 4096 / batch * 1.15))
            return batch, eff_eps, 32768, 4096, 2048
        batch = 8192
        eff_eps = max(50, round(req_eps * 4096 / batch))
        return batch, eff_eps, 16384, 2048, 1024

    return 2048, req_eps, 8192, 1024, 512


def train_and_export(args: argparse.Namespace) -> None:
    ver = _resolve_bot_ai_version()
    if args.export_test_fixture:
        torch.manual_seed(7)
        tiny = BotBrainNetV4(hidden_dim=32, num_blocks=1)
        export_onnx(tiny, args.export_test_fixture)
        size_kb = os.path.getsize(args.export_test_fixture) / 1024.0
        print(f"[BotAI {ver}] Exported tiny test fixture -> {args.export_test_fixture} ({size_kb:.1f} KB)")
        return

    start_ts = time.monotonic()
    deadline_ts = start_ts + args.max_minutes * 60.0
    device = torch.device("cuda" if torch.cuda.is_available() and not args.cpu else "cpu")
    _configure_cuda_perf(device)
    use_bf16 = _supports_bf16_autocast(device)
    rl_batch_envs, rl_episodes_pass, rl_mb_size, bc_batch, raid_batch = resolve_gpu_schedule(
        device, args.rl_batch_envs, args.rl_episodes
    )
    if args.rl_batch_envs == 0 and args.rl_horizon > 48:
        rl_batch_envs = max(4096, (rl_batch_envs * 48) // args.rl_horizon)
    print(
        f"[BotAI {ver}] Device: {device} (bf16={use_bf16}) | Passes: {args.passes} | Budget cap: {args.max_minutes:.1f} min"
    )
    print(
        f"[BotAI {ver} Schedule] rl_batch_envs={rl_batch_envs:,} | rl_horizon={args.rl_horizon} | rl_episodes/pass={rl_episodes_pass} "
        f"| mb_size={rl_mb_size:,} | bc_batch={bc_batch:,} | raid_batch={raid_batch:,}"
    )

    torch.manual_seed(args.seed)

    model = BotBrainNetV4(hidden_dim=args.hidden_dim, num_blocks=args.num_blocks).to(device)
    warm_started = False
    schema_expanded = False
    raid_warm_started = False
    init_ckpt = getattr(args, "init_checkpoint", None)
    if init_ckpt and os.path.isfile(init_ckpt):
        try:
            loaded_sd = torch.load(init_ckpt, map_location=device, weights_only=True)
            macro_stem_compatible = (
                "macro_stem.0.weight" in loaded_sd
                and loaded_sd["macro_stem.0.weight"].shape == model.state_dict()["macro_stem.0.weight"].shape
            )
            if macro_stem_compatible:
                matched_n, total_n = _load_compatible_state_dict(model, loaded_sd)
                if matched_n >= 16:
                    warm_started = True
                    raid_warm_started = True
                    print(
                        f"[BotAI {ver}] Warm-started full {FEATURE_DIM}D model weights from checkpoint: {init_ckpt} "
                        f"({matched_n}/{total_n} tensors matched)"
                    )
            else:
                src_in = int(loaded_sd["macro_stem.0.weight"].shape[1]) if "macro_stem.0.weight" in loaded_sd else 0
                if src_in >= 168:
                    matched_n, total_n = expand_state_dict_for_schema(model, loaded_sd)
                    warm_started = matched_n >= 16
                    schema_expanded = warm_started
                    raid_warm_started = matched_n >= 16
                    print(
                        f"[BotAI {ver}] Lossless schema expansion {src_in}D -> {FEATURE_DIM}D ({MACRO_ACTION_DIM} actions): "
                        f"transferred {matched_n}/{total_n} tensors (warm_start={warm_started}, schema_expanded={schema_expanded})."
                    )
                else:
                    # Seamless legacy 72D -> action-aware migration: transfer Raid Tower losslessly, train Macro fresh
                    raid_only = {k: v for k, v in loaded_sd.items() if k.startswith(("raid_stem.", "raid_block", "raid_out."))}
                    matched_r, _ = _load_compatible_state_dict(model, raid_only)
                    raid_warm_started = matched_r >= 6
                    print(
                        f"[BotAI {ver}] Migrating legacy {src_in}D checkpoint -> {FEATURE_DIM}D {ver}: transferred {matched_r} Raid Tower tensors "
                        f"(raid_warm_start={raid_warm_started}), training {FEATURE_DIM}D Action-Aware Macro fresh."
                    )
        except Exception as exc:
            print(f"[BotAI {ver}] Warm-start skipped ({exc}); using fresh random initialization.")
    ref_model: BotBrainNetV4 | None = None
    ref_forward: Any = None
    if warm_started and not getattr(args, "no_init_kl", False):
        ref_model = BotBrainNetV4(hidden_dim=args.hidden_dim, num_blocks=args.num_blocks).to(device)
        ref_model.load_state_dict(model.state_dict(), strict=True)
        ref_model.eval()
        for p in ref_model.parameters():
            p.requires_grad_(False)
        ref_forward = _try_compile_fn(ref_model.forward, device)
    ppo_forward_with_value = _try_compile_forward_with_value(model, device)
    compiled_macro_forward = _try_compile_fn(model.forward, device)
    total_params = sum(p.numel() for p in model.parameters())
    print(
        f"[BotAI {ver}] Model params: {total_params:,} (hidden={args.hidden_dim}, blocks={args.num_blocks}, "
        f"warm_start={warm_started}, raid_warm_start={raid_warm_started})"
    )

    macro_core_params = (
        list(model.macro_stem.parameters())
        + list(model.macro_blocks.parameters())
        + list(model.macro_head.parameters())
        + list(model.readiness_gate_head.parameters())
        + list(model.legal_gate_head.parameters())
        + list(model.batch_scale_head.parameters())
    )
    v14_ctx_params = list(model.v14_context_head.parameters()) if model.v14_context_head is not None else []
    critic_params = list(model.value_head.parameters())
    strat_params = list(model.strategy_head.parameters())
    macro_params = macro_core_params + v14_ctx_params + strat_params
    raid_params = (
        list(model.raid_stem.parameters())
        + list(model.raid_block.parameters())
        + list(model.raid_block2.parameters())
        + list(model.raid_out.parameters())
    )

    real_macro, raid_data = load_exported_dataset(args.dataset)
    base_synth = generate_synthetic_macro_dataset(n_samples=args.synth_macro, seed=args.seed)
    base_synth_rows = [(f, a, bs, st, 1.0, 1.0) for (f, a, bs, st) in base_synth]
    real_replay_tensors = _pack_macro_tensors(real_macro, device)
    top_real_awr_rows = [r for r in real_macro if len(r) > 5 and float(r[5]) >= 1.0]
    top_real_awr_tensors = _pack_macro_tensors(top_real_awr_rows, device)
    print(f"[BotAI {ver}] Base macro: {len(real_macro)} real + {len(base_synth_rows)} synth | DB raid rows: {len(raid_data)}")

    battle_ffi = BattleEngineFfi(args.battle_lib)
    print(f"[BotAI {ver}] BattleEngineFfi native={battle_ffi.native_available}, pass-1 combat rollouts={args.sim_battles}...")
    base_sim_rollouts = generate_combat_rollouts(battle_ffi, n_samples=args.sim_battles, seed=args.seed)

    raid_prefixes = ("raid_stem.", "raid_block", "raid_out.")
    raid_val_real = [r for i, r in enumerate(raid_data) if i % 10 == 0][:200]
    raid_train_real = [r for i, r in enumerate(raid_data) if not (i % 10 == 0 and i // 10 < 200)]
    raid_val_sim = generate_combat_rollouts(battle_ffi, n_samples=1000, seed=args.seed + 77777)
    raid_val = raid_val_sim + raid_val_real
    print(f"[BotAI {ver}] Raid split: train_real={len(raid_train_real)} | val_holdout={len(raid_val)}")

    from benchmark_ai import build_gate_states

    val_gate_states = build_gate_states(episodes=360 if rl_episodes_pass >= 10 else 72, seed=VAL_SEED)
    best_score = -1e9
    best_val_gate_score = -1e9
    best_gate_score = -1e9
    best_val_gate_state: dict[str, torch.Tensor] | None = None
    best_gate_macro_state: dict[str, torch.Tensor] | None = None
    best_macro_state = _snapshot_macro_state(model, raid_prefixes, to_cpu=True)
    ema_macro_state = _snapshot_macro_state(model, raid_prefixes, to_cpu=False)
    best_raid_mse = 1e9
    best_raid_state = {
        k: v.detach().cpu().clone()
        for k, v in model.state_dict().items()
        if k.startswith(raid_prefixes)
    }
    gate_eps = 216 if rl_episodes_pass >= 10 else 36
    if raid_warm_started and not warm_started:
        init_raid_mse = eval_raid_mse(model, raid_val, device)
        best_raid_mse = init_raid_mse
        print(f"[BotAI {ver}] Transferred Raid Tower baseline holdout val_mse={init_raid_mse:.4f}")
    if warm_started:
        init_val_r, init_tech = evaluate_vec_rollout_score(model, device)
        init_val_gate_r = _eval_gate_vec_score(
            model, best_macro_state, raid_prefixes, val_gate_states, device
        )
        init_gate_r = _eval_gate_slice_score(
            model, best_macro_state, raid_prefixes, device, episodes=gate_eps
        )
        init_raid_mse = eval_raid_mse(model, raid_val, device)
        best_score = -1e9 if schema_expanded else init_val_r
        best_val_gate_score = -1e9 if schema_expanded else init_val_gate_r
        best_val_gate_state = None if schema_expanded else {k: v.detach().cpu().clone() for k, v in best_macro_state.items()}
        best_gate_score = -1e9 if schema_expanded else init_gate_r
        best_gate_macro_state = None if schema_expanded else {k: v.detach().cpu().clone() for k, v in best_macro_state.items()}
        best_raid_mse = init_raid_mse
        print(
            f"[BotAI {ver}] Warm-start baseline floor: 48h_reward={init_val_r:.4f} "
            f"(tech={init_tech:.1f}%) | val_holdout_168h={init_val_gate_r:.4f} | val_slice={init_gate_r:.4f} "
            f"| raid_val_mse={init_raid_mse:.4f} (schema_expanded={schema_expanded})"
        )
        if schema_expanded:
            # 1. Fast supervised warm-up on strategy_head ONLY (reads raw [0..base_dim] + detached h).
            # 2. Frozen-core contrastive warm-up on v14_context_head ONLY (macro_core_params untouched!):
            #    peacetime states keep ctx_delta ~= 0.0 (preserving 100% of V12's 90-pt economy),
            #    while wartime/ACS states wake up fleet/ACS/ShipArchitect reflexes before 96h PPO!
            sx, sy, s_bs, s_st, s_aux, s_w = _pack_macro_tensors(base_synth_rows, device)
            st_opt = _make_adamw(strat_params, lr=3e-3, weight_decay=1e-4, device=device)
            n_sx = sx.shape[0]
            for _ in range(12):
                model.train()
                perm_s = torch.randperm(n_sx, device=device)
                for start in range(0, n_sx, bc_batch):
                    idx = perm_s[start : start + bc_batch]
                    with torch.amp.autocast("cuda", dtype=torch.bfloat16, enabled=use_bf16):
                        _, _, _, pred_st_w = compiled_macro_forward(sx[idx])
                    st_loss = F.mse_loss(pred_st_w.float(), s_st[idx])
                    st_opt.zero_grad(set_to_none=True)
                    st_loss.backward()
                    torch.nn.utils.clip_grad_norm_(strat_params, 2.0)
                    st_opt.step()
            if v14_ctx_params and model.v14_context_head is not None:
                s_mask = infer_bc_legal_mask(sx, sy)
                ctx_opt = _make_adamw(v14_ctx_params, lr=3e-3, weight_decay=1e-4, device=device)
                is_war_row = (sx[:, 88] > 0.5) | (sx[:, 92] > 0.5) | (sx[:, 93] > 0.5)
                is_war_act = ((sy >= 30) & (sy <= 36)) | (sy >= 57)
                war_sup = is_war_row & is_war_act
                peace_sup = ~is_war_row
                for _ in range(8):
                    model.train()
                    perm_c = torch.randperm(n_sx, device=device)
                    for start in range(0, n_sx, bc_batch):
                        idx = perm_c[start : start + bc_batch]
                        bx_c = sx[idx]
                        with torch.no_grad():
                            with torch.amp.autocast("cuda", dtype=torch.bfloat16, enabled=use_bf16):
                                h_c = model.macro_blocks(model.macro_stem(bx_c))
                                leg_c = bx_c[:, model.base_feature_dim : model.base_feature_dim + model.macro_action_dim]
                                rdy_c = bx_c[:, model.base_feature_dim + model.macro_action_dim : model.feature_dim]
                                base_logits_c = (
                                    model.macro_head(h_c)
                                    + model.readiness_gate_head(h_c) * rdy_c
                                    + model.legal_gate_head(h_c) * leg_c
                                ).float()
                        ctx_out = model.v14_context_head(bx_c[:, model.v14_ctx_start : model.base_feature_dim]).float()
                        tot_logits = torch.clamp(base_logits_c + ctx_out, -40.0, 40.0).masked_fill(~s_mask[idx], -1e9)
                        w_sel = war_sup[idx]
                        p_sel = peace_sup[idx]
                        loss_c = torch.zeros((), dtype=torch.float32, device=device)
                        if bool(w_sel.any().item()):
                            loss_c = loss_c + F.cross_entropy(tot_logits[w_sel], sy[idx][w_sel])
                        if bool(p_sel.any().item()):
                            loss_c = loss_c + 2.0 * ctx_out[p_sel].pow(2).mean()
                        ctx_opt.zero_grad(set_to_none=True)
                        loss_c.backward()
                        torch.nn.utils.clip_grad_norm_(v14_ctx_params, 2.0)
                        ctx_opt.step()
                del s_mask
            del sx, sy, s_bs, s_st, s_aux, s_w
            best_macro_state = _snapshot_macro_state(model, raid_prefixes, to_cpu=True)
            ema_macro_state = _snapshot_macro_state(model, raid_prefixes, to_cpu=False)
            if ref_model is not None:
                ref_model.load_state_dict(model.state_dict(), strict=True)
            post_val_gate_r = _eval_gate_vec_score(model, best_macro_state, raid_prefixes, val_gate_states, device)
            print(
                f"[BotAI {ver}] Completed schema-expansion warm-up (strategy_head 12ep + frozen-core v14_context_head 8ep) "
                f"| post_warmup_val_168h={post_val_gate_r:.4f}"
            )
    cumulative_ppo_steps = 0
    total_t0 = time.monotonic()

    for pass_idx in range(1, max(1, args.passes) + 1):
        if time.monotonic() >= deadline_ts:
            print(f"[BotAI {ver}] Budget cap reached before Pass {pass_idx}, using best checkpoint.")
            break

        lr_mult = 1.0 if pass_idx == 1 else (0.45 if pass_idx == 2 else (0.22 if pass_idx == 3 else 0.12))
        pass_lr = args.lr * lr_mult
        print(f"\n=== Training Pass {pass_idx}/{args.passes} (lr={pass_lr:.5f}) ===")

        # Stage A1: Fresh Pass 1 = Foundation Masked-Logit BC | Warm-start or Pass >= 2 = ExIt/DAgger Replay (no BC wipeout)
        if pass_idx == 1 and not warm_started:
            macro_data: list[tuple[Any, ...]] = (real_macro * 3) + base_synth_rows
            bc_epochs_pass = args.bc_epochs
            mx, my, m_bs, m_st, m_aux, m_w = _pack_macro_tensors(macro_data, device)
            m_mask = infer_bc_legal_mask(mx, my)
            n_bc = mx.shape[0]
            bc_steps = max(1, (n_bc + bc_batch - 1) // bc_batch)
            bc_lr = pass_lr * (1.8 if bc_batch >= 4096 else 1.0)

            macro_opt = _make_adamw(macro_params, lr=bc_lr, weight_decay=1e-4, device=device)
            bc_sched = torch.optim.lr_scheduler.CosineAnnealingLR(
                macro_opt, T_max=max(1, bc_epochs_pass), eta_min=bc_lr * 0.1
            )

            for epoch in range(bc_epochs_pass):
                if time.monotonic() > deadline_ts:
                    print(f"[BotAI {ver}] Budget cap reached during Stage A1 (Pass {pass_idx}), stopping early.")
                    break
                model.train()
                total_loss_t = torch.zeros((), dtype=torch.float32, device=device)
                perm_bc = torch.randperm(n_bc, device=device)
                for start in range(0, n_bc, bc_batch):
                    idx = perm_bc[start : start + bc_batch]
                    loss = compute_masked_bc_loss(
                        model,
                        mx[idx],
                        my[idx],
                        m_bs[idx],
                        m_st[idx],
                        m_aux[idx],
                        m_w[idx],
                        use_bf16=use_bf16,
                        precomputed_mask=m_mask[idx],
                        forward_fn=compiled_macro_forward,
                    )
                    macro_opt.zero_grad(set_to_none=True)
                    loss.backward()
                    torch.nn.utils.clip_grad_norm_(macro_params, 2.0)
                    macro_opt.step()
                    total_loss_t += loss.detach()
                bc_sched.step()
                if (epoch + 1) % max(1, bc_epochs_pass // 4) == 0:
                    print(f"  [Pass {pass_idx} BC {epoch + 1}/{bc_epochs_pass}] loss={float(total_loss_t.item()) / bc_steps:.4f}")
            del mx, my, m_bs, m_st, m_aux, m_w, m_mask

            ema_macro_state = _snapshot_macro_state(model, raid_prefixes, to_cpu=False)
            bc_val_r, bc_tech = evaluate_vec_rollout_score(model, device)
            print(f"  [Pass 1 BC Baseline Eval] 48h_reward={bc_val_r:.4f} | tech_share={bc_tech:.1f}%")
            best_score = bc_val_r
            best_macro_state = _snapshot_macro_state(model, raid_prefixes, to_cpu=True)
            warmup_critic(model, device, seed=args.seed + 1049, batch_envs=rl_batch_envs, horizon=32, epochs=12, lr=3e-3)

            replay_tensors = real_replay_tensors
            replay_coef = 0.01
        else:
            # Start monotonically from best Gate-verified checkpoint (fallback to best VecEnv state on fresh runs)
            resume_state = best_gate_macro_state if best_gate_macro_state is not None else best_macro_state
            model.load_state_dict(resume_state, strict=False)
            ema_macro_state = _snapshot_macro_state(model, raid_prefixes, to_cpu=False)

            if warm_started:
                # Warm-start fine-tuning keeps champion logits intact instead of regressing to heuristic teacher
                ex_worlds = 4096 if device.type == "cuda" else 512
                ex_branches = 8 if device.type == "cuda" else 4
                ex_horizon = 20 if device.type == "cuda" else 12
                expert_tensors, win_worlds, mean_adv = collect_expert_iteration_data(
                    model,
                    device,
                    n_worlds=ex_worlds,
                    k_branches=ex_branches,
                    horizon=ex_horizon,
                    seed=args.seed + pass_idx * 2029,
                    return_tensors=True,
                )
                replay_parts = [expert_tensors, top_real_awr_tensors] if win_worlds > 0 else [top_real_awr_tensors]
                if schema_expanded and pass_idx == 1:
                    # Bootstrap newly expanded Lifeforms (48..51), Moons (52..54), Orion (55..56), War/ACS (57..58), ShipArchitect (59)
                    lf_moon_rows = [
                        r
                        for r in base_synth_rows
                        if r[1] >= 48
                        or r[0][57] > 0.5
                        or r[0][72] > 0.5
                        or (len(r[0]) > 103 and (r[0][88] > 0.5 or r[0][90] > 0.5 or r[0][92] > 0.5 or r[0][93] > 0.5 or r[0][103] > 0.5))
                    ]
                    if lf_moon_rows:
                        replay_parts.append(_pack_macro_tensors(lf_moon_rows[:32768], device))
                replay_tensors = _concat_macro_tensors(replay_parts)
                if replay_tensors[0].shape[0] == 0:
                    replay_tensors = real_replay_tensors
                replay_coef = 0.035 if (schema_expanded and pass_idx == 1) else 0.004
                print(
                    f"  [WarmReplay Pass {pass_idx}] win_worlds={win_worlds:,}/{ex_worlds:,} | mean_adv=+{mean_adv:.3f} "
                    f"| expert_rows={int(expert_tensors[0].shape[0]):,} | inline_replay={int(replay_tensors[0].shape[0]):,} (coef={replay_coef:.3f})"
                )
            else:
                ex_worlds = 8192 if (device.type == "cuda" and rl_batch_envs >= 65536) else (4096 if device.type == "cuda" else 512)
                ex_branches = 10 if (device.type == "cuda" and rl_batch_envs >= 65536) else (8 if device.type == "cuda" else 4)
                ex_horizon = 24 if (device.type == "cuda" and rl_batch_envs >= 65536) else (20 if device.type == "cuda" else 12)
                expert_tensors, win_worlds, mean_adv = collect_expert_iteration_data(
                    model,
                    device,
                    n_worlds=ex_worlds,
                    k_branches=ex_branches,
                    horizon=ex_horizon,
                    seed=args.seed + pass_idx * 2029,
                    return_tensors=True,
                )
                dagger_tensors, dis = collect_dagger_hard_states(
                    model,
                    device,
                    n_candidates=12000 if rl_batch_envs >= 65536 else 8000,
                    seed=args.seed + pass_idx * 1337,
                    return_tensors=True,
                    max_rows=24576 if rl_batch_envs >= 65536 else 16384,
                )
                n_exp_rows = int(expert_tensors[0].shape[0])
                n_dag_rows = int(dagger_tensors[0].shape[0])
                replay_tensors = _concat_macro_tensors([expert_tensors, dagger_tensors, top_real_awr_tensors])
                if replay_tensors[0].shape[0] == 0:
                    replay_tensors = real_replay_tensors
                replay_coef = 0.012 if pass_idx <= 2 else 0.006
                print(
                    f"  [ExIt+Replay Pass {pass_idx}] win_worlds={win_worlds:,}/{ex_worlds:,} | mean_adv=+{mean_adv:.3f} "
                    f"| expert_rows={n_exp_rows:,} | dagger_anchor={n_dag_rows:,} (dis={dis:,}) "
                    f"| inline_replay={int(replay_tensors[0].shape[0]):,} (coef={replay_coef:.3f})"
                )
            warmup_critic(model, device, seed=args.seed + pass_idx * 4049, batch_envs=rl_batch_envs, horizon=32, epochs=12, lr=3e-3)

        rep_x, rep_y, rep_bs, rep_st, rep_aux, rep_w = replay_tensors
        n_rep = rep_x.shape[0]
        rep_mask = infer_bc_legal_mask(rep_x, rep_y) if n_rep > 0 else torch.empty((0, MACRO_ACTION_DIM), dtype=torch.bool, device=device)

        # Stage A2: Tactical Raid ResNet Tower (+ fresh FFI rollouts per pass & holdout validation)
        if pass_idx == 1:
            sim_rollouts = base_sim_rollouts
            raid_epochs_pass = args.raid_epochs
        else:
            # Always continue Raid fine-tuning monotonically from the best holdout Raid weights
            model.load_state_dict(best_raid_state, strict=False)
            sim_rollouts = generate_combat_rollouts(
                battle_ffi,
                n_samples=args.sim_battles,
                seed=args.seed + pass_idx * 911,
            )
            raid_epochs_pass = max(20, args.raid_epochs // pass_idx)

        real_raid_cap = min(len(raid_train_real), max(4000, len(sim_rollouts) // 4))
        if len(raid_train_real) > real_raid_cap:
            sampled_real_raids = random.Random(args.seed + pass_idx * 313).sample(raid_train_real, real_raid_cap)
        else:
            sampled_real_raids = raid_train_real
        pass_raid_data = sim_rollouts + sampled_real_raids
        rx = torch.tensor([r[0] for r in pass_raid_data], dtype=torch.float32, device=device)
        ry = torch.tensor([r[1] for r in pass_raid_data], dtype=torch.float32, device=device).unsqueeze(-1)
        n_raid = rx.shape[0]
        raid_steps = max(1, (n_raid + raid_batch - 1) // raid_batch)
        raid_lr = pass_lr * (0.45 if raid_warm_started else (1.5 if raid_batch >= 2048 else 1.0))
        raid_opt = _make_adamw(raid_params, lr=raid_lr, weight_decay=1e-4, device=device)
        raid_sched = torch.optim.lr_scheduler.CosineAnnealingLR(raid_opt, T_max=max(1, raid_epochs_pass), eta_min=raid_lr * 0.1)

        for epoch in range(raid_epochs_pass):
            if time.monotonic() > deadline_ts:
                print(f"[BotAI {ver}] Budget cap reached during Stage A2 (Pass {pass_idx}), stopping early.")
                break
            model.train()
            total_loss_t = torch.zeros((), dtype=torch.float32, device=device)
            perm_r = torch.randperm(n_raid, device=device)
            for start in range(0, n_raid, raid_batch):
                idx = perm_r[start : start + raid_batch]
                with torch.amp.autocast("cuda", dtype=torch.bfloat16, enabled=use_bf16):
                    _, r_pred_raw, _, _ = compiled_macro_forward(rx[idx])
                loss = _compute_raid_loss(r_pred_raw.float(), ry[idx])
                raid_opt.zero_grad(set_to_none=True)
                loss.backward()
                torch.nn.utils.clip_grad_norm_(raid_params, 2.0)
                raid_opt.step()
                total_loss_t += loss.detach()
            raid_sched.step()
            if (epoch + 1) % max(1, raid_epochs_pass // 4) == 0:
                print(f"  [Pass {pass_idx} Raid {epoch + 1}/{raid_epochs_pass}] mse={float(total_loss_t.item()) / raid_steps:.4f}")
        del rx, ry

        raid_val_mse = eval_raid_mse(model, raid_val, device)
        if raid_val_mse < best_raid_mse or (pass_idx == 1 and not raid_warm_started):
            best_raid_mse = raid_val_mse
            best_raid_state = {
                k: v.detach().cpu().clone()
                for k, v in model.state_dict().items()
                if k.startswith(raid_prefixes)
            }
        print(f"  [Pass {pass_idx} Raid Holdout] val_mse={raid_val_mse:.4f} | best_val_mse={best_raid_mse:.4f}")

        # Stage B: GPU-Vectorized Masked PPO-clip + GAE optimization (single fused AdamW with decoupled LR param groups)
        ppo_batch_scale = min(1.8 if warm_started else 2.8, math.sqrt(max(1.0, rl_mb_size / 8192.0)))
        ppo_lr = args.lr * (0.18 if pass_idx == 1 else (0.11 if pass_idx == 2 else (0.06 if pass_idx == 3 else 0.035))) * ppo_batch_scale
        ppo_param_groups = [
            {"params": macro_core_params, "lr": ppo_lr},
            {"params": critic_params, "lr": ppo_lr * 3.0},
            {"params": strat_params, "lr": ppo_lr * 2.0},
        ]
        if v14_ctx_params:
            ppo_param_groups.append({"params": v14_ctx_params, "lr": ppo_lr * 4.0})
        ppo_opt = _make_adamw(
            ppo_param_groups,
            lr=ppo_lr,
            weight_decay=1e-4,
            device=device,
        )
        t_max_ep = max(1, rl_episodes_pass)
        ppo_sched = torch.optim.lr_scheduler.LambdaLR(
            ppo_opt,
            lr_lambda=lambda ep, tm=t_max_ep: 0.15 + 0.85 * 0.5 * (1.0 + math.cos(math.pi * min(ep, tm) / tm)),
        )
        vec_gen = torch.Generator(device=device)
        vec_gen.manual_seed(args.seed + pass_idx * 10007)
        gamma = 0.992
        gae_lambda = 0.96
        clip_eps = 0.15 if (warm_started or pass_idx >= 3) else 0.2
        ent_scale = 0.45 if warm_started else 1.0
        ent_base_start, ent_base_end = (
            (0.024, 0.008)
            if pass_idx == 1
            else ((0.012, 0.004) if pass_idx == 2 else ((0.006, 0.0015) if pass_idx == 3 else (0.004, 0.001)))
        )
        ent_start, ent_end = ent_base_start * ent_scale, ent_base_end * ent_scale
        kl_base = 0.006 if (schema_expanded and pass_idx == 1) else (0.025 if pass_idx == 1 else (0.015 if pass_idx == 2 else (0.008 if pass_idx == 3 else 0.004)))
        kl_coef = kl_base if ref_model is not None else 0.0

        if device.type == "cuda":
            torch.cuda.synchronize()
        ppo_t0 = time.monotonic()
        pass_ppo_steps = 0
        eval_interval = max(1, rl_episodes_pass // 4)
        evaluated_last = False

        for rl_ep in range(rl_episodes_pass):
            if time.monotonic() > deadline_ts:
                print(f"[BotAI {ver}] Budget cap reached during PPO (Pass {pass_idx}), stopping cleanly.")
                break

            vec_env = TorchOGameVecEnv.random_curriculum(rl_batch_envs, device=device, generator=vec_gen)
            obs_buf: list[torch.Tensor] = []
            mask_buf: list[torch.Tensor] = []
            act_buf: list[torch.Tensor] = []
            old_lp_buf: list[torch.Tensor] = []
            val_buf: list[torch.Tensor] = []
            rew_buf: list[torch.Tensor] = []
            bs_tgt_buf: list[torch.Tensor] = []
            st_tgt_buf: list[torch.Tensor] = []

            model.eval()
            with torch.no_grad():
                for _ in range(args.rl_horizon):
                    feats_t, masks_t, bs_tgt_t, st_tgt_t, step_ctx = vec_env.observe_step(include_strategy_targets=True)
                    assert bs_tgt_t is not None and st_tgt_t is not None

                    with torch.amp.autocast("cuda", dtype=torch.bfloat16, enabled=use_bf16):
                        logits_r, _, pred_bs_r, _, values_r = ppo_forward_with_value(feats_t)
                    logits = logits_r.float()
                    pred_bs_roll = pred_bs_r.float()
                    values = values_r.float()
                    masked_logits = logits.masked_fill(~masks_t, -1e9)
                    log_probs = F.log_softmax(masked_logits, dim=-1)
                    actions = torch.multinomial(log_probs.exp(), 1, replacement=True, generator=vec_gen).squeeze(1)
                    old_lp = log_probs.gather(1, actions.unsqueeze(1)).squeeze(1)

                    obs_buf.append(feats_t)
                    mask_buf.append(masks_t)
                    act_buf.append(actions)
                    old_lp_buf.append(old_lp)
                    val_buf.append(values)
                    bs_tgt_buf.append(bs_tgt_t)
                    st_tgt_buf.append(st_tgt_t)

                    step_rewards = vec_env.step(
                        actions,
                        batch_scales=pred_bs_roll,
                        generator=vec_gen,
                        precomputed=step_ctx,
                    )
                    rew_buf.append(step_rewards)

                next_feats_t = vec_env.to_features()
                with torch.amp.autocast("cuda", dtype=torch.bfloat16, enabled=use_bf16):
                    _, _, _, _, next_val_r = ppo_forward_with_value(next_feats_t)
                next_val = next_val_r.float()

            advantages = torch.zeros(args.rl_horizon, rl_batch_envs, dtype=torch.float32, device=device)
            last_gae = torch.zeros(rl_batch_envs, dtype=torch.float32, device=device)
            for t in reversed(range(args.rl_horizon)):
                next_v = next_val if t == args.rl_horizon - 1 else val_buf[t + 1]
                delta = rew_buf[t] + gamma * next_v - val_buf[t]
                last_gae = delta + gamma * gae_lambda * last_gae
                advantages[t] = last_gae

            vals_stacked = torch.stack(val_buf)
            returns = advantages + vals_stacked
            b_obs = torch.cat(obs_buf, dim=0)
            b_masks = torch.cat(mask_buf, dim=0)
            b_acts = torch.cat(act_buf, dim=0)
            b_old_lp = torch.cat(old_lp_buf, dim=0)
            b_vals = torch.cat(val_buf, dim=0)
            b_bs_tgt = torch.cat(bs_tgt_buf, dim=0)
            b_st_tgt = torch.cat(st_tgt_buf, dim=0)
            b_adv = advantages.reshape(-1)
            b_adv = (b_adv - b_adv.mean()) / (b_adv.std() + 1e-6)
            b_ret = returns.reshape(-1)

            entropy_coef = ent_start - (ent_start - ent_end) * (rl_ep / max(1, rl_episodes_pass - 1))
            st_sup_coef = 0.25 if pass_idx == 1 else 0.15
            model.train()
            n_total = b_obs.size(0)
            pass_ppo_steps += n_total
            cumulative_ppo_steps += n_total
            mb_size = min(rl_mb_size, n_total)
            rep_mb = min(2048, n_rep)
            for _ in range(4):
                perm = torch.randperm(n_total, device=device)
                for start in range(0, n_total, mb_size):
                    idx = perm[start : start + mb_size]
                    with torch.amp.autocast("cuda", dtype=torch.bfloat16, enabled=use_bf16):
                        logits_mb, _, pred_bs_mb, pred_st_mb, vals_mb = ppo_forward_with_value(b_obs[idx])
                    logits = logits_mb.float()
                    pred_bs = pred_bs_mb.float()
                    pred_st = pred_st_mb.float()
                    vals = vals_mb.float()
                    inv_mask = ~b_masks[idx]
                    masked_logits = logits.masked_fill(inv_mask, -1e9)
                    log_probs = F.log_softmax(masked_logits, dim=-1)
                    probs = log_probs.exp()
                    new_lp = log_probs.gather(1, b_acts[idx].unsqueeze(1)).squeeze(1)
                    ratio = torch.exp(new_lp - b_old_lp[idx])
                    surr1 = ratio * b_adv[idx]
                    surr2 = torch.clamp(ratio, 1.0 - clip_eps, 1.0 + clip_eps) * b_adv[idx]
                    policy_loss = -torch.min(surr1, surr2).mean()

                    # Clipped Huber Value Loss (return-scaled beta=2.5, clip=1.0)
                    vals_clipped = b_vals[idx] + torch.clamp(vals - b_vals[idx], -1.0, 1.0)
                    vf_unclipped = F.smooth_l1_loss(vals, b_ret[idx], beta=2.5, reduction="none")
                    vf_clipped = F.smooth_l1_loss(vals_clipped, b_ret[idx], beta=2.5, reduction="none")
                    value_loss = torch.maximum(vf_unclipped, vf_clipped).mean()

                    # Clean detached supervision on strategy[4] & batch_scale (no broken clamped Gaussian PPO)
                    aux_loss = 0.25 * F.mse_loss(pred_bs, b_bs_tgt[idx]) + st_sup_coef * F.mse_loss(pred_st, b_st_tgt[idx])
                    entropy = -(probs * torch.where(probs > 0.0, log_probs, 0.0)).sum(dim=-1).mean()
                    legal_f = b_masks[idx].float()
                    legal_cnt = legal_f.sum().clamp(min=1.0)
                    logit_reg = 4e-4 * ((F.relu(logits - 7.5).pow(2) + F.relu(-7.5 - logits).pow(2)) * legal_f).sum() / legal_cnt
                    kl_loss = torch.zeros((), dtype=torch.float32, device=device)
                    if ref_model is not None and kl_coef > 0.0:
                        with torch.no_grad():
                            with torch.amp.autocast("cuda", dtype=torch.bfloat16, enabled=use_bf16):
                                ref_logits_mb, _, _, _ = ref_forward(b_obs[idx])
                            ref_lp = F.log_softmax(ref_logits_mb.float().masked_fill(inv_mask, -1e9), dim=-1)
                            ref_p = ref_lp.exp()
                        kl_loss = (ref_p * torch.where(ref_p > 0.0, ref_lp - log_probs, 0.0)).sum(dim=-1).mean()
                    loss = (
                        policy_loss
                        + 0.5 * value_loss
                        + aux_loss
                        - entropy_coef * entropy
                        + kl_coef * kl_loss
                        + logit_reg
                    )

                    if n_rep > 0 and replay_coef > 0.0:
                        r_idx = torch.randint(0, n_rep, (rep_mb,), device=device)
                        loss = loss + replay_coef * compute_masked_bc_loss(
                            model,
                            rep_x[r_idx],
                            rep_y[r_idx],
                            rep_bs[r_idx],
                            rep_st[r_idx],
                            rep_aux[r_idx],
                            rep_w[r_idx],
                            use_bf16=use_bf16,
                            precomputed_mask=rep_mask[r_idx],
                            forward_fn=compiled_macro_forward,
                        )

                    ppo_opt.zero_grad(set_to_none=True)
                    loss.backward()
                    torch.nn.utils.clip_grad_norm_(macro_core_params, 1.0)
                    if v14_ctx_params:
                        torch.nn.utils.clip_grad_norm_(v14_ctx_params, 2.0)
                    torch.nn.utils.clip_grad_norm_(critic_params, 1.0)
                    torch.nn.utils.clip_grad_norm_(strat_params, 1.0)
                    ppo_opt.step()

            ppo_sched.step()
            _update_ema_state(ema_macro_state, model, decay=0.88)

            evaluated_last = ((rl_ep + 1) % eval_interval == 0) or (rl_ep == rl_episodes_pass - 1)
            if evaluated_last:
                mean_r = torch.stack(rew_buf).mean().item()
                ema_r, ema_tech = _eval_ema_macro_score(model, ema_macro_state, raid_prefixes, device, seed=7777)
                val_gate_r = _eval_gate_vec_score(model, ema_macro_state, raid_prefixes, val_gate_states, device)
                tag = ""
                if ema_r >= best_score:
                    best_score = ema_r
                    best_macro_state = {k: v.detach().cpu().clone() for k, v in ema_macro_state.items()}
                    tag = " [NEW BEST]"
                if val_gate_r >= best_val_gate_score:
                    best_val_gate_score = val_gate_r
                    best_val_gate_state = {k: v.detach().cpu().clone() for k, v in ema_macro_state.items()}
                    tag += " [PEAK VAL-GATE]"
                print(
                    f"  [Pass {pass_idx} PPO {rl_ep + 1}/{rl_episodes_pass}] step_r={mean_r:.4f} "
                    f"| ema_48h={ema_r:.4f} val_holdout={val_gate_r:.4f} tech={ema_tech:.1f}%{tag} cum={cumulative_ppo_steps:,}"
                )

        if device.type == "cuda":
            torch.cuda.synchronize()
        ppo_dt = max(1e-6, time.monotonic() - ppo_t0)
        if pass_ppo_steps > 0:
            print(f"[Pass {pass_idx} VecEnv] Simulated {pass_ppo_steps:,} PPO turns in {ppo_dt:.1f}s ({pass_ppo_steps / ppo_dt:,.0f} env-steps/sec)")

        if pass_ppo_steps > 0:
            if not evaluated_last:
                val_reward, val_tech_pct = _eval_ema_macro_score(model, ema_macro_state, raid_prefixes, device, seed=7777)
                val_gate_r = _eval_gate_vec_score(model, ema_macro_state, raid_prefixes, val_gate_states, device)
                print(
                    f"[Pass {pass_idx} Eval] ema_48h_reward={val_reward:.4f} "
                    f"| val_holdout={val_gate_r:.4f} | tech_share={val_tech_pct:.1f}%"
                )
                if val_reward >= best_score:
                    best_score = val_reward
                    best_macro_state = {k: v.detach().cpu().clone() for k, v in ema_macro_state.items()}
                if val_gate_r >= best_val_gate_score:
                    best_val_gate_score = val_gate_r
                    best_val_gate_state = {k: v.detach().cpu().clone() for k, v in ema_macro_state.items()}
            candidates: list[tuple[str, dict[str, torch.Tensor]]] = [
                ("best_ema", best_macro_state),
                ("end_ema", ema_macro_state),
            ]
            if best_val_gate_state is not None:
                candidates.append(("peak_val", best_val_gate_state))
            scored = [
                (name, st, _eval_gate_slice_score(model, st, raid_prefixes, device, episodes=gate_eps))
                for name, st in candidates
            ]
            pick_name, pick_state, pick_gate_r = max(scored, key=lambda item: item[2])
            gate_tag = ""
            if pick_gate_r >= best_gate_score:
                best_gate_score = pick_gate_r
                best_gate_macro_state = {k: v.detach().cpu().clone() for k, v in pick_state.items()}
                # Enable KL-anchor on fresh runs too starting from Pass 2 (prevents policy collapse)
                if ref_model is None:
                    ref_model = BotBrainNetV4(hidden_dim=args.hidden_dim, num_blocks=args.num_blocks).to(device)
                    ref_model.eval()
                    for p in ref_model.parameters():
                        p.requires_grad_(False)
                    ref_forward = _try_compile_fn(ref_model.forward, device)
                ref_model.load_state_dict(best_gate_macro_state, strict=False)
                gate_tag = f" [BEST GATE: {pick_name}]"
            scores_str = " | ".join(f"{n}={sc:.4f}" for n, _, sc in scored)
            print(f"[Pass {pass_idx} Gate-{gate_eps}] {scores_str}{gate_tag}")
        del rep_x, rep_y, rep_bs, rep_st, rep_aux, rep_w, rep_mask

    final_macro_state = best_gate_macro_state if best_gate_macro_state is not None else best_macro_state
    model.load_state_dict({**final_macro_state, **best_raid_state})
    total_dt = max(1e-6, time.monotonic() - total_t0)
    print(
        f"\n[BotAI {ver} Multi-Pass] Total simulated PPO turns: {cumulative_ppo_steps:,} in {total_dt:.1f}s "
        f"| Best EMA eval reward={best_score:.4f} | Best raid val_mse={best_raid_mse:.4f}"
    )
    export_onnx(model, args.output)
    save_ckpt = getattr(args, "save_checkpoint", None)
    if save_ckpt:
        ckpt_dir = os.path.dirname(os.path.abspath(save_ckpt))
        if ckpt_dir:
            os.makedirs(ckpt_dir, exist_ok=True)
        torch.save({k: v.detach().cpu() for k, v in model.state_dict().items()}, save_ckpt)
        print(f"[BotAI {ver}] Saved PyTorch checkpoint -> {save_ckpt}")
    elapsed = time.monotonic() - start_ts
    size_kb = os.path.getsize(args.output) / 1024.0
    print(f"[BotAI {ver}] Exported ONNX -> {args.output} ({size_kb:.1f} KB) in {elapsed:.1f}s")


def parse_args() -> argparse.Namespace:
    p = argparse.ArgumentParser(description=f"Train OGameX Bot AI {BOT_AI_VERSION} (Multi-Pass ResNet + DAgger + PPO) and export bot_brain.onnx")
    p.add_argument("--dataset", type=str, default=None, help="Path to exported dataset.jsonl(.gz)")
    p.add_argument("--battle-lib", type=str, default=None, help="Path to libbattle_engine_ffi.so")
    p.add_argument("--output", type=str, default="Modules/Bots/resources/models/bot_brain.onnx")
    p.add_argument("--export-test-fixture", type=str, default=None, help="Export lightweight v4 test ONNX fixture and exit")
    p.add_argument("--hidden-dim", type=int, default=384)
    p.add_argument("--num-blocks", type=int, default=5)
    p.add_argument("--passes", type=int, default=4, help="Number of progressive DAgger + PPO passes")
    p.add_argument("--synth-macro", type=int, default=180000)
    p.add_argument("--bc-epochs", type=int, default=60)
    p.add_argument("--raid-epochs", type=int, default=50)
    p.add_argument("--rl-episodes", type=int, default=280)
    p.add_argument("--rl-batch-envs", type=int, default=0, help="Parallel VecEnv worlds (0 = auto-scale by GPU VRAM)")
    p.add_argument("--rl-horizon", type=int, default=48)
    p.add_argument("--sim-battles", type=int, default=80000)
    p.add_argument("--lr", type=float, default=1e-3)
    p.add_argument("--max-minutes", type=float, default=50.0, help="Hard wall-clock budget cap")
    p.add_argument("--seed", type=int, default=42)
    p.add_argument("--init-checkpoint", type=str, default=None, help="Optional .pt state_dict to warm-start fine-tuning")
    p.add_argument("--save-checkpoint", type=str, default=None, help="Optional output path for final .pt state_dict")
    p.add_argument("--no-init-kl", action="store_true", help="Disable initial KL anchor on warm-start (enables clean-basin V14 expansion)")
    p.add_argument("--cpu", action="store_true")
    return p.parse_args()


if __name__ == "__main__":
    train_and_export(parse_args())
