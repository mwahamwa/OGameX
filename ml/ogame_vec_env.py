"""GPU-vectorized 168-feature / 48-action OGame v9 action-aware RL environment (`TorchOGameVecEnv`).

Exact batched tensor equivalent of `ml/ogame_sim.py` designed to execute tens of
millions of OGame simulation hours entirely in PyTorch GPU/CPU tensors without
Python per-planet loops.
"""

from __future__ import annotations

import math

import torch
import torch.nn.functional as F

from ogame_sim import (
    BASE_FEATURE_DIM,
    BUILDING_PRICES,
    FEATURE_DIM,
    MACRO_ACTION_DIM,
    SAVE_TARGET_BUCKETS,
    SIM_DT_H,
    SIM_SPEED,
    STRATEGY_DIM,
    TECH_NAMES,
    TECH_PRICES,
    TECH_SOFT_CAPS,
    UNIT_NAMES,
    UNIT_PRICES,
    SimPlanetState,
)


def _build_price_tables(device: torch.device) -> tuple[torch.Tensor, torch.Tensor, torch.Tensor, torch.Tensor]:
    bm = torch.zeros(MACRO_ACTION_DIM, dtype=torch.float32, device=device)
    bc = torch.zeros(MACRO_ACTION_DIM, dtype=torch.float32, device=device)
    bd = torch.zeros(MACRO_ACTION_DIM, dtype=torch.float32, device=device)
    bfac = torch.ones(MACRO_ACTION_DIM, dtype=torch.float32, device=device)

    for idx, (m, c, d, fac) in BUILDING_PRICES.items():
        bm[idx], bc[idx], bd[idx], bfac[idx] = m, c, d, fac
    for offset, tname in enumerate(TECH_NAMES):
        idx = 13 + offset
        m, c, d, fac = TECH_PRICES[tname]
        bm[idx], bc[idx], bd[idx], bfac[idx] = m, c, d, fac
    for offset, uname in enumerate(UNIT_NAMES):
        idx = 28 + offset
        m, c, d = UNIT_PRICES[uname]
        bm[idx], bc[idx], bd[idx], bfac[idx] = m, c, d, 1.0

    return bm, bc, bd, bfac


class TorchOGameVecEnv:
    """Batched PyTorch tensor OGame environment mirroring `SimPlanetState` 1:1."""

    def __init__(
        self,
        batch_size: int,
        device: torch.device,
        profile: torch.Tensor,
        sub_type: torch.Tensor,
        character_class: torch.Tensor,
        is_moon: torch.Tensor,
        max_temp: torch.Tensor,
        max_fields: torch.Tensor,
        planet_count: torch.Tensor,
        fleet_slots_used: torch.Tensor,
        exp_slots_used: torch.Tensor,
        building_queue_fill: torch.Tensor,
        unit_queue_fill: torch.Tensor,
        research_busy: torch.Tensor,
        incoming_threat: torch.Tensor,
        metal: torch.Tensor,
        crystal: torch.Tensor,
        deut: torch.Tensor,
        levels: torch.Tensor,
        techs: torch.Tensor,
        solar_satellites: torch.Tensor,
        crawlers: torch.Tensor,
        cargos: torch.Tensor,
        combat_ships: torch.Tensor,
        defenses: torch.Tensor,
        recyclers: torch.Tensor,
        probes: torch.Tensor,
        empire_avg_econ: torch.Tensor | None = None,
        heavy_combat_ratio: torch.Tensor | None = None,
        colony_warmup: torch.Tensor | None = None,
        build_busy_h: torch.Tensor | None = None,
        research_busy_h: torch.Tensor | None = None,
        account_points: torch.Tensor | None = None,
        overflow_waste_eq: torch.Tensor | None = None,
        raid_loot_eq: torch.Tensor | None = None,
        raid_loss_eq: torch.Tensor | None = None,
    ) -> None:
        self.batch_size = batch_size
        self.device = device
        self.profile = profile
        self.sub_type = sub_type
        self.character_class = character_class
        self.is_moon = is_moon
        self.max_temp = max_temp
        self.max_fields = max_fields
        self.planet_count = planet_count
        self.fleet_slots_used = fleet_slots_used
        self.exp_slots_used = exp_slots_used
        self.building_queue_fill = building_queue_fill
        self.unit_queue_fill = unit_queue_fill
        self.research_busy = research_busy
        self.incoming_threat = incoming_threat
        self.metal = metal
        self.crystal = crystal
        self.deut = deut
        self.levels = levels
        self.techs = techs
        self.solar_satellites = solar_satellites
        self.crawlers = crawlers
        self.cargos = cargos
        self.combat_ships = combat_ships
        self.defenses = defenses
        self.recyclers = recyclers
        self.probes = probes
        self.empire_avg_econ = (
            empire_avg_econ
            if empire_avg_econ is not None
            else torch.zeros(batch_size, dtype=torch.float32, device=device)
        )
        self.heavy_combat_ratio = (
            heavy_combat_ratio
            if heavy_combat_ratio is not None
            else torch.zeros(batch_size, dtype=torch.float32, device=device)
        )
        self.colony_warmup = (
            colony_warmup
            if colony_warmup is not None
            else torch.zeros(batch_size, dtype=torch.float32, device=device)
        )
        self.build_busy_h = (
            build_busy_h
            if build_busy_h is not None
            else (building_queue_fill.float() * 2.0)
        )
        self.research_busy_h = (
            research_busy_h
            if research_busy_h is not None
            else torch.where(research_busy, 2.0, 0.0)
        )
        self.account_points = (
            account_points
            if account_points is not None
            else torch.zeros(batch_size, dtype=torch.float32, device=device)
        )
        self.overflow_waste_eq = (
            overflow_waste_eq
            if overflow_waste_eq is not None
            else torch.zeros(batch_size, dtype=torch.float32, device=device)
        )
        self.raid_loot_eq = (
            raid_loot_eq
            if raid_loot_eq is not None
            else torch.zeros(batch_size, dtype=torch.float32, device=device)
        )
        self.raid_loss_eq = (
            raid_loss_eq
            if raid_loss_eq is not None
            else torch.zeros(batch_size, dtype=torch.float32, device=device)
        )

        self.bm, self.bc, self.bd, self.bfac = _build_price_tables(device)
        self._mine_indices = torch.tensor([0, 1, 2], dtype=torch.long, device=device)
        self._power_mask = torch.zeros(MACRO_ACTION_DIM, dtype=torch.bool, device=device)
        self._power_mask[3] = True
        self._power_mask[4] = True
        self._power_mask[39] = True
        self._high_roi_indices = torch.tensor([0, 1, 2, 13, 15], dtype=torch.long, device=device)
        self._save_target_indices = torch.tensor(list(SAVE_TARGET_BUCKETS), dtype=torch.long, device=device)
        self._tech_soft_caps = torch.tensor([TECH_SOFT_CAPS[t] for t in TECH_NAMES], dtype=torch.long, device=device)

        # Lookup unit categories
        self._unit_cargo = self._unit_mask(["small_cargo", "large_cargo"])
        self._unit_sat = self._unit_mask(["solar_satellite"])
        self._unit_rec = self._unit_mask(["recycler"])
        self._unit_probe = self._unit_mask(["espionage_probe"])
        self._unit_colony = self._unit_mask(["colony_ship"])
        self._unit_defense = self._unit_mask(
            ["rocket_launcher", "light_laser", "heavy_laser", "gauss_cannon", "plasma_turret"]
        )

    def _unit_mask(self, names: list[str]) -> torch.Tensor:
        m = torch.zeros(MACRO_ACTION_DIM, dtype=torch.bool, device=self.device)
        for n in names:
            m[28 + UNIT_NAMES.index(n)] = True
        return m

    @classmethod
    def from_sim_states(cls, states: list[SimPlanetState], device: torch.device) -> TorchOGameVecEnv:
        n = len(states)
        levels = torch.tensor([s.levels for s in states], dtype=torch.long, device=device)
        techs = torch.tensor(
            [[s.tech(tname) for tname in TECH_NAMES] for s in states],
            dtype=torch.long,
            device=device,
        )
        return cls(
            batch_size=n,
            device=device,
            profile=torch.tensor([s.profile for s in states], dtype=torch.long, device=device),
            sub_type=torch.tensor([s.sub_type for s in states], dtype=torch.long, device=device),
            character_class=torch.tensor([s.character_class for s in states], dtype=torch.long, device=device),
            is_moon=torch.tensor([s.is_moon for s in states], dtype=torch.bool, device=device),
            max_temp=torch.tensor([s.max_temp for s in states], dtype=torch.float32, device=device),
            max_fields=torch.tensor([s.max_fields for s in states], dtype=torch.long, device=device),
            planet_count=torch.tensor([s.planet_count for s in states], dtype=torch.long, device=device),
            fleet_slots_used=torch.tensor([s.fleet_slots_used for s in states], dtype=torch.float32, device=device),
            exp_slots_used=torch.tensor([s.exp_slots_used for s in states], dtype=torch.float32, device=device),
            building_queue_fill=torch.tensor([s.building_queue_fill for s in states], dtype=torch.long, device=device),
            unit_queue_fill=torch.tensor([s.unit_queue_fill for s in states], dtype=torch.long, device=device),
            research_busy=torch.tensor([s.research_busy for s in states], dtype=torch.bool, device=device),
            incoming_threat=torch.tensor([s.incoming_threat for s in states], dtype=torch.bool, device=device),
            metal=torch.tensor([s.metal for s in states], dtype=torch.float32, device=device),
            crystal=torch.tensor([s.crystal for s in states], dtype=torch.float32, device=device),
            deut=torch.tensor([s.deut for s in states], dtype=torch.float32, device=device),
            levels=levels,
            techs=techs,
            solar_satellites=torch.tensor([s.solar_satellites for s in states], dtype=torch.long, device=device),
            crawlers=torch.tensor([s.crawlers for s in states], dtype=torch.long, device=device),
            cargos=torch.tensor([s.cargos for s in states], dtype=torch.long, device=device),
            combat_ships=torch.tensor([s.combat_ships for s in states], dtype=torch.long, device=device),
            defenses=torch.tensor([s.defenses for s in states], dtype=torch.long, device=device),
            recyclers=torch.tensor([s.recyclers for s in states], dtype=torch.long, device=device),
            probes=torch.tensor([s.probes for s in states], dtype=torch.long, device=device),
            empire_avg_econ=torch.tensor([s.empire_avg_econ for s in states], dtype=torch.float32, device=device),
            heavy_combat_ratio=torch.tensor([s.heavy_combat_ratio for s in states], dtype=torch.float32, device=device),
            colony_warmup=torch.tensor([s.colony_warmup for s in states], dtype=torch.float32, device=device),
            build_busy_h=torch.tensor([s.build_busy_h for s in states], dtype=torch.float32, device=device),
            research_busy_h=torch.tensor([s.research_busy_h for s in states], dtype=torch.float32, device=device),
            account_points=torch.tensor([s.account_points for s in states], dtype=torch.float32, device=device),
            overflow_waste_eq=torch.tensor([s.overflow_waste_eq for s in states], dtype=torch.float32, device=device),
            raid_loot_eq=torch.tensor([s.raid_loot_eq for s in states], dtype=torch.float32, device=device),
            raid_loss_eq=torch.tensor([s.raid_loss_eq for s in states], dtype=torch.float32, device=device),
        )

    def repeat_interleave(self, k: int) -> TorchOGameVecEnv:
        """Clone each world tensor `k` times along dim=0 for parallel lookahead branching."""
        if k < 1:
            raise ValueError(f"k must be >= 1, got {k}")
        return TorchOGameVecEnv(
            batch_size=self.batch_size * k,
            device=self.device,
            profile=self.profile.repeat_interleave(k, dim=0),
            sub_type=self.sub_type.repeat_interleave(k, dim=0),
            character_class=self.character_class.repeat_interleave(k, dim=0),
            is_moon=self.is_moon.repeat_interleave(k, dim=0),
            max_temp=self.max_temp.repeat_interleave(k, dim=0),
            max_fields=self.max_fields.repeat_interleave(k, dim=0),
            planet_count=self.planet_count.repeat_interleave(k, dim=0),
            fleet_slots_used=self.fleet_slots_used.repeat_interleave(k, dim=0),
            exp_slots_used=self.exp_slots_used.repeat_interleave(k, dim=0),
            building_queue_fill=self.building_queue_fill.repeat_interleave(k, dim=0),
            unit_queue_fill=self.unit_queue_fill.repeat_interleave(k, dim=0),
            research_busy=self.research_busy.repeat_interleave(k, dim=0),
            incoming_threat=self.incoming_threat.repeat_interleave(k, dim=0),
            metal=self.metal.repeat_interleave(k, dim=0),
            crystal=self.crystal.repeat_interleave(k, dim=0),
            deut=self.deut.repeat_interleave(k, dim=0),
            levels=self.levels.repeat_interleave(k, dim=0),
            techs=self.techs.repeat_interleave(k, dim=0),
            solar_satellites=self.solar_satellites.repeat_interleave(k, dim=0),
            crawlers=self.crawlers.repeat_interleave(k, dim=0),
            cargos=self.cargos.repeat_interleave(k, dim=0),
            combat_ships=self.combat_ships.repeat_interleave(k, dim=0),
            defenses=self.defenses.repeat_interleave(k, dim=0),
            recyclers=self.recyclers.repeat_interleave(k, dim=0),
            probes=self.probes.repeat_interleave(k, dim=0),
            empire_avg_econ=self.empire_avg_econ.repeat_interleave(k, dim=0),
            heavy_combat_ratio=self.heavy_combat_ratio.repeat_interleave(k, dim=0),
            colony_warmup=self.colony_warmup.repeat_interleave(k, dim=0),
            build_busy_h=self.build_busy_h.repeat_interleave(k, dim=0),
            research_busy_h=self.research_busy_h.repeat_interleave(k, dim=0),
            account_points=self.account_points.repeat_interleave(k, dim=0),
            overflow_waste_eq=self.overflow_waste_eq.repeat_interleave(k, dim=0),
            raid_loot_eq=self.raid_loot_eq.repeat_interleave(k, dim=0),
            raid_loss_eq=self.raid_loss_eq.repeat_interleave(k, dim=0),
        )

    @classmethod
    def random_curriculum(
        cls,
        batch_size: int,
        device: torch.device,
        generator: torch.Generator | None = None,
    ) -> TorchOGameVecEnv:
        """Sample diverse empire/planet curriculum across fresh, early, mid, and late tiers directly on device."""
        b = batch_size
        kw = {"device": device, "generator": generator}
        tier_draw = torch.rand(b, **kw)
        tier = torch.where(
            tier_draw < 0.25,
            0,
            torch.where(tier_draw < 0.50, 1, torch.where(tier_draw < 0.75, 2, 3)),
        )  # balanced 25% per tier (fresh, early, mid, late/tight-fields matching Gate)

        profile = torch.randint(0, 3, (b,), **kw)
        sub_type = torch.randint(0, 3, (b,), **kw)
        character_class = torch.randint(0, 4, (b,), **kw)
        is_moon = (tier >= 2) & (torch.rand(b, **kw) < 0.05)
        max_temp = torch.randint(-80, 121, (b,), **kw).float()
        max_fields = torch.randint(150, 260, (b,), **kw)

        levels = torch.zeros((b, 13), dtype=torch.long, device=device)
        r0 = torch.rand(b, **kw)
        r1 = torch.rand(b, **kw)
        r2 = torch.rand(b, **kw)
        # Scale mines smoothly inside each tier's floor..cap range (matching live & Gate progression)
        tier_floor = torch.where(tier == 0, 0, torch.where(tier == 1, 8, torch.where(tier == 2, 20, 28)))
        tier_cap = torch.where(tier == 0, 9, torch.where(tier == 1, 21, torch.where(tier == 2, 32, 36)))
        span = (tier_cap - tier_floor).clamp(min=1).float()
        levels[:, 0] = (tier_floor + (r0 * span).long()).clamp(min=0)
        levels[:, 1] = ((tier_floor.float() * 0.85).long() + (r1 * span * 0.9).long()).clamp(min=0)
        levels[:, 2] = ((tier_floor.float() * 0.70).long() + (r2 * span * 0.8).long()).clamp(min=0)

        # Correlate solar & fusion power with mines so ~80% start energy-healthy and ~20% test recovery
        sol_offset = torch.randint(-1, 5, (b,), **kw)
        sol_correlated = (levels[:, 0] + sol_offset).clamp(min=1, max=35)
        # On tier 3, half the planets test the mid-solar + high-fusion transition strategy
        fusion_transition = (tier == 3) & (torch.rand(b, **kw) < 0.50)
        sol_fusion_mode = torch.randint(18, 26, (b,), **kw)
        levels[:, 3] = torch.where(fusion_transition, sol_fusion_mode, sol_correlated)
        # Inject controlled ~15% energy deficit across all tiers + occasional 0-solar starters for safety learning
        energy_stress = torch.rand(b, **kw) < 0.14
        levels[:, 3] = torch.where(energy_stress, (levels[:, 3] - torch.randint(3, 7, (b,), **kw)).clamp(min=1), levels[:, 3])
        zero_solar = (tier == 0) & (torch.rand(b, **kw) < 0.15)
        levels[:, 3] = torch.where(zero_solar, 0, levels[:, 3])
        levels[:, 4] = torch.where(
            tier == 3,
            torch.randint(12, 19, (b,), **kw),
            torch.where(
                tier == 2,
                torch.randint(7, 16, (b,), **kw),
                torch.where(tier == 1, torch.randint(0, 7, (b,), **kw), 0),
            ),
        )
        for st_col in (5, 6, 7):
            levels[:, st_col] = torch.where(
                tier == 3,
                torch.randint(8, 15, (b,), **kw),
                torch.where(
                    tier == 2,
                    torch.randint(6, 13, (b,), **kw),
                    torch.where(tier == 1, torch.randint(2, 7, (b,), **kw), torch.randint(0, 3, (b,), **kw)),
                ),
            )
        fac_floor = torch.where(tier == 0, 0, torch.where(tier == 1, 4, torch.where(tier == 2, 8, 10)))
        fac_cap = torch.where(tier == 0, 5, torch.where(tier == 1, 11, torch.where(tier == 2, 14, 16)))
        fac_span = (fac_cap - fac_floor).clamp(min=1).float()
        for fac_col in (8, 9, 10):
            levels[:, fac_col] = fac_floor + (torch.rand(b, **kw) * fac_span).long()
        levels[:, 8] = torch.where(tier >= 2, levels[:, 8].clamp(min=10), levels[:, 8])
        levels[:, 11] = torch.where(tier == 3, torch.randint(3, 7, (b,), **kw), torch.where(tier == 2, torch.randint(1, 5, (b,), **kw), torch.where(tier == 1, torch.randint(0, 3, (b,), **kw), 0)))
        levels[:, 12] = torch.where((tier == 3) & (~is_moon), torch.randint(1, 5, (b,), **kw), torch.where((tier == 2) & (~is_moon), torch.randint(0, 4, (b,), **kw), 0))

        techs = torch.zeros((b, len(TECH_NAMES)), dtype=torch.long, device=device)
        tech_floor = torch.where(tier == 0, 0, torch.where(tier == 1, 2, torch.where(tier == 2, 7, 11)))
        tech_cap = torch.where(tier == 0, 5, torch.where(tier == 1, 10, torch.where(tier == 2, 16, 21)))
        tech_span = (tech_cap - tech_floor).clamp(min=1).float()
        for t_idx in range(len(TECH_NAMES)):
            techs[:, t_idx] = tech_floor + (torch.rand(b, **kw) * tech_span).long()
        # Ensure late-game tight planets commonly meet terraformer & nano tech prerequisites (energy>=12, comp>=10)
        techs[:, 1] = torch.where(tier == 3, techs[:, 1].clamp(min=13), techs[:, 1])
        techs[:, 3] = torch.where(tier == 3, techs[:, 3].clamp(min=12), techs[:, 3])
        techs[:, 14] = torch.where(tier == 3, torch.randint(3, 8, (b,), **kw), torch.where(tier == 2, torch.randint(1, 5, (b,), **kw), 0))

        bqueue_fill = torch.where(torch.rand(b, **kw) < 0.70, 0, torch.randint(1, 3, (b,), **kw))
        used_base = levels[:, :12].sum(dim=1) + bqueue_fill
        tight_late = (~is_moon) & (
            ((tier == 3) & (torch.rand(b, **kw) < 0.80))
            | ((tier == 2) & (torch.rand(b, **kw) < 0.45))
        )
        tight_fields = used_base + torch.randint(1, 6, (b,), **kw)
        normal_fields = torch.maximum(max_fields, used_base + torch.randint(10, 45, (b,), **kw))
        max_fields = torch.where(tight_late, tight_fields, normal_fields)

        # Resource distributions proportional to tier (mix saving states + high-fill late states matching Gate)
        res_scale = torch.where(
            tier == 0,
            18000.0,
            torch.where(
                tier == 1,
                160000.0,
                torch.where(tier == 2, 800000.0, 8000000.0),
            ),
        )
        m_cap_cur = (5000.0 * torch.floor(2.5 * torch.exp(20.0 * levels[:, 5].float() / 33.0))).clamp(min=10000.0)
        c_cap_cur = (5000.0 * torch.floor(2.5 * torch.exp(20.0 * levels[:, 6].float() / 33.0))).clamp(min=10000.0)
        d_cap_cur = (5000.0 * torch.floor(2.5 * torch.exp(20.0 * levels[:, 7].float() / 33.0))).clamp(min=10000.0)
        rich_late = (tier >= 2) & (torch.rand(b, **kw) < 0.75)
        fill_r = 0.45 + torch.rand(b, **kw) * 0.50
        metal = torch.where(rich_late, m_cap_cur * fill_r, (0.1 + torch.rand(b, **kw) * 1.4) * res_scale)
        crystal = torch.where(rich_late, c_cap_cur * fill_r * 0.85, (0.1 + torch.rand(b, **kw) * 1.1) * (res_scale * 0.55))
        deut = torch.where(rich_late, d_cap_cur * fill_r * 0.70, (0.05 + torch.rand(b, **kw) * 0.9) * (res_scale * 0.28))

        astro = techs[:, 0]
        max_pl = 1 + torch.div(astro + 1, 2, rounding_mode="floor")
        planet_count = (torch.rand(b, **kw) * max_pl.float()).long().clamp(min=1)

        return cls(
            batch_size=b,
            device=device,
            profile=profile,
            sub_type=sub_type,
            character_class=character_class,
            is_moon=is_moon,
            max_temp=max_temp,
            max_fields=max_fields,
            planet_count=planet_count,
            fleet_slots_used=torch.randint(0, 5, (b,), **kw).float(),
            exp_slots_used=torch.randint(0, 3, (b,), **kw).float(),
            building_queue_fill=bqueue_fill,
            unit_queue_fill=torch.where(torch.rand(b, **kw) < 0.70, 0, torch.randint(1, 3, (b,), **kw)),
            research_busy=torch.rand(b, **kw) < 0.20,
            incoming_threat=torch.rand(b, **kw) < 0.08,
            metal=metal,
            crystal=crystal,
            deut=deut,
            levels=levels,
            techs=techs,
            solar_satellites=torch.where(tier == 3, torch.randint(150, 450, (b,), **kw), torch.where(tier == 2, torch.randint(80, 300, (b,), **kw), torch.where(tier == 1, torch.randint(0, 45, (b,), **kw), 0))),
            crawlers=torch.where(tier >= 2, torch.randint(0, 120, (b,), **kw), 0),
            cargos=torch.where(tier == 3, torch.randint(50, 15000, (b,), **kw), torch.where(tier >= 1, torch.randint(0, 250, (b,), **kw), torch.randint(0, 5, (b,), **kw))),
            combat_ships=torch.where(tier == 3, torch.randint(40, 6000, (b,), **kw), torch.where(tier >= 1, torch.randint(0, 220, (b,), **kw), torch.randint(0, 6, (b,), **kw))),
            defenses=torch.where(tier == 3, torch.randint(50, 2500, (b,), **kw), torch.where(tier >= 1, torch.randint(0, 240, (b,), **kw), torch.randint(0, 10, (b,), **kw))),
            recyclers=torch.where(tier >= 1, torch.randint(0, 150, (b,), **kw), 0),
            probes=torch.randint(0, 60, (b,), **kw),
            empire_avg_econ=((levels[:, 0] + levels[:, 1] + levels[:, 2]).float() / 3.0) * (0.65 + torch.rand(b, **kw) * 0.85),
            heavy_combat_ratio=torch.where(tier >= 2, torch.rand(b, **kw) * 0.8, 0.0),
            colony_warmup=torch.where(planet_count > 1, torch.rand(b, **kw) * 1.2, 0.0),
        )

    def storage_cap(self, lvl: torch.Tensor) -> torch.Tensor:
        return 5000.0 * torch.floor(2.5 * torch.exp((20.0 * lvl.float()) / 33.0))

    def sat_energy_each(self) -> torch.Tensor:
        return torch.floor((self.max_temp + 140.0) / 6.0).clamp(min=1.0)

    def _energy_and_mine_pows(self) -> tuple[torch.Tensor, torch.Tensor, torch.Tensor, torch.Tensor, torch.Tensor, torch.Tensor, torch.Tensor, torch.Tensor, torch.Tensor]:
        m = self.levels[:, 0].float()
        c = self.levels[:, 1].float()
        d = self.levels[:, 2].float()
        m_pow = m * (1.1 ** m)
        c_pow = c * (1.1 ** c)
        d_pow = d * (1.1 ** d)

        s = self.levels[:, 3].float()
        f = self.levels[:, 4].float()
        e_tech = self.techs[:, 1].float()  # energy_technology
        solar = 20.0 * s * (1.1 ** s)
        fusion = torch.where(f > 0, 30.0 * f * ((1.05 + 0.01 * e_tech) ** f), 0.0)
        sats = self.solar_satellites.float() * self.sat_energy_each()
        e_max = solar + fusion + sats
        e_used = 10.0 * m_pow + 10.0 * c_pow + 20.0 * d_pow
        eb = e_max - e_used
        return e_max, e_used, eb, m_pow, c_pow, d_pow, m, c, d

    def energy_max(self) -> torch.Tensor:
        s = self.levels[:, 3].float()
        f = self.levels[:, 4].float()
        e_tech = self.techs[:, 1].float()  # energy_technology
        solar = 20.0 * s * (1.1 ** s)
        fusion = torch.where(f > 0, 30.0 * f * ((1.05 + 0.01 * e_tech) ** f), 0.0)
        sats = self.solar_satellites.float() * self.sat_energy_each()
        return solar + fusion + sats

    def energy_used(self) -> torch.Tensor:
        m = self.levels[:, 0].float()
        c = self.levels[:, 1].float()
        d = self.levels[:, 2].float()
        return 10.0 * m * (1.1 ** m) + 10.0 * c * (1.1 ** c) + 20.0 * d * (1.1 ** d)

    def energy_balance(self) -> torch.Tensor:
        _, _, eb, _, _, _, _, _, _ = self._energy_and_mine_pows()
        return eb

    def max_planets(self) -> torch.Tensor:
        return 1 + torch.div(self.techs[:, 0] + 1, 2, rounding_mode="floor")

    def fleet_slots_max(self) -> torch.Tensor:
        bonus = torch.where(self.character_class == 2, 2, 0)
        return (1 + self.techs[:, 3] + bonus).float()  # computer_technology=3

    def exp_slots_max(self) -> torch.Tensor:
        astro = self.techs[:, 0]
        base = torch.where(astro >= 1, torch.floor(torch.sqrt(astro.float())), 0.0)
        bonus = torch.where((self.character_class == 3) & (astro >= 1), 2.0, 0.0)
        return base + bonus

    def _hourly_prod_from_energy(
        self,
        e_max: torch.Tensor,
        e_used: torch.Tensor,
        eb: torch.Tensor,
        m_pow: torch.Tensor,
        c_pow: torch.Tensor,
        d_pow: torch.Tensor,
        speed: float = SIM_SPEED,
    ) -> tuple[torch.Tensor, torch.Tensor, torch.Tensor]:
        factor = torch.where(eb >= 0.0, 1.0, (e_max / e_used.clamp(min=1.0)).clamp(min=0.1))
        plasma = self.techs[:, 2].float()
        collector_mult = torch.where(self.character_class == 1, 1.25, 1.0)
        eff_colonies = ((self.planet_count - 1).clamp(min=0).float() - self.colony_warmup.clamp(min=0.0)).clamp(min=0.0, max=12.0)
        colony_mult = 1.0 + 0.55 * eff_colonies
        deut_temp = (1.36 - 0.004 * (self.max_temp - 20.0)).clamp(0.2, 1.5)
        f = self.levels[:, 4].float()
        fusion_deut = torch.where(f > 0.0, 10.0 * f * (1.1 ** f) * speed, 0.0)
        pm = (30.0 * m_pow * factor * (1.0 + 0.01 * plasma) * collector_mult + 30.0) * speed * colony_mult
        pc = (20.0 * c_pow * factor * (1.0 + 0.0066 * plasma) * collector_mult + 15.0) * speed * colony_mult
        pd_gross = (10.0 * d_pow * factor * (1.0 + 0.0033 * plasma) * collector_mult * deut_temp) * speed
        pd = (pd_gross - fusion_deut).clamp(min=0.0) * colony_mult
        non_moon = (~self.is_moon).float()
        return pm * non_moon, pc * non_moon, pd * non_moon

    def hourly_prod(self, speed: float = SIM_SPEED) -> tuple[torch.Tensor, torch.Tensor, torch.Tensor]:
        e_max, e_used, eb, m_pow, c_pow, d_pow, _, _, _ = self._energy_and_mine_pows()
        return self._hourly_prod_from_energy(e_max, e_used, eb, m_pow, c_pow, d_pow, speed=speed)

    def used_fields(self) -> torch.Tensor:
        return self.levels[:, :12].sum(dim=1)

    def all_action_costs(self) -> tuple[torch.Tensor, torch.Tensor, torch.Tensor]:
        exps_28 = torch.cat([self.levels.clamp(min=0, max=50).float(), self.techs.clamp(min=0, max=30).float()], dim=1)
        mult_28 = self.bfac[:28].unsqueeze(0) ** exps_28
        b = self.batch_size
        cm = torch.cat([self.bm[:28].unsqueeze(0) * mult_28, self.bm[28:].unsqueeze(0).expand(b, -1)], dim=1)
        cc = torch.cat([self.bc[:28].unsqueeze(0) * mult_28, self.bc[28:].unsqueeze(0).expand(b, -1)], dim=1)
        cd = torch.cat([self.bd[:28].unsqueeze(0) * mult_28, self.bd[28:].unsqueeze(0).expand(b, -1)], dim=1)
        return cm, cc, cd

    def _raw_valid_mask_and_req(
        self,
        eb: torch.Tensor | None = None,
        used: torch.Tensor | None = None,
        m_cap: torch.Tensor | None = None,
        c_cap: torch.Tensor | None = None,
        d_cap: torch.Tensor | None = None,
        max_pl: torch.Tensor | None = None,
        cm: torch.Tensor | None = None,
        cc: torch.Tensor | None = None,
        cd: torch.Tensor | None = None,
    ) -> tuple[torch.Tensor, torch.Tensor, torch.Tensor, torch.Tensor, torch.Tensor]:
        b = self.batch_size
        req = torch.zeros((b, MACRO_ACTION_DIM), dtype=torch.bool, device=self.device)

        if eb is None:
            eb = self.energy_balance()
        if used is None:
            used = self.used_fields()
        used_with_q = used + self.building_queue_fill
        free_fields = self.max_fields - used
        remaining_fields = self.max_fields - used_with_q
        # Reserve 1 planet field on non-moons so terraformer remains buildable before saturation
        fields_ok = used_with_q < (self.max_fields - (~self.is_moon).long())
        tf_fields_ok = used_with_q < self.max_fields
        bqueue_ok = self.building_queue_fill < 2

        if m_cap is None or c_cap is None or d_cap is None:
            caps = self.storage_cap(self.levels[:, 5:8]).clamp(min=10000.0)
            m_cap, c_cap, d_cap = caps[:, 0], caps[:, 1], caps[:, 2]
        if max_pl is None:
            max_pl = self.max_planets()

        # Named aliases for readable 1:1 prerequisite rules
        d_mine = self.levels[:, 2]
        sol = self.levels[:, 3]
        fus = self.levels[:, 4]
        rob = self.levels[:, 8]
        sy = self.levels[:, 9]
        lab = self.levels[:, 10]
        nan = self.levels[:, 11]
        econ_lvl = (self.levels[:, 0] + self.levels[:, 1] + self.levels[:, 2]).float() / 3.0

        astro = self.techs[:, 0]
        e_tech = self.techs[:, 1]
        plasma = self.techs[:, 2]
        comp = self.techs[:, 3]
        esp = self.techs[:, 4]
        weap = self.techs[:, 5]
        shld = self.techs[:, 6]
        arm = self.techs[:, 7]
        comb = self.techs[:, 8]
        imp = self.techs[:, 9]
        hyp_d = self.techs[:, 10]
        laser = self.techs[:, 11]
        ion = self.techs[:, 12]
        hyp_t = self.techs[:, 13]

        non_moon = ~self.is_moon

        # 0..12 Buildings (1:1 PHP parity caps & fusion/terraformer/storage guards)
        for bi in (0, 1, 2, 10):
            req[:, bi] = non_moon & fields_ok & bqueue_ok
        # Solar plant blocked when energy>=0, fusion>=8, and (energy>=100 or remaining_fields<=5)
        solar_blocked = (eb >= 0.0) & (fus >= 8) & ((eb >= 100.0) | (remaining_fields <= 5))
        req[:, 3] = non_moon & fields_ok & bqueue_ok & (~solar_blocked)
        req[:, 4] = non_moon & fields_ok & bqueue_ok & (d_mine >= 5) & (e_tech >= 3)

        storage_cap_lvl = torch.where(econ_lvl >= 26.0, 15, torch.where(econ_lvl >= 18.0, 13, 11))
        for st_idx, res_vec, cap_vec in ((5, self.metal, m_cap), (6, self.crystal, c_cap), (7, self.deut, d_cap)):
            st_lvl = self.levels[:, st_idx]
            st_ratio = res_vec / cap_vec
            st_ok = (
                (st_lvl < storage_cap_lvl)
                & (~((st_lvl >= 1) & (st_ratio < 0.72)))
                & (~(non_moon & (remaining_fields <= 3) & (st_lvl >= 10) & (st_ratio < 0.92)))
            )
            req[:, st_idx] = non_moon & fields_ok & bqueue_ok & st_ok

        req[:, 8] = fields_ok & bqueue_ok
        req[:, 9] = fields_ok & bqueue_ok
        req[:, 11] = non_moon & fields_ok & bqueue_ok & (rob >= 10) & (comp >= 10)
        req[:, 12] = non_moon & tf_fields_ok & bqueue_ok & (free_fields <= 10) & (nan >= 1) & (e_tech >= 12) & (eb >= 0.0)

        # Mine positive-energy + incremental-delta-energy guard
        has_power = (sol > 0) | (fus > 0)
        base_mine_ok = (eb > 0.0) & has_power
        for mi in (0, 1, 2):
            factor = 20.0 if mi == 2 else 10.0
            cur = self.levels[:, mi].float()
            nxt = cur + 1.0
            cur_c = torch.where(cur > 0.0, torch.ceil(factor * cur * (1.1 ** cur)), torch.zeros_like(cur))
            nxt_c = torch.ceil(factor * nxt * (1.1 ** nxt))
            delta_e = (nxt_c - cur_c).clamp(min=1.0)
            req[:, mi] = req[:, mi] & base_mine_ok & (eb >= delta_e)

        # 13..27 Researches
        res_ok = non_moon & (~self.research_busy) & (lab >= 1)
        req[:, 13] = res_ok & (lab >= 3) & (esp >= 4) & (imp >= 3)
        req[:, 14] = res_ok
        req[:, 15] = res_ok & (lab >= 4) & (e_tech >= 8) & (laser >= 10) & (ion >= 5)
        req[:, 16] = res_ok
        req[:, 17] = res_ok & (lab >= 3)
        req[:, 18] = res_ok & (lab >= 4)
        req[:, 19] = res_ok & (lab >= 6) & (e_tech >= 3)
        req[:, 20] = res_ok & (lab >= 2)
        req[:, 21] = res_ok & (e_tech >= 1)
        req[:, 22] = res_ok & (lab >= 2) & (e_tech >= 1)
        req[:, 23] = res_ok & (lab >= 7) & (hyp_t >= 3)
        req[:, 24] = res_ok & (e_tech >= 2)
        req[:, 25] = res_ok & (lab >= 4) & (laser >= 5) & (e_tech >= 4)
        req[:, 26] = res_ok & (lab >= 7) & (e_tech >= 5) & (shld >= 5)
        req[:, 27] = res_ok & (lab >= 10) & (comp >= 8) & (hyp_t >= 8)

        # 28..46 Units & Defenses (1:1 PHP parity energy & cap guards)
        target_combat, target_def = self.target_military_caps(econ_lvl=econ_lvl)
        u_ok = (sy >= 1) & (self.unit_queue_fill < 3)
        u_non_sat_ok = u_ok & (eb >= 0.0)
        prof_cargo_cap = torch.where(self.profile == 0, 4000, torch.where(self.profile == 1, 8000, 5000))
        cargo_cap = torch.minimum(
            prof_cargo_cap,
            torch.round(30.0 * (1.18 ** econ_lvl.clamp(max=28.0))).long().clamp(min=120),
        )
        sc_cap = torch.minimum(torch.full_like(cargo_cap, 600), torch.ceil(cargo_cap.float() / 4.0).long())
        sc_ok = (self.cargos < cargo_cap) & (~((econ_lvl >= 12.0) & (self.cargos >= sc_cap)))
        lc_ok = self.cargos < cargo_cap
        probe_cap = torch.where(self.profile == 1, 120, 75)
        rec_cap = (torch.ceil(self.combat_ships.float() * 0.25).long() + 40).clamp(min=30, max=2500)
        comb_cap_ok = self.combat_ships < target_combat
        def_cap_ok = self.defenses < target_def

        req[:, 28] = u_non_sat_ok & (sy >= 2) & (comb >= 2) & sc_ok
        req[:, 29] = u_non_sat_ok & (sy >= 4) & (comb >= 6) & lc_ok
        req[:, 30] = u_non_sat_ok & (comb >= 1) & comb_cap_ok
        req[:, 31] = u_non_sat_ok & (sy >= 3) & (arm >= 2) & (imp >= 2) & comb_cap_ok
        req[:, 32] = u_non_sat_ok & (sy >= 5) & (imp >= 4) & (ion >= 2) & comb_cap_ok
        req[:, 33] = u_non_sat_ok & (sy >= 7) & (hyp_d >= 4) & comb_cap_ok
        req[:, 34] = u_non_sat_ok & (sy >= 8) & (hyp_t >= 5) & (hyp_d >= 5) & (laser >= 12) & comb_cap_ok
        req[:, 35] = u_non_sat_ok & (sy >= 9) & (hyp_d >= 6) & (hyp_t >= 5) & comb_cap_ok
        req[:, 36] = u_non_sat_ok & (sy >= 8) & (imp >= 6) & (plasma >= 5) & comb_cap_ok
        req[:, 37] = u_non_sat_ok & (sy >= 4) & (comb >= 6) & (shld >= 2) & (self.recyclers < rec_cap)
        req[:, 38] = u_non_sat_ok & (sy >= 3) & (comb >= 3) & (esp >= 2) & (self.probes < probe_cap)
        req[:, 39] = u_ok & non_moon & (eb < 50.0)
        req[:, 40] = u_non_sat_ok & (sy >= 5) & (hyp_d >= 2) & (self.character_class == 3) & comb_cap_ok
        req[:, 41] = u_non_sat_ok & def_cap_ok
        req[:, 42] = u_non_sat_ok & (sy >= 2) & (e_tech >= 1) & (laser >= 3) & def_cap_ok
        req[:, 43] = u_non_sat_ok & (sy >= 4) & (e_tech >= 3) & (laser >= 6) & def_cap_ok
        req[:, 44] = u_non_sat_ok & (sy >= 6) & (e_tech >= 6) & (weap >= 3) & (shld >= 1) & def_cap_ok
        req[:, 45] = u_non_sat_ok & (sy >= 8) & (plasma >= 7) & def_cap_ok
        req[:, 46] = u_non_sat_ok & (sy >= 4) & (imp >= 3) & (self.planet_count < max_pl)

        # 47: save_resources
        max_sr = torch.maximum(
            self.metal / m_cap,
            torch.maximum(self.crystal / c_cap, self.deut / d_cap),
        )
        req[:, 47] = (eb >= 0.0) & (max_sr < 0.88)

        # Affordability mask
        if cm is None or cc is None or cd is None:
            cm, cc, cd = self.all_action_costs()
        afford = (
            (self.metal.unsqueeze(1) >= cm)
            & (self.crystal.unsqueeze(1) >= cc)
            & (self.deut.unsqueeze(1) >= cd)
        )
        return req & afford, req, cm, cc, cd

    def _compute_action_signals(
        self,
        raw_mask: torch.Tensor,
        req_mask: torch.Tensor,
        cm: torch.Tensor,
        cc: torch.Tensor,
        cd: torch.Tensor,
        m_cap: torch.Tensor,
        c_cap: torch.Tensor,
        d_cap: torch.Tensor,
    ) -> tuple[torch.Tensor, torch.Tensor, torch.Tensor]:
        """Compute exact 48D valid_mask (bool), legal_f (float), and action_readiness (float)."""
        valid_mask = raw_mask.clone()
        none_valid = ~valid_mask.any(dim=1)
        valid_mask[none_valid, 47] = True

        m_u = self.metal.unsqueeze(1)
        c_u = self.crystal.unsqueeze(1)
        d_u = self.deut.unsqueeze(1)
        rm = torch.where(cm > 0.0, m_u / cm.clamp(min=1e-6), torch.ones_like(cm))
        rc = torch.where(cc > 0.0, c_u / cc.clamp(min=1e-6), torch.ones_like(cc))
        rd = torch.where(cd > 0.0, d_u / cd.clamp(min=1e-6), torch.ones_like(cd))
        min_r = torch.minimum(rm, torch.minimum(rc, rd)).clamp(0.0, 1.0)

        exceeds_cap = (cm > m_cap.unsqueeze(1)) | (cc > c_cap.unsqueeze(1)) | (cd > d_cap.unsqueeze(1))
        readiness = torch.where(
            valid_mask,
            torch.ones_like(min_r),
            torch.where(
                req_mask,
                torch.where(exceeds_cap, torch.full_like(min_r, 0.05), min_r),
                torch.zeros_like(min_r),
            ),
        )
        # Action 47 readiness = best progress toward an unaffordable high-ROI target in [0.25, 1.0)
        save_cand_r = readiness[:, self._save_target_indices]
        save_prog = torch.where((save_cand_r >= 0.25) & (save_cand_r < 1.0), save_cand_r, torch.zeros_like(save_cand_r))
        readiness[:, 47] = save_prog.max(dim=1).values
        return valid_mask, valid_mask.float(), readiness

    def _raw_valid_mask(self) -> torch.Tensor:
        return self._raw_valid_mask_and_req()[0]

    def valid_action_mask(self) -> torch.Tensor:
        mask = self._raw_valid_mask()
        none_valid = ~mask.any(dim=1)
        mask[none_valid, 47] = True
        return mask

    def _build_features(
        self,
        m_cap: torch.Tensor,
        c_cap: torch.Tensor,
        d_cap: torch.Tensor,
        pm: torch.Tensor,
        pc: torch.Tensor,
        pd: torch.Tensor,
        e_max: torch.Tensor,
        e_used: torch.Tensor,
        eb: torch.Tensor,
        used_f: torch.Tensor,
        max_pl: torch.Tensor,
        fleet_max: torch.Tensor,
        exp_max: torch.Tensor,
    ) -> torch.Tensor:
        total_res = (self.metal + self.crystal + self.deut).clamp(min=10000.0)
        drive_sum = (self.techs[:, 8] + self.techs[:, 9] + self.techs[:, 10]).float()
        combat_sum = (self.techs[:, 5] + self.techs[:, 6] + self.techs[:, 7]).float()
        planet_econ = (self.levels[:, 0] + self.levels[:, 1] + self.levels[:, 2]).float() / 3.0
        emp_econ = torch.where(self.empire_avg_econ > 0.0, self.empire_avg_econ, planet_econ).clamp(min=1.0)
        zeros_col = torch.zeros(self.batch_size, dtype=torch.float32, device=self.device)

        return torch.stack(
            [
                (torch.log1p(self.metal.clamp(min=0.0)) / 20.0).clamp(0.0, 1.5),
                (torch.log1p(self.crystal.clamp(min=0.0)) / 20.0).clamp(0.0, 1.5),
                (torch.log1p(self.deut.clamp(min=0.0)) / 20.0).clamp(0.0, 1.5),
                (self.metal / m_cap).clamp(0.0, 2.0),
                (self.crystal / c_cap).clamp(0.0, 2.0),
                (self.deut / d_cap).clamp(0.0, 2.0),
                (eb / 5000.0).clamp(-1.0, 1.0),
                (used_f.float() / self.max_fields.clamp(min=1).float()).clamp(0.0, 1.5),
                (self.levels[:, 0].float() / 50.0).clamp(0.0, 1.5),
                (self.levels[:, 1].float() / 50.0).clamp(0.0, 1.5),
                (self.levels[:, 2].float() / 50.0).clamp(0.0, 1.5),
                (self.levels[:, 3].float() / 40.0).clamp(0.0, 1.5),
                (self.levels[:, 8].float() / 20.0).clamp(0.0, 1.5),
                (self.levels[:, 9].float() / 20.0).clamp(0.0, 1.5),
                (self.levels[:, 10].float() / 20.0).clamp(0.0, 1.5),
                (self.levels[:, 11].float() / 15.0).clamp(0.0, 1.5),
                (self.techs[:, 0].float() / 25.0).clamp(0.0, 1.5),
                (self.techs[:, 2].float() / 25.0).clamp(0.0, 1.5),
                (self.techs[:, 5].float() / 25.0).clamp(0.0, 1.5),
                (self.cargos > 0).float(),
                self.research_busy.float(),
                (self.profile == 0).float(),
                (self.profile == 1).float(),
                (self.profile == 2).float(),
                (self.sub_type == 0).float(),
                (self.sub_type == 1).float(),
                (self.sub_type == 2).float(),
                self.incoming_threat.float(),
                zeros_col,  # 28
                zeros_col,  # 29
                zeros_col,  # 30
                zeros_col,  # 31 (non-raid macro step)
                (self.levels[:, 4].float() / 30.0).clamp(0.0, 1.5),
                (self.levels[:, 5].float() / 20.0).clamp(0.0, 1.5),
                (self.levels[:, 6].float() / 20.0).clamp(0.0, 1.5),
                (self.levels[:, 7].float() / 20.0).clamp(0.0, 1.5),
                ((self.max_temp + 140.0) / 300.0).clamp(0.0, 1.5),
                (self.planet_count.float() / 15.0).clamp(0.0, 1.5),
                ((max_pl - self.planet_count).float() / 5.0).clamp(-0.5, 1.5),
                (self.fleet_slots_used / fleet_max.clamp(min=1.0)).clamp(0.0, 1.5),
                (self.exp_slots_used / exp_max.clamp(min=1.0)).clamp(0.0, 1.5),
                (self.techs[:, 1].float() / 25.0).clamp(0.0, 1.5),
                (self.techs[:, 3].float() / 25.0).clamp(0.0, 1.5),
                (drive_sum / 45.0).clamp(0.0, 1.5),
                (combat_sum / 60.0).clamp(0.0, 1.5),
                (torch.log1p(self.combat_ships.clamp(min=0).float()) / 12.0).clamp(0.0, 1.5),
                (torch.log1p(self.defenses.clamp(min=0).float()) / 12.0).clamp(0.0, 1.5),
                (torch.log1p(self.cargos.clamp(min=0).float()) / 10.0).clamp(0.0, 1.5),
                (torch.log1p(pm.clamp(min=0.0)) / 20.0).clamp(0.0, 1.5),
                (torch.log1p(pc.clamp(min=0.0)) / 20.0).clamp(0.0, 1.5),
                (torch.log1p(pd.clamp(min=0.0)) / 20.0).clamp(0.0, 1.5),
                (torch.log1p(self.solar_satellites.clamp(min=0).float()) / 10.0).clamp(0.0, 1.5),
                (torch.log1p(self.crawlers.clamp(min=0).float()) / 10.0).clamp(0.0, 1.5),
                (torch.log1p(self.recyclers.clamp(min=0).float()) / 10.0).clamp(0.0, 1.5),
                (torch.log1p(self.probes.clamp(min=0).float()) / 10.0).clamp(0.0, 1.5),
                (self.building_queue_fill.float() / 5.0).clamp(0.0, 1.5),
                (self.unit_queue_fill.float() / 3.0).clamp(0.0, 1.5),
                self.is_moon.float(),
                (self.character_class == 1).float(),
                (self.character_class == 2).float(),
                (self.character_class == 3).float(),
                (e_max / e_used.clamp(min=1.0)).clamp(0.0, 2.0),
                ((self.metal - 1.5 * self.crystal) / total_res).clamp(-1.0, 1.0),
                (self.deut / total_res).clamp(0.0, 1.0),
                ((planet_econ / emp_econ) / 2.0).clamp(0.0, 1.5),
                ((self.techs[:, 14] + self.levels[:, 10]).float() / 30.0).clamp(0.0, 1.5),
                ((max_pl - self.planet_count).clamp(min=0).float() / max_pl.clamp(min=1).float()).clamp(0.0, 1.0),
                self.heavy_combat_ratio.clamp(0.0, 1.0),
                zeros_col,  # 68
                zeros_col,  # 69
                zeros_col,  # 70
                zeros_col,  # 71 (non-raid macro step)
            ],
            dim=1,
        )

    def to_features(self) -> torch.Tensor:
        feats, _, _, _, _ = self.observe_step(include_strategy_targets=False)
        return feats

    def observe_step(
        self, include_strategy_targets: bool = False
    ) -> tuple[torch.Tensor, torch.Tensor, torch.Tensor | None, torch.Tensor | None, dict[str, torch.Tensor]]:
        """Compute 168D features, valid action mask, optional strategy targets, and reusable step context in one pass."""
        caps_raw = self.storage_cap(self.levels[:, 5:8])
        m_cap_raw, c_cap_raw, d_cap_raw = caps_raw[:, 0], caps_raw[:, 1], caps_raw[:, 2]
        m_cap = m_cap_raw.clamp(min=10000.0)
        c_cap = c_cap_raw.clamp(min=10000.0)
        d_cap = d_cap_raw.clamp(min=10000.0)

        e_max, e_used, eb, m_pow, c_pow, d_pow, _, _, _ = self._energy_and_mine_pows()
        pm_feat, pc_feat, pd_feat = self._hourly_prod_from_energy(e_max, e_used, eb, m_pow, c_pow, d_pow, 100.0)
        pm, pc, pd = self._hourly_prod_from_energy(e_max, e_used, eb, m_pow, c_pow, d_pow, SIM_SPEED)
        used_f = self.used_fields()
        max_pl = self.max_planets()
        fleet_max = self.fleet_slots_max()
        exp_max = self.exp_slots_max()
        cm, cc, cd = self.all_action_costs()

        raw_mask, req_mask, _, _, _ = self._raw_valid_mask_and_req(
            eb=eb,
            used=used_f,
            m_cap=m_cap,
            c_cap=c_cap,
            d_cap=d_cap,
            max_pl=max_pl,
            cm=cm,
            cc=cc,
            cd=cd,
        )
        valid_mask, legal_f, readiness = self._compute_action_signals(
            raw_mask, req_mask, cm, cc, cd, m_cap, c_cap, d_cap
        )

        base_feats = self._build_features(
            m_cap=m_cap,
            c_cap=c_cap,
            d_cap=d_cap,
            pm=pm_feat,
            pc=pc_feat,
            pd=pd_feat,
            e_max=e_max,
            e_used=e_used,
            eb=eb,
            used_f=used_f,
            max_pl=max_pl,
            fleet_max=fleet_max,
            exp_max=exp_max,
        )
        feats = torch.cat([base_feats, legal_f, readiness], dim=1)
        bs_tgt: torch.Tensor | None = None
        st_tgt: torch.Tensor | None = None
        if include_strategy_targets:
            bs_tgt, st_tgt = self.compute_strategy_targets(max_pl=max_pl, exp_max=exp_max)

        precomputed = {
            "eb": eb,
            "pm": pm,
            "pc": pc,
            "pd": pd,
            "m_cap": m_cap,
            "c_cap": c_cap,
            "d_cap": d_cap,
            "cm": cm,
            "cc": cc,
            "cd": cd,
            "max_pl": max_pl,
            "exp_max": exp_max,
        }
        return feats, valid_mask, bs_tgt, st_tgt, precomputed

    def target_military_caps(self, econ_lvl: torch.Tensor | None = None) -> tuple[torch.Tensor, torch.Tensor]:
        if econ_lvl is None:
            econ_lvl = (self.levels[:, 0] + self.levels[:, 1] + self.levels[:, 2]).float() / 3.0
        low = econ_lvl < 8.0

        low_combat = torch.where((self.profile == 1) | (self.sub_type == 2), 5, 0)
        low_def = 10

        base = 8.0 * (1.22 ** (econ_lvl - 8.0).clamp(min=0.0, max=25.0))
        ship_mult = torch.where(self.profile == 1, 1.8, torch.where(self.profile == 0, 0.75, 1.0))
        def_mult = torch.where(self.profile == 1, 0.7, torch.where(self.profile == 0, 1.3, 1.0))
        ship_mult = torch.where(self.sub_type == 2, ship_mult * 1.5, torch.where(self.sub_type == 0, ship_mult * 0.5, ship_mult))
        def_mult = torch.where(self.sub_type == 2, def_mult * 0.6, torch.where(self.sub_type == 0, def_mult * 2.0, def_mult))

        high_combat = (base * ship_mult).long().clamp(min=5)
        high_def = (base * def_mult).long().clamp(min=10)
        return torch.where(low, low_combat, high_combat), torch.where(low, low_def, high_def)

    def compute_strategy_targets(
        self,
        max_pl: torch.Tensor | None = None,
        exp_max: torch.Tensor | None = None,
    ) -> tuple[torch.Tensor, torch.Tensor]:
        res_total = self.metal + (self.crystal * 1.5) + (self.deut * 2.5)
        base_scale = (torch.log1p(res_total.clamp(min=0.0)) / 18.0).clamp(0.10, 0.95)
        base_scale = torch.where(
            self.profile == 1,
            (base_scale + 0.15).clamp(0.15, 1.0),
            torch.where(self.sub_type == 0, (base_scale * 0.85).clamp(0.10, 0.90), base_scale),
        )

        if max_pl is None:
            max_pl = self.max_planets()
        if exp_max is None:
            exp_max = self.exp_slots_max()

        astro = self.techs[:, 0]
        exp_headroom = torch.where(
            astro >= 1,
            ((exp_max - self.exp_slots_used) / 3.0).clamp(0.0, 1.0),
            0.0,
        )
        exp_appetite = (
            torch.where(self.profile == 2, 0.55, 0.35) * exp_headroom
            + torch.where(self.character_class == 3, 0.20, 0.0)
        ).clamp(0.0, 1.0)

        denom = (self.metal + self.crystal + self.deut).clamp(min=20000.0)
        imbalance = torch.abs(self.metal - 1.5 * self.crystal) / denom
        deut_short = ((self.deut < 25000.0) & (self.metal > 300000.0)).float()
        merchant_urgency = (0.20 + 0.55 * imbalance + 0.35 * deut_short).clamp(0.0, 1.0)

        colony_room = ((max_pl - self.planet_count).float() / 3.0).clamp(0.0, 1.0)
        colonize_priority = torch.where(colony_room > 0.0, (0.85 * colony_room).clamp(0.0, 1.0), 0.05)

        fleet_agg = torch.where(self.profile == 0, 0.25, torch.where(self.profile == 1, 0.78, 0.42))
        fleet_agg = torch.where(self.sub_type == 2, fleet_agg + 0.18, torch.where(self.sub_type == 0, fleet_agg - 0.15, fleet_agg))
        fleet_agg = torch.where(self.character_class == 2, fleet_agg + 0.10, fleet_agg).clamp(0.05, 1.0)

        strat = torch.stack([exp_appetite, merchant_urgency, colonize_priority, fleet_agg], dim=1)
        return base_scale.unsqueeze(1), strat

    def _strategy_rl_reward(
        self,
        strategy_actions: torch.Tensor,
        prev_energy: torch.Tensor,
        prev_threat: torch.Tensor,
        prev_metal: torch.Tensor,
        prev_crystal: torch.Tensor,
        prev_deut: torch.Tensor,
        max_pl: torch.Tensor | None = None,
        exp_max: torch.Tensor | None = None,
    ) -> torch.Tensor:
        sa = strategy_actions.clamp(0.0, 1.0)
        exp_app, merc_urg, col_pri, flt_agg = sa[:, 0], sa[:, 1], sa[:, 2], sa[:, 3]

        if max_pl is None:
            max_pl = self.max_planets()
        if exp_max is None:
            exp_max = self.exp_slots_max()

        astro = self.techs[:, 0]
        exp_ok = (astro >= 1) & (self.exp_slots_used < exp_max) & (self.cargos >= 4) & (prev_energy >= 0.0)
        exp_bad = (astro < 1) | (self.cargos < 4)
        r_exp = torch.where(exp_ok, 0.10 * exp_app, torch.where(exp_bad, -0.08 * exp_app, 0.0))

        tot_res = (prev_metal + prev_crystal + prev_deut).clamp(min=20000.0)
        imb = torch.abs(prev_metal - 1.5 * prev_crystal) / tot_res
        d_short = ((prev_deut < 25000.0) & (prev_metal > 300000.0)).float()
        m_need = (imb + 0.4 * d_short).clamp(0.0, 1.0)
        r_merc = 0.12 * (2.0 * m_need - 0.7) * merc_urg

        econ_lvl = (self.levels[:, 0] + self.levels[:, 1] + self.levels[:, 2]).float() / 3.0
        col_ok = (self.planet_count < max_pl) & (econ_lvl >= 6.0)
        r_col = torch.where(col_ok, 0.14 * col_pri, -0.08 * col_pri)

        flt_ok = (self.combat_ships >= 10) & (self.cargos >= 5) & (~prev_threat) & (prev_energy >= 0.0)
        flt_bad = prev_threat | (self.combat_ships < 4) | (prev_energy < 0.0)
        r_flt = torch.where(flt_ok, 0.14 * flt_agg, torch.where(flt_bad, -0.18 * flt_agg, 0.0))

        return r_exp + r_merc + r_col + r_flt

    def step(
        self,
        actions: torch.Tensor,
        next_research_busy: torch.Tensor | None = None,
        next_threat: torch.Tensor | None = None,
        strategy_actions: torch.Tensor | None = None,
        generator: torch.Generator | None = None,
        precomputed: dict[str, torch.Tensor] | None = None,
    ) -> torch.Tensor:
        """Advance all B environments by 1 virtual OGame hour with pure outcome-driven rewards (sync-free)."""
        b = self.batch_size
        if precomputed is not None:
            pm = precomputed["pm"]
            pc = precomputed["pc"]
            pd = precomputed["pd"]
            prev_energy = precomputed["eb"]
            m_cap = precomputed["m_cap"]
            c_cap = precomputed["c_cap"]
            d_cap = precomputed["d_cap"]
            max_pl = precomputed["max_pl"]
            exp_max = precomputed["exp_max"]
        else:
            e_max, e_used, prev_energy, m_pow, c_pow, d_pow, _, _, _ = self._energy_and_mine_pows()
            pm, pc, pd = self._hourly_prod_from_energy(e_max, e_used, prev_energy, m_pow, c_pow, d_pow, SIM_SPEED)
            caps_raw = self.storage_cap(self.levels[:, 5:8]).clamp(min=10000.0)
            m_cap, c_cap, d_cap = caps_raw[:, 0], caps_raw[:, 1], caps_raw[:, 2]
            max_pl = self.max_planets()
            exp_max = self.exp_slots_max()

        prev_prod = pm + 1.5 * pc + 2.5 * pd
        prev_threat = self.incoming_threat
        prev_metal, prev_crystal, prev_deut = self.metal.clone(), self.crystal.clone(), self.deut.clone()
        self.last_st_reward = (
            self._strategy_rl_reward(
                strategy_actions,
                prev_energy,
                prev_threat,
                prev_metal,
                prev_crystal,
                prev_deut,
                max_pl=max_pl,
                exp_max=exp_max,
            )
            if strategy_actions is not None
            else torch.zeros(b, dtype=torch.float32, device=self.device)
        )

        # 1. Advance 1 virtual hour: drain queues, develop colonies, collect prod & raid loot
        self.build_busy_h = (self.build_busy_h - SIM_DT_H).clamp(min=0.0)
        self.building_queue_fill = torch.where(
            self.build_busy_h > 0.0,
            torch.ceil(self.build_busy_h / 2.0).long().clamp(max=2),
            torch.zeros_like(self.building_queue_fill),
        )
        self.research_busy_h = (self.research_busy_h - SIM_DT_H).clamp(min=0.0)
        self.research_busy = self.research_busy_h > 0.0
        self.colony_warmup = (self.colony_warmup - 0.15).clamp(min=0.0)

        raid_cap = torch.minimum(self.combat_ships, self.cargos)
        combat_mult = 1.0 + 0.05 * (self.techs[:, 5] + self.techs[:, 6] + self.techs[:, 7]).float()
        raid_rate = torch.where(self.profile == 1, 26.0, torch.where(self.sub_type == 2, 14.0, 5.0)) * combat_mult
        raid_active = (~self.is_moon) & (prev_energy >= 0.0) & (raid_cap > 0) & (prev_deut >= 500.0)
        raid_income = torch.where(raid_active, raid_cap.float() * raid_rate * SIM_DT_H, 0.0)
        raid_fuel = torch.where(raid_active, torch.minimum(prev_deut * 0.04, raid_income * 0.004), 0.0)
        raid_income_eq = raid_income * 1.75
        self.raid_loot_eq = self.raid_loot_eq + raid_income_eq

        raw_m = self.metal + pm * SIM_DT_H + raid_income
        raw_c = self.crystal + pc * SIM_DT_H + 0.5 * raid_income
        raw_d = (self.deut - raid_fuel).clamp(min=0.0) + pd * SIM_DT_H

        overflow_eq = (
            (raw_m - m_cap).clamp(min=0.0)
            + 1.5 * (raw_c - c_cap).clamp(min=0.0)
            + 2.5 * (raw_d - d_cap).clamp(min=0.0)
        )
        self.overflow_waste_eq = self.overflow_waste_eq + overflow_eq

        self.metal = torch.minimum(m_cap, raw_m)
        self.crystal = torch.minimum(c_cap, raw_c)
        self.deut = torch.minimum(d_cap, raw_d)

        # Simulated enemy raid check on undefended stockpiles
        econ_lvl = (self.levels[:, 0] + self.levels[:, 1] + self.levels[:, 2]).float() / 3.0
        _, target_def = self.target_military_caps(econ_lvl=econ_lvl)
        res_eq_pre = self.metal + 1.5 * self.crystal + 2.5 * self.deut
        need_def = torch.minimum(target_def, (res_eq_pre / 25000.0).long().clamp(min=10))
        under_attack = prev_threat & (~self.is_moon) & (self.defenses < need_def)
        unprotected = (1.0 - (self.defenses.float() / need_def.clamp(min=1).float())).clamp(0.0, 1.0)
        loss_frac = torch.where(under_attack, 0.12 * unprotected, 0.0)
        loss_m = self.metal * loss_frac
        loss_c = self.crystal * loss_frac
        loss_d = self.deut * loss_frac
        self.metal = self.metal - loss_m
        self.crystal = self.crystal - loss_c
        self.deut = self.deut - loss_d
        raid_loss_eq = loss_m + 1.5 * loss_c + 2.5 * loss_d
        self.raid_loss_eq = self.raid_loss_eq + raid_loss_eq

        sr_m = self.metal / m_cap
        sr_c = self.crystal / c_cap
        sr_d = self.deut / d_cap
        max_sr = torch.maximum(sr_m, torch.maximum(sr_c, sr_d))

        raw_mask, req_mask, cm, cc, cd = self._raw_valid_mask_and_req(
            eb=prev_energy,
            m_cap=m_cap,
            c_cap=c_cap,
            d_cap=d_cap,
            max_pl=max_pl,
            cm=precomputed["cm"] if precomputed is not None else None,
            cc=precomputed["cc"] if precomputed is not None else None,
            cd=precomputed["cd"] if precomputed is not None else None,
        )
        valid_mask, _, readiness = self._compute_action_signals(
            raw_mask, req_mask, cm, cc, cd, m_cap, c_cap, d_cap
        )
        high_roi_affordable = valid_mask[:, self._high_roi_indices].any(dim=1)
        save_worthwhile = readiness[:, 47] >= 0.45

        if next_threat is None:
            self.incoming_threat = torch.rand(b, device=self.device, generator=generator) < 0.08
        else:
            self.incoming_threat = next_threat
        if next_research_busy is not None:
            self.research_busy = next_research_busy

        is_save = actions == 47
        was_valid = valid_mask.gather(1, actions.unsqueeze(1)).squeeze(1)

        prev_prod_safe = prev_prod.clamp(min=1000.0)
        r_overflow = -0.80 * (overflow_eq / prev_prod_safe).clamp(0.0, 1.5)
        r_raid_loss = -0.75 * (raid_loss_eq / prev_prod_safe).clamp(0.0, 1.5)
        r_raid_gain = 0.35 * (raid_income_eq / prev_prod_safe).clamp(0.0, 1.5)

        active = (~is_save) & was_valid
        act_u = actions.unsqueeze(1)
        act_cm = cm.gather(1, act_u).squeeze(1)
        act_cc = cc.gather(1, act_u).squeeze(1)
        act_cd = cd.gather(1, act_u).squeeze(1)

        # Compute exact batch size for units (1 for colony, needed sats for sat, up to 4 for other units)
        is_unit = active & (actions >= 28) & (actions <= 46)
        max_m = torch.where(act_cm > 0.0, torch.floor(self.metal / act_cm.clamp(min=1e-6)), torch.full_like(act_cm, 9999.0))
        max_c = torch.where(act_cc > 0.0, torch.floor(self.crystal / act_cc.clamp(min=1e-6)), torch.full_like(act_cc, 9999.0))
        max_d = torch.where(act_cd > 0.0, torch.floor(self.deut / act_cd.clamp(min=1e-6)), torch.full_like(act_cd, 9999.0))
        max_aff = torch.minimum(max_m, torch.minimum(max_c, max_d)).long().clamp(min=1)

        u_cargo = is_unit & self._unit_cargo[actions]
        u_sat = is_unit & self._unit_sat[actions]
        u_rec = is_unit & self._unit_rec[actions]
        u_probe = is_unit & self._unit_probe[actions]
        u_col = is_unit & self._unit_colony[actions]
        u_def = is_unit & self._unit_defense[actions]
        u_comb = is_unit & ~(u_cargo | u_sat | u_rec | u_probe | u_col | u_def)

        sat_need = torch.where(
            prev_energy < 0.0,
            torch.ceil(prev_energy.abs().clamp(min=20.0) * 1.1 / self.sat_energy_each()).long().clamp(min=1, max=50),
            torch.full_like(max_aff, 2),
        )
        unit_batch = torch.where(
            u_col,
            torch.ones_like(max_aff),
            torch.where(u_sat, torch.minimum(max_aff, sat_need), torch.minimum(max_aff, torch.full_like(max_aff, 4))),
        )
        cost_mult = torch.where(is_unit, unit_batch.float(), 1.0)
        spent_m = torch.where(active, act_cm * cost_mult, 0.0)
        spent_c = torch.where(active, act_cc * cost_mult, 0.0)
        spent_d = torch.where(active, act_cd * cost_mult, 0.0)

        self.metal = self.metal - spent_m
        self.crystal = self.crystal - spent_c
        self.deut = self.deut - spent_d
        self.account_points = self.account_points + (spent_m + spent_c + spent_d) / 1000.0

        w_type = torch.full((b,), 0.80, dtype=torch.float32, device=self.device)

        # Buildings (0..12)
        is_bld = active & (actions <= 12)
        bld_col = actions.clamp(max=12)
        free_before = self.max_fields - self.used_fields()
        self.levels = self.levels + F.one_hot(bld_col, self.levels.shape[1]) * is_bld.unsqueeze(1).long()
        build_h = (spent_m + spent_c) / (2500.0 * (1.0 + self.levels[:, 8].float()) * (2.0 ** self.levels[:, 11].float().clamp(max=10.0)) * SIM_SPEED)
        self.build_busy_h = torch.where(is_bld, (self.build_busy_h + build_h).clamp(max=12.0), self.build_busy_h)
        self.building_queue_fill = torch.where(
            self.build_busy_h > 0.0,
            torch.ceil(self.build_busy_h / 2.0).long().clamp(max=2),
            torch.zeros_like(self.building_queue_fill),
        )
        is_tf = is_bld & (actions == 12)
        self.max_fields = torch.where(is_tf, self.max_fields + 5, self.max_fields)

        store_sr = torch.where(actions == 5, sr_m, torch.where(actions == 6, sr_c, sr_d))
        bld_w = torch.where(
            actions <= 2,
            torch.where(self.profile == 0, 1.15, 1.00),
            torch.where(
                (actions == 3) | (actions == 4),
                torch.where(prev_energy < 150.0, 0.90, 0.10),
                torch.where(
                    (actions >= 5) & (actions <= 7),
                    torch.where(store_sr >= 0.78, 0.75, 0.05),
                    torch.where(
                        (actions == 8) | (actions == 11),
                        0.95,
                        torch.where(
                            actions == 10,
                            torch.where(self.profile == 2, 1.10, 0.75),
                            torch.where(actions == 12, torch.where(free_before <= 5, 0.70, 0.15), 0.65),
                        ),
                    ),
                ),
            ),
        )
        w_type = torch.where(is_bld, bld_w, w_type)

        # Researches (13..27)
        is_tech = active & (actions >= 13) & (actions <= 27)
        tech_col = (actions - 13).clamp(0, self.techs.shape[1] - 1)
        prev_tech_lvl = self.techs.gather(1, tech_col.unsqueeze(1)).squeeze(1)
        tech_soft_cap = self._tech_soft_caps.gather(0, tech_col)
        self.techs = self.techs + F.one_hot(tech_col, self.techs.shape[1]) * is_tech.unsqueeze(1).long()
        irn = self.techs[:, 14].float()
        lab_eff = (self.levels[:, 10].float() * (1.0 + 0.6 * torch.minimum(irn, (self.planet_count - 1).clamp(min=0).float()))).clamp(min=1.0)
        res_h = (spent_m + spent_c) / (1000.0 * (1.0 + lab_eff) * SIM_SPEED)
        self.research_busy_h = torch.where(is_tech, (self.research_busy_h + res_h).clamp(max=12.0), self.research_busy_h)
        self.research_busy = self.research_busy | is_tech

        is_econ_tech = (actions == 13) | (actions == 15)
        is_mil_tech = (actions >= 18) & (actions <= 23)
        tech_w = torch.where(
            prev_tech_lvl >= tech_soft_cap,
            0.15,
            torch.where(
                is_econ_tech,
                torch.where(self.profile == 2, 1.25, 1.05),
                torch.where(
                    is_mil_tech,
                    torch.where(self.profile == 1, 1.10, torch.where(self.profile == 2, 0.95, 0.60)),
                    torch.where(self.profile == 2, 1.00, 0.75),
                ),
            ),
        )
        w_type = torch.where(is_tech, tech_w, w_type)

        # Units & Defenses (28..46)
        self.cargos = torch.where(u_cargo, self.cargos + unit_batch, self.cargos)
        self.solar_satellites = torch.where(u_sat, self.solar_satellites + unit_batch, self.solar_satellites)
        self.recyclers = torch.where(u_rec, self.recyclers + unit_batch, self.recyclers)
        self.probes = torch.where(u_probe, self.probes + unit_batch, self.probes)
        can_expand = u_col & (self.planet_count < max_pl)
        self.planet_count = torch.where(can_expand, self.planet_count + 1, self.planet_count)
        self.colony_warmup = torch.where(can_expand, (self.colony_warmup + 1.0).clamp(max=10.0), self.colony_warmup)
        self.defenses = torch.where(u_def, self.defenses + unit_batch, self.defenses)
        self.combat_ships = torch.where(u_comb, self.combat_ships + unit_batch, self.combat_ships)

        res_eq_post = self.metal + 1.5 * self.crystal + 2.5 * self.deut
        need_def_post = (res_eq_post / 25000.0).long().clamp(min=15)
        def_needed_ok = ((self.sub_type == 0) | prev_threat) & (self.defenses <= need_def_post)

        cargo_need = torch.where(self.profile == 1, 120, 40)
        unit_w = torch.where(
            u_cargo,
            torch.where(self.cargos <= cargo_need, 0.70, 0.08),
            torch.where(
                u_sat,
                torch.where(prev_energy < 0.0, 0.85, 0.05),
                torch.where(
                    u_rec,
                    torch.where((self.profile == 1) & (self.recyclers <= 60), 0.65, 0.12),
                    torch.where(
                        u_probe,
                        torch.where(self.probes <= 25, 0.55, 0.08),
                        torch.where(
                            can_expand,
                            1.25,
                            torch.where(
                                u_def,
                                torch.where(def_needed_ok, 0.55, 0.05),
                                torch.where(self.profile == 1, 1.10, torch.where(self.sub_type == 2, 0.90, 0.20)),
                            ),
                        ),
                    ),
                ),
            ),
        )
        w_type = torch.where(is_unit, unit_w, w_type)

        # Post-action empire production & pure outcome reward
        ne_max, ne_used, new_energy, nm_pow, nc_pow, nd_pow, _, _, _ = self._energy_and_mine_pows()
        npm, npc, npd = self._hourly_prod_from_energy(ne_max, ne_used, new_energy, nm_pow, nc_pow, nd_pow, SIM_SPEED)
        new_prod = npm + 1.5 * npc + 2.5 * npd

        r_flow = 0.04 * torch.log1p(new_prod.clamp(min=0.0) / 1000.0)
        r_blackout = torch.where(new_energy < 0.0, -0.55, 0.0)
        r_idle_opp = torch.where(
            high_roi_affordable | (max_sr >= 0.86),
            -0.14,
            torch.where(save_worthwhile, 0.06 * readiness[:, 47], -0.02),
        )
        save_reward = r_flow + r_overflow + r_raid_loss + r_raid_gain + r_blackout + r_idle_opp

        prod_rel = (new_prod - prev_prod) / prev_prod.clamp(min=1500.0)
        r_prod_delta = (8.0 * prod_rel).clamp(-1.0, 3.0)
        spent_eq = spent_m + 1.5 * spent_c + 2.5 * spent_d
        r_invest = 0.28 * w_type * torch.log1p(spent_eq / prev_prod.clamp(min=2000.0))
        r_waste = torch.where(
            is_unit & (~u_sat) & (~u_col) & (w_type <= 0.25) & (high_roi_affordable | save_worthwhile),
            -0.22,
            0.0,
        )
        active_reward = r_prod_delta + r_flow + r_invest + r_overflow + r_raid_loss + r_raid_gain + r_blackout + r_waste
        invalid_reward = -0.35 + r_overflow + r_raid_loss

        return torch.where(is_save, save_reward, torch.where(~was_valid, invalid_reward, active_reward))


# Sanity helper to avoid unused math import linting if called dynamically
_EPS = math.e
