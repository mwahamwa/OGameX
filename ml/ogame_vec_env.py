"""GPU-vectorized 64-feature / 48-action OGame RL environment (`TorchOGameVecEnv`).

Exact batched tensor equivalent of `ml/ogame_sim.py` designed to execute tens of
millions of OGame simulation turns entirely in PyTorch GPU/CPU tensors without
Python per-planet loops.
"""

from __future__ import annotations

import math

import torch
import torch.nn.functional as F

from ogame_sim import (
    BUILDING_PRICES,
    FEATURE_DIM,
    MACRO_ACTION_DIM,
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

        self.bm, self.bc, self.bd, self.bfac = _build_price_tables(device)
        self._mine_indices = torch.tensor([0, 1, 2], dtype=torch.long, device=device)
        self._power_mask = torch.zeros(MACRO_ACTION_DIM, dtype=torch.bool, device=device)
        self._power_mask[3] = True
        self._power_mask[4] = True
        self._power_mask[39] = True
        self._econ_tech_indices = torch.tensor([0, 1, 2, 13, 14, 15, 16, 18, 21, 22], dtype=torch.long, device=device)
        self._core_tech_indices = torch.tensor([13, 14, 15, 16, 18, 19, 20, 21, 22, 23], dtype=torch.long, device=device)
        self._save_block_indices = torch.tensor([0, 1, 2, 3, 13, 14, 15], dtype=torch.long, device=device)
        self._tech_soft_caps = torch.tensor([TECH_SOFT_CAPS[t] for t in TECH_NAMES], dtype=torch.long, device=device)
        self._save_bridge_indices = torch.tensor([0, 1, 2, 11, 13, 14, 15, 16], dtype=torch.long, device=device)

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
        speed: float = 100.0,
    ) -> tuple[torch.Tensor, torch.Tensor, torch.Tensor]:
        factor = torch.where(eb >= 0.0, 1.0, (e_max / e_used.clamp(min=1.0)).clamp(min=0.1))
        plasma = self.techs[:, 2].float()
        collector_mult = torch.where(self.character_class == 1, 1.25, 1.0)
        eff_colonies = ((self.planet_count - 1).clamp(min=0).float() - self.colony_warmup.clamp(min=0.0)).clamp(min=0.0, max=10.0)
        colony_mult = 1.0 + 0.18 * eff_colonies
        deut_temp = (1.36 - 0.004 * (self.max_temp - 20.0)).clamp(0.2, 1.5)
        pm = (30.0 * m_pow * factor * (1.0 + 0.01 * plasma) * collector_mult + 30.0) * speed * colony_mult
        pc = (20.0 * c_pow * factor * (1.0 + 0.0066 * plasma) * collector_mult + 15.0) * speed * colony_mult
        pd = (10.0 * d_pow * factor * (1.0 + 0.0033 * plasma) * collector_mult * deut_temp) * speed * colony_mult
        non_moon = (~self.is_moon).float()
        return pm * non_moon, pc * non_moon, pd * non_moon

    def hourly_prod(self, speed: float = 100.0) -> tuple[torch.Tensor, torch.Tensor, torch.Tensor]:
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
        # Reserve 1 planet field on non-moons so terraformer remains buildable before saturation
        fields_ok = used_with_q < (self.max_fields - (~self.is_moon).long())
        tf_fields_ok = used_with_q < self.max_fields
        bqueue_ok = self.building_queue_fill < 5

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

        # 0..12 Buildings
        for bi in (0, 1, 2, 3, 5, 6, 7, 10):
            req[:, bi] = non_moon & fields_ok & bqueue_ok
        req[:, 4] = non_moon & fields_ok & bqueue_ok & (d_mine >= 5) & (e_tech >= 3)
        req[:, 8] = fields_ok & bqueue_ok
        req[:, 9] = fields_ok & bqueue_ok
        req[:, 11] = non_moon & fields_ok & bqueue_ok & (rob >= 10) & (comp >= 10)
        req[:, 12] = non_moon & tf_fields_ok & bqueue_ok & (nan >= 1) & (e_tech >= 12) & (eb >= 0.0)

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

        # 28..46 Units & Defenses
        u_ok = (sy >= 1) & (self.unit_queue_fill < 3)
        req[:, 28] = u_ok & (sy >= 2) & (comb >= 2)
        req[:, 29] = u_ok & (sy >= 4) & (comb >= 6)
        req[:, 30] = u_ok & (comb >= 1)
        req[:, 31] = u_ok & (sy >= 3) & (arm >= 2) & (imp >= 2)
        req[:, 32] = u_ok & (sy >= 5) & (imp >= 4) & (ion >= 2)
        req[:, 33] = u_ok & (sy >= 7) & (hyp_d >= 4)
        req[:, 34] = u_ok & (sy >= 8) & (hyp_t >= 5) & (hyp_d >= 5) & (laser >= 12)
        req[:, 35] = u_ok & (sy >= 9) & (hyp_d >= 6) & (hyp_t >= 5)
        req[:, 36] = u_ok & (sy >= 8) & (imp >= 6) & (plasma >= 5)
        req[:, 37] = u_ok & (sy >= 4) & (comb >= 6) & (shld >= 2)
        req[:, 38] = u_ok & (sy >= 3) & (comb >= 3) & (esp >= 2)
        req[:, 39] = u_ok & non_moon
        req[:, 40] = u_ok & (sy >= 5) & (hyp_d >= 2) & (self.character_class == 3)
        req[:, 41] = u_ok
        req[:, 42] = u_ok & (sy >= 2) & (e_tech >= 1) & (laser >= 3)
        req[:, 43] = u_ok & (sy >= 4) & (e_tech >= 3) & (laser >= 6)
        req[:, 44] = u_ok & (sy >= 6) & (e_tech >= 6) & (weap >= 3) & (shld >= 1)
        req[:, 45] = u_ok & (sy >= 8) & (plasma >= 7)
        req[:, 46] = u_ok & (sy >= 4) & (imp >= 3) & (self.planet_count < max_pl)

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
        caps = self.storage_cap(self.levels[:, 5:8]).clamp(min=10000.0)
        m_cap, c_cap, d_cap = caps[:, 0], caps[:, 1], caps[:, 2]
        e_max, e_used, eb, m_pow, c_pow, d_pow, _, _, _ = self._energy_and_mine_pows()
        pm, pc, pd = self._hourly_prod_from_energy(e_max, e_used, eb, m_pow, c_pow, d_pow, 100.0)
        return self._build_features(
            m_cap=m_cap,
            c_cap=c_cap,
            d_cap=d_cap,
            pm=pm,
            pc=pc,
            pd=pd,
            e_max=e_max,
            e_used=e_used,
            eb=eb,
            used_f=self.used_fields(),
            max_pl=self.max_planets(),
            fleet_max=self.fleet_slots_max(),
            exp_max=self.exp_slots_max(),
        )

    def observe_step(
        self, include_strategy_targets: bool = False
    ) -> tuple[torch.Tensor, torch.Tensor, torch.Tensor | None, torch.Tensor | None, dict[str, torch.Tensor]]:
        """Compute features, valid action mask, optional strategy targets, and reusable step context in one pass."""
        caps_raw = self.storage_cap(self.levels[:, 5:8])
        m_cap_raw, c_cap_raw, d_cap_raw = caps_raw[:, 0], caps_raw[:, 1], caps_raw[:, 2]
        m_cap = m_cap_raw.clamp(min=10000.0)
        c_cap = c_cap_raw.clamp(min=10000.0)
        d_cap = d_cap_raw.clamp(min=10000.0)

        e_max, e_used, eb, m_pow, c_pow, d_pow, _, _, _ = self._energy_and_mine_pows()
        pm, pc, pd = self._hourly_prod_from_energy(e_max, e_used, eb, m_pow, c_pow, d_pow, 100.0)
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
        valid_mask = raw_mask.clone()
        none_valid = ~valid_mask.any(dim=1)
        valid_mask[none_valid, 47] = True

        feats = self._build_features(
            m_cap=m_cap,
            c_cap=c_cap,
            d_cap=d_cap,
            pm=pm,
            pc=pc,
            pd=pd,
            e_max=e_max,
            e_used=e_used,
            eb=eb,
            used_f=used_f,
            max_pl=max_pl,
            fleet_max=fleet_max,
            exp_max=exp_max,
        )
        bs_tgt: torch.Tensor | None = None
        st_tgt: torch.Tensor | None = None
        if include_strategy_targets:
            bs_tgt, st_tgt = self.compute_strategy_targets(max_pl=max_pl, exp_max=exp_max)

        precomputed = {
            "eb": eb,
            "pm": pm,
            "pc": pc,
            "pd": pd,
            "m_cap_raw": m_cap_raw,
            "c_cap_raw": c_cap_raw,
            "d_cap_raw": d_cap_raw,
            "req_mask_47": req_mask[:, :47],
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
        """Advance all B environments by 1 cycle and return per-env shaped rewards (sync-free: no .any()/.nonzero())."""
        b = self.batch_size
        if precomputed is not None:
            pm = precomputed["pm"]
            pc = precomputed["pc"]
            pd = precomputed["pd"]
            prev_energy = precomputed["eb"]
            m_cap = precomputed["m_cap_raw"]
            c_cap = precomputed["c_cap_raw"]
            d_cap = precomputed["d_cap_raw"]
            max_pl = precomputed["max_pl"]
            exp_max = precomputed["exp_max"]
        else:
            e_max, e_used, prev_energy, m_pow, c_pow, d_pow, _, _, _ = self._energy_and_mine_pows()
            pm, pc, pd = self._hourly_prod_from_energy(e_max, e_used, prev_energy, m_pow, c_pow, d_pow, 100.0)
            caps_raw = self.storage_cap(self.levels[:, 5:8])
            m_cap, c_cap, d_cap = caps_raw[:, 0], caps_raw[:, 1], caps_raw[:, 2]
            max_pl = self.max_planets()
            exp_max = self.exp_slots_max()

        prev_prod = pm + 1.5 * pc + 2.5 * pd
        prev_research_busy = self.research_busy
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
        self.colony_warmup = (self.colony_warmup - 0.08).clamp(min=0.0)
        dt_h = 5.0 / 60.0

        raid_cap = torch.minimum(self.combat_ships, self.cargos)
        raid_rate = torch.where(self.profile == 1, 18.0, torch.where(self.sub_type == 2, 10.0, 4.0))
        raid_active = (~self.is_moon) & (prev_energy >= 0.0) & (raid_cap > 0) & (prev_deut >= 500.0)
        raid_income = torch.where(raid_active, raid_cap.float() * raid_rate * (dt_h * 12.0), 0.0)
        raid_fuel = torch.where(raid_active, torch.minimum(prev_deut * 0.04, raid_income * 0.004), 0.0)

        self.metal = torch.minimum(m_cap, self.metal + pm * dt_h + raid_income)
        self.crystal = torch.minimum(c_cap, self.crystal + pc * dt_h + 0.5 * raid_income)
        self.deut = torch.minimum(d_cap, (self.deut - raid_fuel).clamp(min=0.0) + pd * dt_h)
        m_cap_safe = m_cap.clamp(min=1.0)
        c_cap_safe = c_cap.clamp(min=1.0)
        d_cap_safe = d_cap.clamp(min=1.0)
        sr_m = self.metal / m_cap_safe
        sr_c = self.crystal / c_cap_safe
        sr_d = self.deut / d_cap_safe
        max_sr = torch.maximum(sr_m, torch.maximum(sr_c, sr_d))

        if precomputed is not None:
            cm = precomputed["cm"]
            cc = precomputed["cc"]
            cd = precomputed["cd"]
            max_sr_cap = torch.maximum(
                self.metal / m_cap.clamp(min=10000.0),
                torch.maximum(self.crystal / c_cap.clamp(min=10000.0), self.deut / d_cap.clamp(min=10000.0)),
            )
            req_47 = (prev_energy >= 0.0) & (max_sr_cap < 0.88)
            req_mask = torch.cat([precomputed["req_mask_47"], req_47.unsqueeze(1)], dim=1)
            afford = (
                (self.metal.unsqueeze(1) >= cm)
                & (self.crystal.unsqueeze(1) >= cc)
                & (self.deut.unsqueeze(1) >= cd)
            )
            raw_mask = req_mask & afford
        else:
            raw_mask, req_mask, cm, cc, cd = self._raw_valid_mask_and_req(
                eb=prev_energy,
                m_cap=m_cap.clamp(min=10000.0),
                c_cap=c_cap.clamp(min=10000.0),
                d_cap=d_cap.clamp(min=10000.0),
                max_pl=max_pl,
            )
        core_tech_ready = (~prev_research_busy) & raw_mask[:, self._core_tech_indices].any(dim=1)
        econ_or_tech_ready = raw_mask[:, self._econ_tech_indices].any(dim=1)

        m_next = torch.minimum(m_cap, self.metal + pm * dt_h).unsqueeze(1)
        c_next = torch.minimum(c_cap, self.crystal + pc * dt_h).unsqueeze(1)
        d_next = torch.minimum(d_cap, self.deut + pd * dt_h).unsqueeze(1)
        b_idx = self._save_bridge_indices
        bridge_ready = (
            req_mask[:, b_idx]
            & (m_next >= cm[:, b_idx])
            & (c_next >= cc[:, b_idx])
            & (d_next >= cd[:, b_idx])
        ).any(dim=1)
        tot_cost_b = cm[:, b_idx] + cc[:, b_idx] * 1.5 + cd[:, b_idx] * 2.5
        tot_have_b = (self.metal + self.crystal * 1.5 + self.deut * 2.5).unsqueeze(1)
        saving_progress = (req_mask[:, b_idx] & (tot_cost_b > 0.0) & (tot_have_b >= 0.35 * tot_cost_b)).any(dim=1)

        if next_research_busy is None:
            self.research_busy = torch.rand(b, device=self.device, generator=generator) < 0.20
        else:
            self.research_busy = next_research_busy
        if next_threat is None:
            self.incoming_threat = torch.rand(b, device=self.device, generator=generator) < 0.08
        else:
            self.incoming_threat = next_threat

        is_save = actions == 47
        was_valid = raw_mask.gather(1, actions.unsqueeze(1)).squeeze(1)

        save_bad = (prev_energy < 0.0) | (max_sr >= 0.88)
        save_block_ready = raw_mask[:, self._save_block_indices].any(dim=1)
        save_reward = torch.where(
            save_bad,
            -0.25,
            torch.where(
                save_block_ready,
                -0.08,
                torch.where(bridge_ready, 0.22, torch.where(saving_progress, 0.16, 0.06)),
            ),
        )

        # Active non-save transitions that are valid
        active = (~is_save) & was_valid
        act_u = actions.unsqueeze(1)
        act_cm = cm.gather(1, act_u).squeeze(1)
        act_cc = cc.gather(1, act_u).squeeze(1)
        act_cd = cd.gather(1, act_u).squeeze(1)

        self.metal = torch.where(active, self.metal - act_cm, self.metal)
        self.crystal = torch.where(active, self.crystal - act_cc, self.crystal)
        self.deut = torch.where(active, self.deut - act_cd, self.deut)

        econ_lvl = (self.levels[:, 0] + self.levels[:, 1] + self.levels[:, 2]).float() / 3.0
        target_combat, target_def = self.target_military_caps(econ_lvl=econ_lvl)

        rewards = torch.full((b,), 0.05, dtype=torch.float32, device=self.device)

        # Buildings (0..12) — branch-free one-hot level update (no host sync)
        is_bld = active & (actions <= 12)
        bld_col = actions.clamp(max=12)
        prev_bld_lvl = self.levels.gather(1, bld_col.unsqueeze(1)).squeeze(1)
        free_before_tf = self.max_fields - self.used_fields()
        self.levels += F.one_hot(bld_col, self.levels.shape[1]) * is_bld.unsqueeze(1).long()
        is_tf = is_bld & (actions == 12)
        self.max_fields = torch.where(is_tf, self.max_fields + 5, self.max_fields)
        tf_adj = torch.where(free_before_tf <= 4, 0.45, 0.12)
        is_mine = is_bld & (actions <= 2)
        is_store = is_bld & ((actions >= 5) & (actions <= 7))
        store_sr = torch.where(
            actions == 5,
            sr_m,
            torch.where(actions == 6, sr_c, sr_d),
        )
        store_adj = torch.where(store_sr < 0.68, -0.14, torch.where(store_sr >= 0.80, 0.36, 0.0))
        rob_adj = torch.where(prev_bld_lvl < 10, 0.21, torch.where(prev_bld_lvl < 12, 0.06, -0.14))
        sy_adj = torch.where(prev_bld_lvl < 10, 0.16, torch.where(prev_bld_lvl < 14, 0.06, -0.14))
        lab_cap = torch.where(self.profile == 2, 16, 13)
        lab_adj = torch.where(prev_bld_lvl < 10, 0.22, torch.where(prev_bld_lvl < lab_cap, 0.10, -0.14))
        bld_bonus = (
            torch.where(is_mine, 0.16, 0.0)
            + torch.where(is_store, store_adj, 0.0)
            + torch.where(is_bld & (actions == 8), rob_adj, 0.0)
            + torch.where(is_bld & (actions == 9), sy_adj, 0.0)
            + torch.where(is_bld & (actions == 10), lab_adj, 0.0)
            + torch.where(is_bld & (actions == 11), 0.35, 0.0)
            + torch.where(is_tf, tf_adj, 0.0)
        )
        rewards = rewards + bld_bonus

        # Researches (13..27) — branch-free one-hot tech update + diminishing returns past soft cap
        is_tech = active & (actions >= 13) & (actions <= 27)
        tech_col = (actions - 13).clamp(0, self.techs.shape[1] - 1)
        prev_tech_lvl = self.techs.gather(1, tech_col.unsqueeze(1)).squeeze(1)
        tech_soft_cap = self._tech_soft_caps.gather(0, tech_col)
        self.techs += F.one_hot(tech_col, self.techs.shape[1]) * is_tech.unsqueeze(1).long()
        self.research_busy = self.research_busy | is_tech
        is_astro = actions == 13
        is_core_tech = (actions == 14) | (actions == 15) | (actions == 16)
        base_tech_r = torch.where(
            is_astro,
            torch.where(self.profile == 2, 0.52, 0.38),
            torch.where(is_core_tech, 0.42, torch.where(self.profile == 1, 0.36, 0.28)),
        )
        tech_r = torch.where(
            prev_tech_lvl >= tech_soft_cap + 3,
            -0.08,
            torch.where(prev_tech_lvl >= tech_soft_cap, 0.08, base_tech_r),
        )
        rewards = torch.where(is_tech, rewards + tech_r, rewards)

        # Units & Defenses (28..46)
        is_unit = active & (actions >= 28) & (actions <= 46)
        u_cargo = is_unit & self._unit_cargo[actions]
        u_sat = is_unit & self._unit_sat[actions]
        u_rec = is_unit & self._unit_rec[actions]
        u_probe = is_unit & self._unit_probe[actions]
        u_col = is_unit & self._unit_colony[actions]
        u_def = is_unit & self._unit_defense[actions]
        u_comb = is_unit & ~(u_cargo | u_sat | u_rec | u_probe | u_col | u_def)
        missed_tech_pen = torch.where(core_tech_ready & (~prev_threat), -0.14, 0.0)

        self.cargos = torch.where(u_cargo, self.cargos + 4, self.cargos)
        rewards = torch.where(u_cargo, rewards + torch.where(self.cargos <= 40, 0.14, -0.12) + missed_tech_pen, rewards)

        self.solar_satellites = torch.where(u_sat, self.solar_satellites + 3, self.solar_satellites)
        rewards = torch.where(u_sat, rewards + torch.where(prev_energy < 0.0, 0.30, -0.10), rewards)

        self.recyclers = torch.where(u_rec, self.recyclers + 3, self.recyclers)
        rewards = torch.where(u_rec, rewards + torch.where(self.recyclers <= 24, 0.12, -0.12) + missed_tech_pen, rewards)

        self.probes = torch.where(u_probe, self.probes + 5, self.probes)
        rewards = torch.where(u_probe, rewards + torch.where(self.probes <= 25, 0.10, -0.14) + missed_tech_pen, rewards)

        can_expand = u_col & (self.planet_count < max_pl)
        rewards = torch.where(can_expand, rewards + 0.45, rewards)
        self.planet_count = torch.where(can_expand, self.planet_count + 1, self.planet_count)
        self.colony_warmup = torch.where(can_expand, (self.colony_warmup + 0.85).clamp(max=10.0), self.colony_warmup)

        # Defense anti-spam
        def_over = self.defenses >= target_def
        def_ratio = 1.0 - (self.defenses.float() / target_def.clamp(min=1).float())
        def_base = torch.where((self.sub_type == 0) | prev_threat, 0.16, 0.08) * def_ratio
        def_opp = torch.where((econ_lvl < 10.0) & econ_or_tech_ready, -0.15, 0.0) + missed_tech_pen
        def_r = torch.where(def_over, -0.18, def_base + def_opp)
        rewards = torch.where(u_def, rewards + def_r, rewards)
        self.defenses = torch.where(u_def, self.defenses + 4, self.defenses)

        # Combat ship anti-spam
        comb_over = self.combat_ships >= target_combat
        comb_ratio = 1.0 - (self.combat_ships.float() / target_combat.clamp(min=1).float())
        comb_base = torch.where(self.profile == 1, 0.20, 0.10) * comb_ratio
        comb_opp = torch.where((econ_lvl < 10.0) & econ_or_tech_ready, -0.15, 0.0) + missed_tech_pen
        comb_r = torch.where(comb_over, -0.18, comb_base + comb_opp)
        rewards = torch.where(u_comb, rewards + comb_r, rewards)
        self.combat_ships = torch.where(u_comb, self.combat_ships + 4, self.combat_ships)

        # Hourly production gain (MSU-weighted) & post-action energy balance shaping in one shared pass
        ne_max, ne_used, new_energy, nm_pow, nc_pow, nd_pow, _, _, _ = self._energy_and_mine_pows()
        npm, npc, npd = self._hourly_prod_from_energy(ne_max, ne_used, new_energy, nm_pow, nc_pow, nd_pow, 100.0)
        new_prod = npm + 1.5 * npc + 2.5 * npd
        prod_gain = (new_prod - prev_prod).clamp(min=0.0) / prev_prod.clamp(min=1000.0)
        rewards = rewards + (prod_gain * 4.5).clamp(max=2.0)

        is_pow = self._power_mask[actions]
        e_delta = torch.where(
            (prev_energy < 40.0) & is_pow,
            0.48,
            torch.where(
                (prev_energy >= 300.0) & is_pow,
                -0.12,
                torch.where((new_energy < 0.0) & (~is_pow), -0.45, 0.0),
            ),
        )
        rewards = rewards + e_delta

        # Combine final reward for save vs invalid vs executed action (pure macro reward; strategy RL tracked via self.last_st_reward)
        final_rewards = torch.where(
            is_save,
            save_reward,
            torch.where(~was_valid, -0.20, rewards),
        )
        return final_rewards


# Sanity helper to avoid unused math import linting if called dynamically
_EPS = math.e
