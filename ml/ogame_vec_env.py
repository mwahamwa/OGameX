"""GPU-vectorized 194-feature / 55-action OGame v11 Physics v2 RL environment (`TorchOGameVecEnv`).

Exact batched tensor equivalent of `ml/ogame_sim.py` designed to execute tens of
millions of OGame simulation hours entirely in PyTorch GPU/CPU tensors without
Python per-planet loops or CPU-GPU synchronizations.
"""

from __future__ import annotations

import math

import torch
import torch.nn.functional as F

from ogame_sim import (
    BASE_FEATURE_DIM,
    BUILDING_PRICES,
    CUSTOM_SHIP_PRICE,
    FEATURE_DIM,
    LIFEFORM_PRICES,
    MACRO_ACTION_DIM,
    ORION_PRICES,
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
    for idx, (m, c, d, fac) in LIFEFORM_PRICES.items():
        bm[idx], bc[idx], bd[idx], bfac[idx] = m, c, d, fac
    for idx, (m, c, d, fac) in ORION_PRICES.items():
        bm[idx], bc[idx], bd[idx], bfac[idx] = m, c, d, fac
    if MACRO_ACTION_DIM > 59:
        bm[59], bc[59], bd[59], bfac[59] = CUSTOM_SHIP_PRICE[0], CUSTOM_SHIP_PRICE[1], CUSTOM_SHIP_PRICE[2], 1.0

    return bm, bc, bd, bfac


class TorchOGameVecEnv:
    """Batched PyTorch tensor OGame v11 Physics v2 environment mirroring `SimPlanetState` 1:1."""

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
        unit_busy_h: torch.Tensor | None = None,
        pending_bld_action: torch.Tensor | None = None,
        pending_res_action: torch.Tensor | None = None,
        fleet_power: torch.Tensor | None = None,
        cargo_capacity: torch.Tensor | None = None,
        defense_power: torch.Tensor | None = None,
        has_lifeform: torch.Tensor | None = None,
        lf_pop_lvl: torch.Tensor | None = None,
        lf_unlocked_slots: torch.Tensor | None = None,
        lf_econ_lvl: torch.Tensor | None = None,
        lf_tech_econ_lvl: torch.Tensor | None = None,
        lf_tech_fleet_lvl: torch.Tensor | None = None,
        lunar_base: torch.Tensor | None = None,
        sensor_phalanx: torch.Tensor | None = None,
        jump_gate: torch.Tensor | None = None,
        empire_moon_count: torch.Tensor | None = None,
        account_points: torch.Tensor | None = None,
        overflow_waste_eq: torch.Tensor | None = None,
        raid_loot_eq: torch.Tensor | None = None,
        raid_loss_eq: torch.Tensor | None = None,
        ias_lvl: torch.Tensor | None = None,
        orion_lithium: torch.Tensor | None = None,
        orion_cc_lvl: torch.Tensor | None = None,
        orion_cc_busy: torch.Tensor | None = None,
        orion_anomalies_ready: torch.Tensor | None = None,
        in_active_war: torch.Tensor | None = None,
        alliance_class: torch.Tensor | None = None,
        war_enemy_in_range: torch.Tensor | None = None,
        war_enemy_fleet_ratio: torch.Tensor | None = None,
        ally_under_attack: torch.Tensor | None = None,
        open_acs_union_available: torch.Tensor | None = None,
        war_damage_balance: torch.Tensor | None = None,
        target_is_war_enemy: torch.Tensor | None = None,
        planet_slot: torch.Tensor | None = None,
        empire_resource_surplus: torch.Tensor | None = None,
        sector_threat_density: torch.Tensor | None = None,
        event_research_speed: torch.Tensor | None = None,
        event_combat_debris_moon: torch.Tensor | None = None,
        event_expedition: torch.Tensor | None = None,
        has_custom_blueprint: torch.Tensor | None = None,
        pvp_orion_active: torch.Tensor | None = None,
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
            empire_avg_econ if empire_avg_econ is not None else torch.zeros(batch_size, dtype=torch.float32, device=device)
        )
        self.heavy_combat_ratio = (
            heavy_combat_ratio if heavy_combat_ratio is not None else torch.zeros(batch_size, dtype=torch.float32, device=device)
        )
        self.colony_warmup = (
            colony_warmup if colony_warmup is not None else torch.zeros(batch_size, dtype=torch.float32, device=device)
        )
        self.build_busy_h = (
            build_busy_h if build_busy_h is not None else (building_queue_fill.float() * 2.0)
        )
        self.research_busy_h = (
            research_busy_h if research_busy_h is not None else torch.where(research_busy, 2.0, 0.0)
        )
        self.unit_busy_h = (
            unit_busy_h if unit_busy_h is not None else unit_queue_fill.float()
        )
        self.pending_bld_action = (
            pending_bld_action if pending_bld_action is not None else torch.full((batch_size,), -1, dtype=torch.long, device=device)
        )
        self.pending_res_action = (
            pending_res_action if pending_res_action is not None else torch.full((batch_size,), -1, dtype=torch.long, device=device)
        )
        self.fleet_power = (
            fleet_power if fleet_power is not None else (combat_ships.float() * 12.0)
        )
        self.cargo_capacity = (
            cargo_capacity if cargo_capacity is not None else (cargos.float() * 15.0)
        )
        self.defense_power = (
            defense_power if defense_power is not None else (defenses.float() * 6.0)
        )
        self.has_lifeform = (
            (has_lifeform & (~is_moon))
            if has_lifeform is not None
            else torch.zeros(batch_size, dtype=torch.bool, device=device)
        )
        self.lf_pop_lvl = (
            lf_pop_lvl if lf_pop_lvl is not None else torch.zeros(batch_size, dtype=torch.long, device=device)
        )
        self.lf_unlocked_slots = (
            torch.where(self.has_lifeform, lf_unlocked_slots.clamp(0, 18), torch.zeros_like(self.lf_pop_lvl))
            if lf_unlocked_slots is not None
            else torch.where(self.has_lifeform, self.lf_pop_lvl.clamp(0, 18), torch.zeros_like(self.lf_pop_lvl))
        )
        self.lf_econ_lvl = (
            lf_econ_lvl if lf_econ_lvl is not None else torch.zeros(batch_size, dtype=torch.long, device=device)
        )
        self.lf_tech_econ_lvl = (
            lf_tech_econ_lvl if lf_tech_econ_lvl is not None else torch.zeros(batch_size, dtype=torch.long, device=device)
        )
        self.lf_tech_fleet_lvl = (
            lf_tech_fleet_lvl if lf_tech_fleet_lvl is not None else torch.zeros(batch_size, dtype=torch.long, device=device)
        )
        self.lunar_base = (
            lunar_base if lunar_base is not None else torch.zeros(batch_size, dtype=torch.long, device=device)
        )
        self.sensor_phalanx = (
            sensor_phalanx if sensor_phalanx is not None else torch.zeros(batch_size, dtype=torch.long, device=device)
        )
        self.jump_gate = (
            jump_gate if jump_gate is not None else torch.zeros(batch_size, dtype=torch.long, device=device)
        )
        self.empire_moon_count = (
            torch.where(is_moon, empire_moon_count.clamp(min=1), empire_moon_count)
            if empire_moon_count is not None
            else is_moon.long()
        )
        self.account_points = (
            account_points if account_points is not None else torch.zeros(batch_size, dtype=torch.float32, device=device)
        )
        self.overflow_waste_eq = (
            overflow_waste_eq if overflow_waste_eq is not None else torch.zeros(batch_size, dtype=torch.float32, device=device)
        )
        self.raid_loot_eq = (
            raid_loot_eq if raid_loot_eq is not None else torch.zeros(batch_size, dtype=torch.float32, device=device)
        )
        self.raid_loss_eq = (
            raid_loss_eq if raid_loss_eq is not None else torch.zeros(batch_size, dtype=torch.float32, device=device)
        )
        self.ias_lvl = (
            ias_lvl if ias_lvl is not None else torch.zeros(batch_size, dtype=torch.long, device=device)
        )
        self.orion_lithium = (
            orion_lithium if orion_lithium is not None else torch.zeros(batch_size, dtype=torch.float32, device=device)
        )
        self.orion_cc_lvl = (
            orion_cc_lvl if orion_cc_lvl is not None else torch.zeros(batch_size, dtype=torch.long, device=device)
        )
        self.orion_cc_busy = (
            orion_cc_busy if orion_cc_busy is not None else torch.zeros(batch_size, dtype=torch.bool, device=device)
        )
        self.orion_anomalies_ready = (
            orion_anomalies_ready if orion_anomalies_ready is not None else torch.zeros(batch_size, dtype=torch.long, device=device)
        )
        self.in_active_war = (
            in_active_war if in_active_war is not None else torch.zeros(batch_size, dtype=torch.bool, device=device)
        )
        self.alliance_class = (
            alliance_class if alliance_class is not None else torch.zeros(batch_size, dtype=torch.long, device=device)
        )
        self.war_enemy_in_range = (
            war_enemy_in_range if war_enemy_in_range is not None else torch.zeros(batch_size, dtype=torch.float32, device=device)
        )
        self.war_enemy_fleet_ratio = (
            war_enemy_fleet_ratio if war_enemy_fleet_ratio is not None else torch.zeros(batch_size, dtype=torch.float32, device=device)
        )
        self.ally_under_attack = (
            ally_under_attack if ally_under_attack is not None else torch.zeros(batch_size, dtype=torch.bool, device=device)
        )
        self.open_acs_union_available = (
            open_acs_union_available if open_acs_union_available is not None else torch.zeros(batch_size, dtype=torch.bool, device=device)
        )
        self.war_damage_balance = (
            war_damage_balance if war_damage_balance is not None else torch.zeros(batch_size, dtype=torch.float32, device=device)
        )
        self.target_is_war_enemy = (
            target_is_war_enemy if target_is_war_enemy is not None else torch.zeros(batch_size, dtype=torch.bool, device=device)
        )
        self.planet_slot = (
            planet_slot if planet_slot is not None else torch.full((batch_size,), 8, dtype=torch.long, device=device)
        )
        self.empire_resource_surplus = (
            empire_resource_surplus if empire_resource_surplus is not None else torch.zeros(batch_size, dtype=torch.float32, device=device)
        )
        self.sector_threat_density = (
            sector_threat_density if sector_threat_density is not None else torch.zeros(batch_size, dtype=torch.float32, device=device)
        )
        self.event_research_speed = (
            event_research_speed if event_research_speed is not None else torch.zeros(batch_size, dtype=torch.float32, device=device)
        )
        self.event_combat_debris_moon = (
            event_combat_debris_moon if event_combat_debris_moon is not None else torch.zeros(batch_size, dtype=torch.float32, device=device)
        )
        self.event_expedition = (
            event_expedition if event_expedition is not None else torch.zeros(batch_size, dtype=torch.float32, device=device)
        )
        self.has_custom_blueprint = (
            has_custom_blueprint if has_custom_blueprint is not None else torch.zeros(batch_size, dtype=torch.bool, device=device)
        )
        self.pvp_orion_active = (
            pvp_orion_active if pvp_orion_active is not None else torch.zeros(batch_size, dtype=torch.bool, device=device)
        )

        self.bm, self.bc, self.bd, self.bfac = _build_price_tables(device)
        self._high_roi_indices = torch.tensor([0, 1, 2, 13, 15, 49, 50], dtype=torch.long, device=device)
        self._moon_fac_indices = torch.tensor([8, 9, 52, 53, 54], dtype=torch.long, device=device)
        self._save_target_indices = torch.tensor(list(SAVE_TARGET_BUCKETS), dtype=torch.long, device=device)
        self._tech_soft_caps = torch.tensor([TECH_SOFT_CAPS[t] for t in TECH_NAMES], dtype=torch.long, device=device)

        self._unit_sc = self._unit_mask(["small_cargo"])
        self._unit_lc = self._unit_mask(["large_cargo"])
        self._unit_cargo = self._unit_mask(["small_cargo", "large_cargo"])
        self._unit_sat = self._unit_mask(["solar_satellite"])
        self._unit_rec = self._unit_mask(["recycler"])
        self._unit_probe = self._unit_mask(["espionage_probe"])
        self._unit_colony = self._unit_mask(["colony_ship"])
        self._unit_defense = self._unit_mask(
            ["rocket_launcher", "light_laser", "heavy_laser", "gauss_cannon", "plasma_turret"]
        )
        self.last_st_reward = torch.zeros(batch_size, dtype=torch.float32, device=device)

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
            unit_busy_h=torch.tensor([s.unit_busy_h for s in states], dtype=torch.float32, device=device),
            pending_bld_action=torch.tensor([s.pending_bld_action for s in states], dtype=torch.long, device=device),
            pending_res_action=torch.tensor([s.pending_res_action for s in states], dtype=torch.long, device=device),
            fleet_power=torch.tensor([s.fleet_power for s in states], dtype=torch.float32, device=device),
            cargo_capacity=torch.tensor([s.cargo_capacity for s in states], dtype=torch.float32, device=device),
            defense_power=torch.tensor([s.defense_power for s in states], dtype=torch.float32, device=device),
            has_lifeform=torch.tensor([s.has_lifeform for s in states], dtype=torch.bool, device=device),
            lf_pop_lvl=torch.tensor([s.lf_pop_lvl for s in states], dtype=torch.long, device=device),
            lf_unlocked_slots=torch.tensor([s.lf_unlocked_slots for s in states], dtype=torch.long, device=device),
            lf_econ_lvl=torch.tensor([s.lf_econ_lvl for s in states], dtype=torch.long, device=device),
            lf_tech_econ_lvl=torch.tensor([s.lf_tech_econ_lvl for s in states], dtype=torch.long, device=device),
            lf_tech_fleet_lvl=torch.tensor([s.lf_tech_fleet_lvl for s in states], dtype=torch.long, device=device),
            lunar_base=torch.tensor([s.lunar_base for s in states], dtype=torch.long, device=device),
            sensor_phalanx=torch.tensor([s.sensor_phalanx for s in states], dtype=torch.long, device=device),
            jump_gate=torch.tensor([s.jump_gate for s in states], dtype=torch.long, device=device),
            empire_moon_count=torch.tensor([s.empire_moon_count for s in states], dtype=torch.long, device=device),
            account_points=torch.tensor([s.account_points for s in states], dtype=torch.float32, device=device),
            overflow_waste_eq=torch.tensor([s.overflow_waste_eq for s in states], dtype=torch.float32, device=device),
            raid_loot_eq=torch.tensor([s.raid_loot_eq for s in states], dtype=torch.float32, device=device),
            raid_loss_eq=torch.tensor([s.raid_loss_eq for s in states], dtype=torch.float32, device=device),
            ias_lvl=torch.tensor([s.ias_lvl for s in states], dtype=torch.long, device=device),
            orion_lithium=torch.tensor([s.orion_lithium for s in states], dtype=torch.float32, device=device),
            orion_cc_lvl=torch.tensor([s.orion_cc_lvl for s in states], dtype=torch.long, device=device),
            orion_cc_busy=torch.tensor([s.orion_cc_busy for s in states], dtype=torch.bool, device=device),
            orion_anomalies_ready=torch.tensor([s.orion_anomalies_ready for s in states], dtype=torch.long, device=device),
            in_active_war=torch.tensor([s.in_active_war for s in states], dtype=torch.bool, device=device),
            alliance_class=torch.tensor([s.alliance_class for s in states], dtype=torch.long, device=device),
            war_enemy_in_range=torch.tensor([s.war_enemy_in_range for s in states], dtype=torch.float32, device=device),
            war_enemy_fleet_ratio=torch.tensor([s.war_enemy_fleet_ratio for s in states], dtype=torch.float32, device=device),
            ally_under_attack=torch.tensor([s.ally_under_attack for s in states], dtype=torch.bool, device=device),
            open_acs_union_available=torch.tensor([s.open_acs_union_available for s in states], dtype=torch.bool, device=device),
            war_damage_balance=torch.tensor([s.war_damage_balance for s in states], dtype=torch.float32, device=device),
            target_is_war_enemy=torch.tensor([s.target_is_war_enemy for s in states], dtype=torch.bool, device=device),
            planet_slot=torch.tensor([s.planet_slot for s in states], dtype=torch.long, device=device),
            empire_resource_surplus=torch.tensor([s.empire_resource_surplus for s in states], dtype=torch.float32, device=device),
            sector_threat_density=torch.tensor([s.sector_threat_density for s in states], dtype=torch.float32, device=device),
            event_research_speed=torch.tensor([s.event_research_speed for s in states], dtype=torch.float32, device=device),
            event_combat_debris_moon=torch.tensor([s.event_combat_debris_moon for s in states], dtype=torch.float32, device=device),
            event_expedition=torch.tensor([s.event_expedition for s in states], dtype=torch.float32, device=device),
            has_custom_blueprint=torch.tensor([s.has_custom_blueprint for s in states], dtype=torch.bool, device=device),
            pvp_orion_active=torch.tensor([s.pvp_orion_active for s in states], dtype=torch.bool, device=device),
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
            unit_busy_h=self.unit_busy_h.repeat_interleave(k, dim=0),
            pending_bld_action=self.pending_bld_action.repeat_interleave(k, dim=0),
            pending_res_action=self.pending_res_action.repeat_interleave(k, dim=0),
            fleet_power=self.fleet_power.repeat_interleave(k, dim=0),
            cargo_capacity=self.cargo_capacity.repeat_interleave(k, dim=0),
            defense_power=self.defense_power.repeat_interleave(k, dim=0),
            has_lifeform=self.has_lifeform.repeat_interleave(k, dim=0),
            lf_pop_lvl=self.lf_pop_lvl.repeat_interleave(k, dim=0),
            lf_unlocked_slots=self.lf_unlocked_slots.repeat_interleave(k, dim=0),
            lf_econ_lvl=self.lf_econ_lvl.repeat_interleave(k, dim=0),
            lf_tech_econ_lvl=self.lf_tech_econ_lvl.repeat_interleave(k, dim=0),
            lf_tech_fleet_lvl=self.lf_tech_fleet_lvl.repeat_interleave(k, dim=0),
            lunar_base=self.lunar_base.repeat_interleave(k, dim=0),
            sensor_phalanx=self.sensor_phalanx.repeat_interleave(k, dim=0),
            jump_gate=self.jump_gate.repeat_interleave(k, dim=0),
            empire_moon_count=self.empire_moon_count.repeat_interleave(k, dim=0),
            account_points=self.account_points.repeat_interleave(k, dim=0),
            overflow_waste_eq=self.overflow_waste_eq.repeat_interleave(k, dim=0),
            raid_loot_eq=self.raid_loot_eq.repeat_interleave(k, dim=0),
            raid_loss_eq=self.raid_loss_eq.repeat_interleave(k, dim=0),
            ias_lvl=self.ias_lvl.repeat_interleave(k, dim=0),
            orion_lithium=self.orion_lithium.repeat_interleave(k, dim=0),
            orion_cc_lvl=self.orion_cc_lvl.repeat_interleave(k, dim=0),
            orion_cc_busy=self.orion_cc_busy.repeat_interleave(k, dim=0),
            orion_anomalies_ready=self.orion_anomalies_ready.repeat_interleave(k, dim=0),
            in_active_war=self.in_active_war.repeat_interleave(k, dim=0),
            alliance_class=self.alliance_class.repeat_interleave(k, dim=0),
            war_enemy_in_range=self.war_enemy_in_range.repeat_interleave(k, dim=0),
            war_enemy_fleet_ratio=self.war_enemy_fleet_ratio.repeat_interleave(k, dim=0),
            ally_under_attack=self.ally_under_attack.repeat_interleave(k, dim=0),
            open_acs_union_available=self.open_acs_union_available.repeat_interleave(k, dim=0),
            war_damage_balance=self.war_damage_balance.repeat_interleave(k, dim=0),
            target_is_war_enemy=self.target_is_war_enemy.repeat_interleave(k, dim=0),
            planet_slot=self.planet_slot.repeat_interleave(k, dim=0),
            empire_resource_surplus=self.empire_resource_surplus.repeat_interleave(k, dim=0),
            sector_threat_density=self.sector_threat_density.repeat_interleave(k, dim=0),
            event_research_speed=self.event_research_speed.repeat_interleave(k, dim=0),
            event_combat_debris_moon=self.event_combat_debris_moon.repeat_interleave(k, dim=0),
            event_expedition=self.event_expedition.repeat_interleave(k, dim=0),
            has_custom_blueprint=self.has_custom_blueprint.repeat_interleave(k, dim=0),
            pvp_orion_active=self.pvp_orion_active.repeat_interleave(k, dim=0),
        )

    @classmethod
    def random_curriculum(
        cls,
        batch_size: int,
        device: torch.device,
        generator: torch.Generator | None = None,
    ) -> TorchOGameVecEnv:
        """Sample unified 4-tier + Lifeforms + Moons curriculum directly on device."""
        b = batch_size
        kw = {"device": device, "generator": generator}
        tier_draw = torch.rand(b, **kw)
        tier = torch.where(
            tier_draw < 0.25,
            0,
            torch.where(tier_draw < 0.50, 1, torch.where(tier_draw < 0.75, 2, 3)),
        )

        profile = torch.randint(0, 3, (b,), **kw)
        sub_type = torch.randint(0, 3, (b,), **kw)
        character_class = torch.randint(0, 4, (b,), **kw)
        # 8% moons (including fresh 1-field moons & mid/late moons)
        is_moon = torch.rand(b, **kw) < 0.08
        max_temp = torch.randint(-80, 121, (b,), **kw).float()
        max_fields = torch.randint(150, 260, (b,), **kw)

        levels = torch.zeros((b, 13), dtype=torch.long, device=device)
        r0 = torch.rand(b, **kw)
        r1 = torch.rand(b, **kw)
        r2 = torch.rand(b, **kw)
        tier_floor = torch.where(tier == 0, 0, torch.where(tier == 1, 8, torch.where(tier == 2, 20, 28)))
        tier_cap = torch.where(tier == 0, 9, torch.where(tier == 1, 21, torch.where(tier == 2, 32, 36)))
        span = (tier_cap - tier_floor).clamp(min=1).float()
        levels[:, 0] = (tier_floor + (r0 * span).long()).clamp(min=0)
        levels[:, 1] = ((tier_floor.float() * 0.85).long() + (r1 * span * 0.9).long()).clamp(min=0)
        levels[:, 2] = ((tier_floor.float() * 0.70).long() + (r2 * span * 0.8).long()).clamp(min=0)

        sol_offset = torch.randint(-1, 5, (b,), **kw)
        sol_correlated = (levels[:, 0] + sol_offset).clamp(min=1, max=35)
        fusion_transition = (tier == 3) & (torch.rand(b, **kw) < 0.50)
        sol_fusion_mode = torch.randint(18, 26, (b,), **kw)
        levels[:, 3] = torch.where(fusion_transition, sol_fusion_mode, sol_correlated)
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
        levels[:, 11] = torch.where(
            tier == 3,
            torch.randint(3, 7, (b,), **kw),
            torch.where(tier == 2, torch.randint(1, 5, (b,), **kw), torch.where(tier == 1, torch.randint(0, 3, (b,), **kw), 0)),
        )
        levels[:, 12] = torch.where(
            (tier == 3) & (~is_moon),
            torch.randint(1, 5, (b,), **kw),
            torch.where((tier == 2) & (~is_moon), torch.randint(0, 4, (b,), **kw), 0),
        )

        # Moon facilities & anti-deadlock field geometry
        lunar_base = torch.where(is_moon, torch.where(torch.rand(b, **kw) < 0.35, 0, torch.randint(1, 7, (b,), **kw)), 0)
        sensor_phalanx = torch.where(is_moon & (lunar_base >= 1), torch.randint(0, 5, (b,), **kw), 0)
        jump_gate = torch.where(is_moon & (lunar_base >= 2) & (torch.rand(b, **kw) < 0.15), 1, 0)
        empire_moon_count = torch.where(
            is_moon,
            torch.randint(1, 5, (b,), **kw),
            torch.where(tier >= 2, torch.randint(0, 4, (b,), **kw), 0),
        )
        # Zero non-moon buildings on moons, cap moon robot/shipyard cleanly
        for col in (0, 1, 2, 3, 4, 5, 6, 7, 10, 11, 12):
            levels[:, col] = torch.where(is_moon, 0, levels[:, col])
        levels[:, 8] = torch.where(is_moon, torch.where(lunar_base == 0, 0, torch.randint(0, 7, (b,), **kw)), levels[:, 8])
        levels[:, 9] = torch.where(is_moon, torch.where(lunar_base == 0, 0, torch.randint(0, 5, (b,), **kw)), levels[:, 9])

        techs = torch.zeros((b, len(TECH_NAMES)), dtype=torch.long, device=device)
        tech_floor = torch.where(tier == 0, 0, torch.where(tier == 1, 2, torch.where(tier == 2, 7, 11)))
        tech_cap = torch.where(tier == 0, 5, torch.where(tier == 1, 10, torch.where(tier == 2, 16, 21)))
        tech_span = (tech_cap - tech_floor).clamp(min=1).float()
        for t_idx in range(len(TECH_NAMES)):
            techs[:, t_idx] = tech_floor + (torch.rand(b, **kw) * tech_span).long()
        techs[:, 1] = torch.where(tier == 3, techs[:, 1].clamp(min=13), techs[:, 1])
        techs[:, 3] = torch.where(tier == 3, techs[:, 3].clamp(min=12), techs[:, 3])
        techs[:, 13] = torch.where(is_moon, torch.randint(5, 11, (b,), **kw), techs[:, 13])
        techs[:, 14] = torch.where(tier == 3, torch.randint(3, 8, (b,), **kw), torch.where(tier == 2, torch.randint(1, 5, (b,), **kw), 0))

        bqueue_fill = torch.where(torch.rand(b, **kw) < 0.80, 0, 1)
        bqueue_fill = torch.where(is_moon & (lunar_base == 0), 0, bqueue_fill)
        used_planet = levels[:, :13].sum(dim=1) + bqueue_fill
        used_moon = levels[:, 8] + levels[:, 9] + lunar_base + sensor_phalanx + jump_gate
        tight_late = (~is_moon) & (
            ((tier == 3) & (torch.rand(b, **kw) < 0.80))
            | ((tier == 2) & (torch.rand(b, **kw) < 0.45))
        )
        tight_fields = used_planet + torch.randint(1, 6, (b,), **kw)
        normal_fields = torch.maximum(max_fields, used_planet + torch.randint(10, 45, (b,), **kw))
        planet_fields = torch.where(tight_late, tight_fields, normal_fields)
        moon_fields = torch.where(
            lunar_base == 0,
            torch.ones_like(lunar_base),
            torch.maximum(1 + lunar_base * 3, used_moon + torch.randint(1, 5, (b,), **kw)),
        )
        max_fields = torch.where(is_moon, moon_fields, planet_fields)

        # Lifeforms state (~85% of non-moon planets across all tiers)
        has_lifeform = (~is_moon) & (torch.rand(b, **kw) < 0.85)
        lf_pop_lvl = torch.where(
            has_lifeform,
            torch.where(
                tier == 0,
                torch.randint(0, 6, (b,), **kw),
                torch.where(tier == 1, torch.randint(2, 12, (b,), **kw), torch.randint(6, 19, (b,), **kw)),
            ),
            0,
        )
        lf_unlocked_slots = lf_pop_lvl.clamp(0, 18)
        lf_econ_lvl = torch.where(
            has_lifeform,
            torch.where(tier == 0, torch.randint(0, 3, (b,), **kw), torch.where(tier == 1, torch.randint(0, 8, (b,), **kw), torch.randint(2, 16, (b,), **kw))),
            0,
        )
        lf_tech_econ_lvl = torch.where(
            has_lifeform & (lf_unlocked_slots >= 2),
            torch.where(tier <= 1, torch.randint(0, 5, (b,), **kw), torch.randint(1, 12, (b,), **kw)),
            0,
        )
        lf_tech_fleet_lvl = torch.where(
            has_lifeform & (lf_unlocked_slots >= 4),
            torch.where(tier <= 1, torch.randint(0, 4, (b,), **kw), torch.randint(0, 10, (b,), **kw)),
            0,
        )

        # Resource distributions
        res_scale = torch.where(
            tier == 0,
            18000.0,
            torch.where(tier == 1, 160000.0, torch.where(tier == 2, 800000.0, 8000000.0)),
        )
        m_cap_cur = (5000.0 * torch.floor(2.5 * torch.exp(20.0 * levels[:, 5].float() / 33.0))).clamp(min=10000.0)
        c_cap_cur = (5000.0 * torch.floor(2.5 * torch.exp(20.0 * levels[:, 6].float() / 33.0))).clamp(min=10000.0)
        d_cap_cur = (5000.0 * torch.floor(2.5 * torch.exp(20.0 * levels[:, 7].float() / 33.0))).clamp(min=10000.0)
        rich_late = (~is_moon) & (tier >= 2) & (torch.rand(b, **kw) < 0.75)
        fill_r = 0.45 + torch.rand(b, **kw) * 0.50
        metal = torch.where(
            is_moon,
            (0.05 + torch.rand(b, **kw) * 4.0) * 1_200_000.0,
            torch.where(rich_late, m_cap_cur * fill_r, (0.1 + torch.rand(b, **kw) * 1.4) * res_scale),
        )
        crystal = torch.where(
            is_moon,
            (0.05 + torch.rand(b, **kw) * 4.0) * 2_000_000.0,
            torch.where(rich_late, c_cap_cur * fill_r * 0.85, (0.1 + torch.rand(b, **kw) * 1.1) * (res_scale * 0.55)),
        )
        deut = torch.where(
            is_moon,
            (0.05 + torch.rand(b, **kw) * 4.0) * 1_000_000.0,
            torch.where(rich_late, d_cap_cur * fill_r * 0.70, (0.05 + torch.rand(b, **kw) * 0.9) * (res_scale * 0.28)),
        )

        astro = techs[:, 0]
        max_pl = 1 + torch.div(astro + 1, 2, rounding_mode="floor")
        planet_count = (torch.rand(b, **kw) * max_pl.float()).long().clamp(min=1)

        cargos = torch.where(tier == 3, torch.randint(50, 15000, (b,), **kw), torch.where(tier >= 1, torch.randint(0, 250, (b,), **kw), torch.randint(0, 5, (b,), **kw)))
        combat_ships = torch.where(tier == 3, torch.randint(40, 6000, (b,), **kw), torch.where(tier >= 1, torch.randint(0, 220, (b,), **kw), torch.randint(0, 6, (b,), **kw)))
        defenses = torch.where(tier == 3, torch.randint(50, 2500, (b,), **kw), torch.where(tier >= 1, torch.randint(0, 240, (b,), **kw), torch.randint(0, 10, (b,), **kw)))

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
            unit_queue_fill=torch.where(torch.rand(b, **kw) < 0.75, 0, torch.randint(1, 3, (b,), **kw)),
            research_busy=torch.rand(b, **kw) < 0.20,
            incoming_threat=torch.rand(b, **kw) < 0.08,
            metal=metal,
            crystal=crystal,
            deut=deut,
            levels=levels,
            techs=techs,
            solar_satellites=torch.where(
                is_moon,
                0,
                torch.where(tier == 3, torch.randint(150, 450, (b,), **kw), torch.where(tier == 2, torch.randint(80, 300, (b,), **kw), torch.where(tier == 1, torch.randint(0, 45, (b,), **kw), 0))),
            ),
            crawlers=torch.where((~is_moon) & (tier >= 2), torch.randint(0, 120, (b,), **kw), 0),
            cargos=cargos,
            combat_ships=combat_ships,
            defenses=defenses,
            recyclers=torch.where(tier >= 1, torch.randint(0, 150, (b,), **kw), 0),
            probes=torch.randint(0, 60, (b,), **kw),
            empire_avg_econ=((levels[:, 0] + levels[:, 1] + levels[:, 2]).float() / 3.0) * (0.65 + torch.rand(b, **kw) * 0.85),
            heavy_combat_ratio=torch.where(tier >= 2, torch.rand(b, **kw) * 0.8, 0.0),
            colony_warmup=torch.where(planet_count > 1, torch.rand(b, **kw) * 1.2, 0.0),
            has_lifeform=has_lifeform,
            lf_pop_lvl=lf_pop_lvl,
            lf_unlocked_slots=lf_unlocked_slots,
            lf_econ_lvl=lf_econ_lvl,
            lf_tech_econ_lvl=lf_tech_econ_lvl,
            lf_tech_fleet_lvl=lf_tech_fleet_lvl,
            lunar_base=lunar_base,
            sensor_phalanx=sensor_phalanx,
            jump_gate=jump_gate,
            empire_moon_count=empire_moon_count,
            ias_lvl=torch.where(
                is_moon,
                0,
                torch.where(tier == 0, 0, torch.where(tier == 1, torch.randint(0, 4, (b,), **kw), torch.randint(0, 12, (b,), **kw))),
            ),
            orion_lithium=torch.where(tier >= 1, torch.rand(b, **kw) * 500_000.0, 0.0),
            orion_cc_lvl=torch.where(
                is_moon,
                0,
                torch.where(tier <= 1, torch.randint(0, 3, (b,), **kw), torch.randint(0, 15, (b,), **kw)),
            ),
            orion_cc_busy=torch.rand(b, **kw) < 0.05,
            orion_anomalies_ready=torch.where(tier >= 1, torch.randint(0, 4, (b,), **kw), 0),
            in_active_war=(in_war := (torch.rand(b, **kw) < 0.30)),
            alliance_class=torch.randint(1, 4, (b,), **kw),
            war_enemy_in_range=torch.where(in_war, torch.rand(b, **kw), 0.0),
            war_enemy_fleet_ratio=torch.where(in_war, torch.rand(b, **kw) * 1.2, 0.0),
            ally_under_attack=torch.rand(b, **kw) < torch.where(in_war, 0.25, 0.05),
            open_acs_union_available=torch.rand(b, **kw) < torch.where(in_war, 0.30, 0.06),
            war_damage_balance=torch.where(in_war, torch.rand(b, **kw) * 2.0 - 1.0, 0.0),
            target_is_war_enemy=torch.zeros(b, dtype=torch.bool, device=device),
            planet_slot=torch.randint(1, 16, (b,), **kw),
            empire_resource_surplus=torch.where(planet_count > 1, torch.rand(b, **kw) * 1.1, 0.0),
            sector_threat_density=torch.where(in_war, 0.25 + torch.rand(b, **kw) * 0.75, torch.rand(b, **kw) * 0.35),
            event_research_speed=torch.where(torch.rand(b, **kw) < 0.15, torch.rand(b, **kw) * 0.75, 0.0),
            event_combat_debris_moon=torch.where(torch.rand(b, **kw) < 0.15, torch.rand(b, **kw) * 1.2, 0.0),
            event_expedition=torch.where(torch.rand(b, **kw) < 0.15, torch.rand(b, **kw) * 1.0, 0.0),
            has_custom_blueprint=(tier >= 2) & (torch.rand(b, **kw) < 0.20),
            pvp_orion_active=(tier >= 1) & (torch.rand(b, **kw) < 0.25),
        )

    def storage_cap(self, lvl: torch.Tensor) -> torch.Tensor:
        return 5000.0 * torch.floor(2.5 * torch.exp((20.0 * lvl.float()) / 33.0))

    def sat_energy_each(self) -> torch.Tensor:
        return torch.floor((self.max_temp + 140.0) / 6.0).clamp(min=1.0)

    def _lifeform_bonuses(self) -> tuple[torch.Tensor, torch.Tensor, torch.Tensor, torch.Tensor]:
        active = (self.has_lifeform & (~self.is_moon)).float()
        eb = self.lf_econ_lvl.float()
        te = self.lf_tech_econ_lvl.float()
        tf = self.lf_tech_fleet_lvl.float()
        return (
            (0.015 * eb + 0.022 * te) * active,
            (0.014 * eb + 0.020 * te) * active,
            (0.012 * eb + 0.018 * te) * active,
            (0.030 * tf) * active,
        )

    def _energy_and_mine_pows(
        self, speed: float = SIM_SPEED
    ) -> tuple[
        torch.Tensor,
        torch.Tensor,
        torch.Tensor,
        torch.Tensor,
        torch.Tensor,
        torch.Tensor,
        torch.Tensor,
        torch.Tensor,
    ]:
        non_moon = (~self.is_moon).float()
        m = self.levels[:, 0].float()
        c = self.levels[:, 1].float()
        d = self.levels[:, 2].float()
        m_pow = m * (1.1 ** m)
        c_pow = c * (1.1 ** c)
        d_pow = d * (1.1 ** d)

        s = self.levels[:, 3].float()
        f = self.levels[:, 4].float()
        e_tech = self.techs[:, 1].float()
        deut_temp = (1.36 - 0.004 * (self.max_temp - 20.0)).clamp(0.2, 1.5)
        fusion_deut_h = torch.where(f > 0.0, 10.0 * f * (1.1 ** f) * speed, 0.0)
        pd_base = 10.0 * d_pow * deut_temp * speed
        fusion_online = (~self.is_moon) & (f > 0.0) & ((self.deut + pd_base) >= (fusion_deut_h * 0.5))

        solar = 20.0 * s * (1.1 ** s)
        fusion = torch.where(fusion_online, 30.0 * f * ((1.05 + 0.01 * e_tech) ** f), 0.0)
        sats = self.solar_satellites.float() * self.sat_energy_each()
        e_max = (solar + fusion + sats) * non_moon
        e_used = (10.0 * m_pow + 10.0 * c_pow + 20.0 * d_pow) * non_moon
        eb = e_max - e_used
        return e_max, e_used, eb, m_pow, c_pow, d_pow, deut_temp, fusion_online

    def energy_max(self, speed: float = SIM_SPEED) -> torch.Tensor:
        return self._energy_and_mine_pows(speed)[0]

    def energy_used(self) -> torch.Tensor:
        return self._energy_and_mine_pows()[1]

    def energy_balance(self, speed: float = SIM_SPEED) -> torch.Tensor:
        return self._energy_and_mine_pows(speed)[2]

    def max_planets(self) -> torch.Tensor:
        return 1 + torch.div(self.techs[:, 0] + 1, 2, rounding_mode="floor")

    def fleet_slots_max(self) -> torch.Tensor:
        bonus = torch.where(self.character_class == 2, 2, 0)
        return (1 + self.techs[:, 3] + bonus).float()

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
        deut_temp: torch.Tensor,
        fusion_online: torch.Tensor,
        lf_m: torch.Tensor,
        lf_c: torch.Tensor,
        lf_d: torch.Tensor,
        speed: float = SIM_SPEED,
        single_planet: bool = False,
    ) -> tuple[torch.Tensor, torch.Tensor, torch.Tensor]:
        factor = torch.where(eb >= 0.0, 1.0, (e_max / e_used.clamp(min=1.0)).clamp(min=0.1))
        plasma = self.techs[:, 2].float()
        coll_add = torch.where(self.character_class == 1, 0.25, 0.0)
        trader_add = torch.where(self.alliance_class == 2, 0.05, 0.0)
        cc_add = 0.002 * self.orion_cc_lvl.clamp(0, 100).float()
        if single_planet:
            colony_mult = torch.ones_like(eb)
        else:
            eff_colonies = ((self.planet_count - 1).clamp(min=0).float() - self.colony_warmup.clamp(min=0.0)).clamp(min=0.0, max=12.0)
            colony_mult = 1.0 + 0.45 * eff_colonies
        f = self.levels[:, 4].float()
        fusion_deut = torch.where(fusion_online, 10.0 * f * (1.1 ** f) * speed, 0.0)
        pm = (30.0 * m_pow * factor * (1.0 + 0.01 * plasma + coll_add + trader_add + cc_add + lf_m) + 30.0) * speed * colony_mult
        pc = (20.0 * c_pow * factor * (1.0 + 0.0066 * plasma + coll_add + trader_add + cc_add + lf_c) + 15.0) * speed * colony_mult
        pd_gross = (10.0 * d_pow * factor * (1.0 + 0.0033 * plasma + coll_add + trader_add + cc_add + lf_d) * deut_temp) * speed
        pd = (pd_gross - fusion_deut).clamp(min=0.0) * colony_mult
        non_moon = (~self.is_moon).float()
        return pm * non_moon, pc * non_moon, pd * non_moon

    def hourly_prod(self, speed: float = SIM_SPEED, single_planet: bool = False) -> tuple[torch.Tensor, torch.Tensor, torch.Tensor]:
        e_max, e_used, eb, m_pow, c_pow, d_pow, deut_temp, fusion_online = self._energy_and_mine_pows(speed)
        lf_m, lf_c, lf_d, _ = self._lifeform_bonuses()
        return self._hourly_prod_from_energy(
            e_max, e_used, eb, m_pow, c_pow, d_pow, deut_temp, fusion_online, lf_m, lf_c, lf_d,
            speed=speed, single_planet=single_planet,
        )

    def used_fields(self) -> torch.Tensor:
        planet_used = self.levels[:, :13].sum(dim=1)
        moon_used = self.levels[:, 8] + self.levels[:, 9] + self.lunar_base + self.sensor_phalanx + self.jump_gate
        return torch.where(self.is_moon, moon_used, planet_used)

    def all_action_costs(self) -> tuple[torch.Tensor, torch.Tensor, torch.Tensor]:
        b = self.batch_size
        exps_28 = torch.cat([self.levels.clamp(min=0, max=50).float(), self.techs.clamp(min=0, max=30).float()], dim=1)
        mult_28 = self.bfac[:28].unsqueeze(0) ** exps_28
        lf_exps = torch.stack(
            [
                self.lf_pop_lvl.clamp(0, 25),
                self.lf_econ_lvl.clamp(0, 25),
                self.lf_tech_econ_lvl.clamp(0, 25),
                self.lf_tech_fleet_lvl.clamp(0, 25),
            ],
            dim=1,
        ).float()
        mult_lf = self.bfac[48:52].unsqueeze(0) ** lf_exps
        moon_exps = torch.stack(
            [
                self.lunar_base.clamp(0, 15),
                self.sensor_phalanx.clamp(0, 15),
                self.jump_gate.clamp(0, 15),
            ],
            dim=1,
        ).float()
        mult_moon = self.bfac[52:55].unsqueeze(0) ** moon_exps
        orion_exps = torch.stack(
            [
                self.ias_lvl.clamp(0, 25),
                self.orion_cc_lvl.clamp(0, 25),
            ],
            dim=1,
        ).float()
        mult_orion = self.bfac[55:57].unsqueeze(0) ** orion_exps

        cm = torch.cat(
            [
                self.bm[:28].unsqueeze(0) * mult_28,
                self.bm[28:48].unsqueeze(0).expand(b, -1),
                self.bm[48:52].unsqueeze(0) * mult_lf,
                self.bm[52:55].unsqueeze(0) * mult_moon,
                self.bm[55:57].unsqueeze(0) * mult_orion,
                self.bm[57:].unsqueeze(0).expand(b, -1),
            ],
            dim=1,
        )
        cc = torch.cat(
            [
                self.bc[:28].unsqueeze(0) * mult_28,
                self.bc[28:48].unsqueeze(0).expand(b, -1),
                self.bc[48:52].unsqueeze(0) * mult_lf,
                self.bc[52:55].unsqueeze(0) * mult_moon,
                self.bc[55:57].unsqueeze(0) * mult_orion,
                self.bc[57:].unsqueeze(0).expand(b, -1),
            ],
            dim=1,
        )
        cd = torch.cat(
            [
                self.bd[:28].unsqueeze(0) * mult_28,
                self.bd[28:48].unsqueeze(0).expand(b, -1),
                self.bd[48:52].unsqueeze(0) * mult_lf,
                self.bd[52:55].unsqueeze(0) * mult_moon,
                self.bd[55:57].unsqueeze(0) * mult_orion,
                self.bd[57:].unsqueeze(0).expand(b, -1),
            ],
            dim=1,
        )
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
        fields_ok_planet = used_with_q < (self.max_fields - 1)
        tf_fields_ok = used_with_q < self.max_fields
        bqueue_ok = self.building_queue_fill < 2

        if m_cap is None or c_cap is None or d_cap is None:
            caps = self.storage_cap(self.levels[:, 5:8]).clamp(min=10000.0)
            m_cap, c_cap, d_cap = caps[:, 0], caps[:, 1], caps[:, 2]
        if max_pl is None:
            max_pl = self.max_planets()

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

        # 0..12 Buildings
        for bi in (0, 1, 2, 10):
            req[:, bi] = non_moon & fields_ok_planet & bqueue_ok
        solar_blocked = (eb >= 0.0) & (fus >= 8) & ((eb >= 100.0) | (remaining_fields <= 5))
        req[:, 3] = non_moon & fields_ok_planet & bqueue_ok & (~solar_blocked)
        req[:, 4] = non_moon & fields_ok_planet & bqueue_ok & (d_mine >= 5) & (e_tech >= 3)

        storage_cap_lvl = torch.where(
            econ_lvl >= 42.0,
            26,
            torch.where(
                econ_lvl >= 34.0,
                22,
                torch.where(econ_lvl >= 26.0, 18, torch.where(econ_lvl >= 18.0, 14, 11)),
            ),
        )
        for st_idx, res_vec, cap_vec in ((5, self.metal, m_cap), (6, self.crystal, c_cap), (7, self.deut, d_cap)):
            st_lvl = self.levels[:, st_idx]
            st_ratio = res_vec / cap_vec
            st_ok = (
                (st_lvl < storage_cap_lvl)
                & (~((st_lvl >= 1) & (st_ratio < 0.72)))
                & (~(non_moon & (remaining_fields <= 3) & (st_lvl >= 10) & (st_ratio < 0.92)))
            )
            req[:, st_idx] = non_moon & fields_ok_planet & bqueue_ok & st_ok

        # Robot factory & Shipyard: planet uses fields_ok_planet; moon enforces anti-deadlock (remaining_fields > 1 & lvl < 12)
        moon_non_base_ok = self.is_moon & (remaining_fields > 1) & bqueue_ok
        req[:, 8] = torch.where(self.is_moon, moon_non_base_ok & (rob < 12), fields_ok_planet & bqueue_ok)
        req[:, 9] = torch.where(self.is_moon, moon_non_base_ok & (sy < 12), fields_ok_planet & bqueue_ok)
        req[:, 11] = non_moon & fields_ok_planet & bqueue_ok & (rob >= 10) & (comp >= 10)
        req[:, 12] = non_moon & tf_fields_ok & bqueue_ok & (free_fields <= 10) & (nan >= 1) & (e_tech >= 12) & (eb >= 0.0)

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
        target_combat, target_def = self.target_military_caps(econ_lvl=econ_lvl)
        u_ok = (sy >= 1) & (self.unit_queue_fill < 3)
        u_non_sat_ok = u_ok & (self.is_moon | (eb >= 0.0))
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

        # 48..51 Lifeforms macro actions (planets only, non-energy emergency)
        lf_base_ok = non_moon & self.has_lifeform & (eb >= 0.0)
        req[:, 48] = lf_base_ok & (self.lf_unlocked_slots < 18)
        req[:, 49] = lf_base_ok & (self.lf_econ_lvl < 25)
        req[:, 50] = lf_base_ok & (self.lf_unlocked_slots >= 2) & (self.lf_tech_econ_lvl < 20)
        req[:, 51] = lf_base_ok & (self.lf_unlocked_slots >= 4) & (self.lf_tech_fleet_lvl < 20)

        # 52..54 Moon facilities (hard anti-deadlock)
        req[:, 52] = self.is_moon & bqueue_ok & (self.lunar_base < 15) & (remaining_fields >= 1)
        req[:, 53] = moon_non_base_ok & (self.lunar_base >= 1) & (self.sensor_phalanx < 12)
        req[:, 54] = moon_non_base_ok & (self.lunar_base >= 1) & (hyp_t >= 7) & (self.empire_moon_count >= 2) & (self.jump_gate == 0)

        # 55..56 Project Orion macro actions (planets only, non-energy emergency)
        orion_base_ok = non_moon & (eb >= 0.0)
        req[:, 55] = orion_base_ok & bqueue_ok & (remaining_fields >= 10) & (self.ias_lvl < 18) & (astro >= 5) & (sy >= 5) & (comb >= 1)
        req[:, 56] = orion_base_ok & (self.ias_lvl >= 1) & (~self.orion_cc_busy) & (self.orion_cc_lvl < 25)

        # 57..59 War/ACS & ShipArchitect macro actions (v14)
        if MACRO_ACTION_DIM >= 60:
            free_fleet = (self.fleet_slots_max() - self.fleet_slots_used) >= 2
            acs_base_ok = orion_base_ok & (self.combat_ships >= 20) & free_fleet
            req[:, 57] = acs_base_ok & (self.in_active_war | self.open_acs_union_available)
            req[:, 58] = acs_base_ok & self.ally_under_attack
            req[:, 59] = orion_base_ok & self.has_custom_blueprint & (sy >= 6) & (self.unit_queue_fill < 3)

        # Affordability mask
        if cm is None or cc is None or cd is None:
            cm, cc, cd = self.all_action_costs()
        afford = (
            (self.metal.unsqueeze(1) >= cm)
            & (self.crystal.unsqueeze(1) >= cc)
            & (self.deut.unsqueeze(1) >= cd)
        )
        raw_non_save = req & afford

        # 47: save_resources (parity with PHP 9b3540a4 save_overflow_guard: block on energy deficit,
        # legally buildable overflow store, or metal+crystal >= 95% when any other action is legal)
        can_upgrade_overflow = non_moon & (
            (((self.metal / m_cap) >= 0.88) & raw_non_save[:, 5])
            | (((self.crystal / c_cap) >= 0.88) & raw_non_save[:, 6])
            | (((self.deut / d_cap) >= 0.88) & raw_non_save[:, 7])
        )
        mc_full = non_moon & ((self.metal / m_cap) >= 0.95) & ((self.crystal / c_cap) >= 0.95)
        req[:, 47] = self.is_moon | ((eb >= 0.0) & (~can_upgrade_overflow) & (~mc_full))
        raw_mask = req & afford
        return raw_mask, req, cm, cc, cd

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
        """Compute exact 55D valid_mask (bool), legal_f (float), and action_readiness (float)."""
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

        non_moon_u = (~self.is_moon).unsqueeze(1)
        exceeds_cap = non_moon_u & ((cm > m_cap.unsqueeze(1)) | (cc > c_cap.unsqueeze(1)) | (cd > d_cap.unsqueeze(1)))
        readiness = torch.where(
            valid_mask,
            torch.ones_like(min_r),
            torch.where(
                req_mask,
                torch.where(exceeds_cap, torch.full_like(min_r, 0.05), min_r),
                torch.zeros_like(min_r),
            ),
        )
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

    def _lf_best_roi_vs_mine(self, pm1: torch.Tensor, pc1: torch.Tensor, pd1: torch.Tensor) -> torch.Tensor:
        active = self.has_lifeform & (~self.is_moon)
        m = self.levels[:, 0].float()
        mine_cost = ((60.0 + 1.5 * 15.0) * (1.5 ** m)).clamp(min=1.0)
        cur_m = torch.where(m > 0.0, m * (1.1 ** m), torch.zeros_like(m))
        mine_delta = 30.0 * ((m + 1.0) * (1.1 ** (m + 1.0)) - cur_m)
        mine_roi = (mine_delta / mine_cost).clamp(min=1e-6)
        base_p1 = (pm1 + 1.5 * pc1 + 2.5 * pd1).clamp(min=300.0)
        eb_cost = ((4000.0 + 1.5 * 2000.0 + 2.5 * 600.0) * (1.48 ** self.lf_econ_lvl.clamp(0, 25).float())).clamp(min=1.0)
        lf_roi = (0.015 * base_p1) / eb_cost
        te_cost = ((7000.0 + 1.5 * 5000.0 + 2.5 * 2500.0) * (1.45 ** self.lf_tech_econ_lvl.clamp(0, 20).float())).clamp(min=1.0)
        te_roi = (0.021 * base_p1) / te_cost
        lf_roi = torch.where(self.lf_unlocked_slots >= 2, torch.maximum(lf_roi, te_roi), lf_roi)
        ratio = (lf_roi / mine_roi).clamp(0.0, 3.0)
        return torch.where(active, ratio, torch.zeros_like(ratio))

    def _build_features(
        self,
        m_cap: torch.Tensor,
        c_cap: torch.Tensor,
        d_cap: torch.Tensor,
        pm: torch.Tensor,
        pc: torch.Tensor,
        pd: torch.Tensor,
        pm1: torch.Tensor,
        pc1: torch.Tensor,
        pd1: torch.Tensor,
        e_max: torch.Tensor,
        e_used: torch.Tensor,
        eb: torch.Tensor,
        used_f: torch.Tensor,
        max_pl: torch.Tensor,
        fleet_max: torch.Tensor,
        exp_max: torch.Tensor,
        lf_m: torch.Tensor,
        lf_c: torch.Tensor,
        lf_d: torch.Tensor,
        lf_ce: torch.Tensor,
    ) -> torch.Tensor:
        total_res = (self.metal + self.crystal + self.deut).clamp(min=10000.0)
        drive_sum = (self.techs[:, 8] + self.techs[:, 9] + self.techs[:, 10]).float()
        combat_sum = (self.techs[:, 5] + self.techs[:, 6] + self.techs[:, 7]).float()
        planet_econ = (self.levels[:, 0] + self.levels[:, 1] + self.levels[:, 2]).float() / 3.0
        emp_econ = torch.where(self.empire_avg_econ > 0.0, self.empire_avg_econ, planet_econ).clamp(min=1.0)
        zeros_col = torch.zeros(self.batch_size, dtype=torch.float32, device=self.device)
        lf_active = self.has_lifeform & (~self.is_moon)
        lf_bottleneck = (lf_active & (self.lf_unlocked_slots < 18)).float()
        lf_roi_ratio = self._lf_best_roi_vs_mine(pm1, pc1, pd1)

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
                zeros_col,  # 31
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
                zeros_col,  # 71
                # 72..79: Lifeforms telemetry
                lf_active.float(),
                (self.lf_unlocked_slots.float() / 18.0).clamp(0.0, 1.0),
                lf_bottleneck,
                lf_m.clamp(0.0, 2.0),
                lf_c.clamp(0.0, 2.0),
                lf_d.clamp(0.0, 2.0),
                lf_ce.clamp(0.0, 2.0),
                (lf_roi_ratio / 2.0).clamp(0.0, 1.5),
                # 80..83: Moons telemetry
                (self.lunar_base.float() / 15.0).clamp(0.0, 1.5),
                (self.sensor_phalanx.float() / 12.0).clamp(0.0, 1.5),
                (self.jump_gate.float() / 3.0).clamp(0.0, 1.5),
                (self.empire_moon_count.float() / 10.0).clamp(0.0, 1.5),
                # 84..89: Project Orion + Alliance War/Class telemetry (v12)
                (self.ias_lvl.float() / 18.0).clamp(0.0, 1.5),
                (torch.log1p(self.orion_lithium.clamp(min=0.0)) / 14.0).clamp(0.0, 1.5),
                (self.orion_cc_lvl.float() / 25.0).clamp(0.0, 1.5),
                (self.orion_anomalies_ready.float() / 3.0).clamp(0.0, 1.0),
                self.in_active_war.float(),
                (self.alliance_class.float() / 3.0).clamp(0.0, 1.0),
                # 90..95: War & ACS tactical telemetry (v14)
                self.war_enemy_in_range.clamp(0.0, 1.0),
                self.war_enemy_fleet_ratio.clamp(0.0, 1.5),
                self.ally_under_attack.float(),
                self.open_acs_union_available.float(),
                self.war_damage_balance.clamp(-1.0, 1.0),
                self.target_is_war_enemy.float(),
                # 96..99: Empire vision & planet specialization (v14)
                ((~self.is_moon) & ((self.levels[:, 0] < 30) | (self.levels[:, 1] < 25) | (self.levels[:, 2] < 25))).float(),
                ((8.0 - self.planet_slot.float()) / 7.0).clamp(-1.0, 1.0),
                self.empire_resource_surplus.clamp(0.0, 1.5),
                self.sector_threat_density.clamp(0.0, 1.0),
                # 100..103: Custom modules & GalacticEvents (v14)
                self.event_research_speed.clamp(0.0, 1.5),
                self.event_combat_debris_moon.clamp(0.0, 1.5),
                self.event_expedition.clamp(0.0, 1.5),
                (self.has_custom_blueprint | self.pvp_orion_active).float(),
            ],
            dim=1,
        )

    def to_features(self) -> torch.Tensor:
        feats, _, _, _, _ = self.observe_step(include_strategy_targets=False)
        return feats

    def observe_step(
        self, include_strategy_targets: bool = False, speed: float = SIM_SPEED
    ) -> tuple[torch.Tensor, torch.Tensor, torch.Tensor | None, torch.Tensor | None, dict[str, torch.Tensor]]:
        """Compute 194D features, 55D valid mask, optional strategy targets, and reusable step context in one pass."""
        caps_raw = self.storage_cap(self.levels[:, 5:8])
        m_cap = caps_raw[:, 0].clamp(min=10000.0)
        c_cap = caps_raw[:, 1].clamp(min=10000.0)
        d_cap = caps_raw[:, 2].clamp(min=10000.0)

        e_max, e_used, eb, m_pow, c_pow, d_pow, deut_temp, fusion_online = self._energy_and_mine_pows(speed)
        lf_m, lf_c, lf_d, lf_ce = self._lifeform_bonuses()

        # Feature [48..50] uses single-planet 100x; LF ROI uses single-planet 1x
        e_max_100, _, eb_100, _, _, _, _, fus_100 = self._energy_and_mine_pows(100.0)
        pm_feat, pc_feat, pd_feat = self._hourly_prod_from_energy(
            e_max_100, e_used, eb_100, m_pow, c_pow, d_pow, deut_temp, fus_100, lf_m, lf_c, lf_d,
            speed=100.0, single_planet=True,
        )
        e_max_1, _, eb_1, _, _, _, _, fus_1 = self._energy_and_mine_pows(1.0)
        pm1, pc1, pd1 = self._hourly_prod_from_energy(
            e_max_1, e_used, eb_1, m_pow, c_pow, d_pow, deut_temp, fus_1, lf_m, lf_c, lf_d,
            speed=1.0, single_planet=True,
        )
        pm, pc, pd = self._hourly_prod_from_energy(
            e_max, e_used, eb, m_pow, c_pow, d_pow, deut_temp, fusion_online, lf_m, lf_c, lf_d,
            speed=speed, single_planet=False,
        )

        used_f = self.used_fields()
        max_pl = self.max_planets()
        fleet_max = self.fleet_slots_max()
        exp_max = self.exp_slots_max()
        cm, cc, cd = self.all_action_costs()

        raw_mask, req_mask, _, _, _ = self._raw_valid_mask_and_req(
            eb=eb, used=used_f, m_cap=m_cap, c_cap=c_cap, d_cap=d_cap, max_pl=max_pl, cm=cm, cc=cc, cd=cd,
        )
        valid_mask, legal_f, readiness = self._compute_action_signals(
            raw_mask, req_mask, cm, cc, cd, m_cap, c_cap, d_cap
        )

        base_feats = self._build_features(
            m_cap=m_cap, c_cap=c_cap, d_cap=d_cap,
            pm=pm_feat, pc=pc_feat, pd=pd_feat,
            pm1=pm1, pc1=pc1, pd1=pd1,
            e_max=e_max, e_used=e_used, eb=eb,
            used_f=used_f, max_pl=max_pl, fleet_max=fleet_max, exp_max=exp_max,
            lf_m=lf_m, lf_c=lf_c, lf_d=lf_d, lf_ce=lf_ce,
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
            "valid_mask": valid_mask,
            "readiness": readiness,
            "used_f": used_f,
            "lf_ce": lf_ce,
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
        c_cap = torch.where(self.is_moon, 250, torch.where(low, low_combat, high_combat))
        d_cap = torch.where(self.is_moon, 250, torch.where(low, low_def, high_def))
        return c_cap, d_cap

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
        exp_headroom = torch.where(astro >= 1, ((exp_max - self.exp_slots_used) / 3.0).clamp(0.0, 1.0), 0.0)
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

        acs_appetite = (
            0.15
            + torch.where(self.ally_under_attack, 0.35, 0.0)
            + torch.where(self.open_acs_union_available, 0.30, 0.0)
            + torch.where(self.in_active_war & (self.war_enemy_fleet_ratio >= 0.4), 0.25, 0.0)
            + torch.where((self.profile == 1) | (self.alliance_class == 1), 0.15, 0.0)
        ).clamp(0.05, 1.0)

        war_active_p = (
            0.62
            + torch.where(self.alliance_class == 1, 0.18, 0.0)
            + torch.where(self.war_enemy_in_range > 0.2, 0.12, 0.0)
            + torch.where(self.war_damage_balance < 0.0, 0.10, 0.0)
        )
        peace_p = 0.15 + torch.where(self.profile == 1, 0.12, 0.0)
        war_posture = torch.where(self.in_active_war, war_active_p, peace_p).clamp(0.05, 1.0)

        strat = torch.stack([exp_appetite, merchant_urgency, colonize_priority, fleet_agg, acs_appetite, war_posture], dim=1)
        return base_scale.unsqueeze(1), strat

    def step(
        self,
        actions: torch.Tensor,
        next_research_busy: torch.Tensor | None = None,
        next_threat: torch.Tensor | None = None,
        strategy_actions: torch.Tensor | None = None,
        batch_scales: torch.Tensor | None = None,
        generator: torch.Generator | None = None,
        precomputed: dict[str, torch.Tensor] | None = None,
        speed: float = SIM_SPEED,
    ) -> torch.Tensor:
        """Physics v2 step: validate & debit action at t BEFORE advancing hour t -> t+1, pure outcome rewards."""
        del strategy_actions
        b = self.batch_size
        if precomputed is not None:
            pm = precomputed["pm"]
            pc = precomputed["pc"]
            pd = precomputed["pd"]
            prev_energy = precomputed["eb"]
            m_cap = precomputed["m_cap"]
            c_cap = precomputed["c_cap"]
            d_cap = precomputed["d_cap"]
            cm = precomputed["cm"]
            cc = precomputed["cc"]
            cd = precomputed["cd"]
            max_pl = precomputed["max_pl"]
            valid_mask = precomputed["valid_mask"]
            readiness = precomputed["readiness"]
            used_f = precomputed["used_f"]
            lf_ce = precomputed["lf_ce"]
        else:
            e_max, e_used, prev_energy, m_pow, c_pow, d_pow, deut_temp, fus_on = self._energy_and_mine_pows(speed)
            lf_m, lf_c, lf_d, lf_ce = self._lifeform_bonuses()
            pm, pc, pd = self._hourly_prod_from_energy(
                e_max, e_used, prev_energy, m_pow, c_pow, d_pow, deut_temp, fus_on, lf_m, lf_c, lf_d,
                speed=speed, single_planet=False,
            )
            caps_raw = self.storage_cap(self.levels[:, 5:8]).clamp(min=10000.0)
            m_cap, c_cap, d_cap = caps_raw[:, 0], caps_raw[:, 1], caps_raw[:, 2]
            max_pl = self.max_planets()
            used_f = self.used_fields()
            raw_mask, req_mask, cm, cc, cd = self._raw_valid_mask_and_req(
                eb=prev_energy, used=used_f, m_cap=m_cap, c_cap=c_cap, d_cap=d_cap, max_pl=max_pl,
            )
            valid_mask, _, readiness = self._compute_action_signals(
                raw_mask, req_mask, cm, cc, cd, m_cap, c_cap, d_cap
            )

        prev_prod = pm + 1.5 * pc + 2.5 * pd
        prev_threat = self.incoming_threat
        prev_deut = self.deut.clone()
        free_before = (self.max_fields - used_f).clamp(min=0)
        pre_max_sr = torch.maximum(self.metal / m_cap, torch.maximum(self.crystal / c_cap, self.deut / d_cap))

        # 1. Validate action at state t BEFORE simulating hour t -> t+1
        is_save = actions == 47
        was_valid = valid_mask.gather(1, actions.unsqueeze(1)).squeeze(1)
        high_roi_affordable = valid_mask[:, self._high_roi_indices].any(dim=1)
        moon_fac_affordable = self.is_moon & valid_mask[:, self._moon_fac_indices].any(dim=1)
        save_worthwhile = readiness[:, 47] >= 0.65

        active = (~is_save) & was_valid
        act_u = actions.unsqueeze(1)
        act_cm = cm.gather(1, act_u).squeeze(1)
        act_cc = cc.gather(1, act_u).squeeze(1)
        act_cd = cd.gather(1, act_u).squeeze(1)

        # 2. Execute & debit legal action at state t
        is_unit = active & (actions >= 28) & (actions <= 46)
        is_custom_ship = active & (actions == 59)
        is_acs_atk = active & (actions == 57)
        is_acs_def = active & (actions == 58)
        max_m = torch.where(act_cm > 0.0, torch.floor(self.metal / act_cm.clamp(min=1e-6)), torch.full_like(act_cm, 9999.0))
        max_c = torch.where(act_cc > 0.0, torch.floor(self.crystal / act_cc.clamp(min=1e-6)), torch.full_like(act_cc, 9999.0))
        max_d = torch.where(act_cd > 0.0, torch.floor(self.deut / act_cd.clamp(min=1e-6)), torch.full_like(act_cd, 9999.0))
        max_aff = torch.minimum(max_m, torch.minimum(max_c, max_d)).long().clamp(min=1)

        bs_vec = (
            batch_scales.reshape(-1).clamp(0.0, 1.0)
            if batch_scales is not None
            else torch.full((b,), 0.5, dtype=torch.float32, device=self.device)
        )
        desired_batch = torch.round(1.0 + bs_vec * 15.0).long().clamp(min=1)
        desired_custom = torch.round(1.0 + bs_vec * 8.0).long().clamp(min=1)

        u_sc = is_unit & self._unit_sc[actions]
        u_lc = is_unit & self._unit_lc[actions]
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
            is_custom_ship,
            torch.minimum(max_aff, desired_custom),
            torch.where(
                u_col,
                torch.ones_like(max_aff),
                torch.where(u_sat, torch.minimum(max_aff, sat_need), torch.minimum(max_aff, desired_batch)),
            ),
        )
        cost_mult = torch.where(is_unit | is_custom_ship, unit_batch.float(), 1.0)
        acs_fuel = torch.minimum(self.deut * 0.05, torch.full_like(self.deut, 15000.0))
        spent_m = torch.where(active & (~is_acs_atk) & (~is_acs_def), act_cm * cost_mult, 0.0)
        spent_c = torch.where(active & (~is_acs_atk) & (~is_acs_def), act_cc * cost_mult, 0.0)
        spent_d = torch.where(
            is_acs_atk,
            acs_fuel,
            torch.where(active & (~is_acs_def), act_cd * cost_mult, 0.0),
        )

        self.metal = self.metal - spent_m
        self.crystal = self.crystal - spent_c
        self.deut = self.deut - spent_d
        delta_points = (spent_m + spent_c + spent_d) / 1000.0
        self.account_points = self.account_points + delta_points

        # Buildings (0..12 & 52..54): queue into pending_bld_action with real Gameforge build time
        is_bld = active & ((actions <= 12) | ((actions >= 52) & (actions <= 54)))
        bld_col_safe = actions.clamp(0, 12)
        cur_lvl_planet = self.levels.gather(1, bld_col_safe.unsqueeze(1)).squeeze(1)
        cur_lvl_bld = torch.where(
            actions <= 12,
            cur_lvl_planet,
            torch.where(actions == 52, self.lunar_base, torch.where(actions == 53, self.sensor_phalanx, self.jump_gate)),
        )
        nxt_lvl_bld = (cur_lvl_bld + 1).float()
        early_div = torch.where(actions <= 10, (4.0 - nxt_lvl_bld / 2.0).clamp(min=1.0), 1.0)
        build_h = (spent_m + spent_c) / (
            2500.0 * (1.0 + self.levels[:, 8].float()) * (2.0 ** self.levels[:, 11].float().clamp(max=10.0)) * speed * early_div
        )
        self.pending_bld_action = torch.where(is_bld, actions, self.pending_bld_action)
        self.build_busy_h = torch.where(is_bld, build_h.clamp(max=12.0), self.build_busy_h)

        r_moon_milestone = torch.where(
            is_bld & self.is_moon,
            torch.where(
                actions == 52,
                torch.where(free_before <= 2, 0.85, 0.35),
                torch.where(
                    actions == 54,
                    1.30,
                    torch.where(actions == 53, 0.65, torch.where(actions == 8, 0.45, 0.25)),
                ),
            ),
            torch.where(u_comb & self.is_moon, 0.20, 0.0),
        )

        # Researches (13..27): queue into pending_res_action with real IRN & Discoverer -25%
        is_tech = active & (actions >= 13) & (actions <= 27)
        tech_col = (actions - 13).clamp(0, self.techs.shape[1] - 1)
        irn = self.techs[:, 14].float()
        lab_eff = (self.levels[:, 10].float() * (1.0 + 0.7 * torch.minimum(irn, (self.planet_count - 1).clamp(min=0).float()))).clamp(min=1.0)
        disc_mult = torch.where(self.character_class == 3, 0.75, 1.0)
        ev_res_div = 1.0 + self.event_research_speed.clamp(0.0, 1.5)
        res_h = ((spent_m + spent_c) / (1000.0 * (1.0 + lab_eff) * speed)) * disc_mult / ev_res_div
        self.pending_res_action = torch.where(is_tech, tech_col, self.pending_res_action)
        self.research_busy_h = torch.where(is_tech, res_h.clamp(max=12.0), self.research_busy_h)
        self.research_busy = self.research_busy | is_tech

        # Lifeforms (48..51)
        is_lf_pop = active & (actions == 48)
        is_lf_eb = active & (actions == 49)
        is_lf_te = active & (actions == 50)
        is_lf_tf = active & (actions == 51)
        prev_lf_slots = self.lf_unlocked_slots
        self.lf_pop_lvl = torch.where(is_lf_pop, self.lf_pop_lvl + 1, self.lf_pop_lvl)
        self.lf_unlocked_slots = torch.where(is_lf_pop, self.lf_pop_lvl.clamp(max=18), self.lf_unlocked_slots)
        slot_advanced = is_lf_pop & (self.lf_unlocked_slots > prev_lf_slots)
        is_tier_boundary = (
            (self.lf_unlocked_slots == 2)
            | (self.lf_unlocked_slots == 4)
            | (self.lf_unlocked_slots == 6)
            | (self.lf_unlocked_slots == 12)
            | (self.lf_unlocked_slots == 18)
        )
        self.lf_econ_lvl = torch.where(is_lf_eb, self.lf_econ_lvl + 1, self.lf_econ_lvl)
        self.lf_tech_econ_lvl = torch.where(is_lf_te, self.lf_tech_econ_lvl + 1, self.lf_tech_econ_lvl)
        self.lf_tech_fleet_lvl = torch.where(is_lf_tf, self.lf_tech_fleet_lvl + 1, self.lf_tech_fleet_lvl)
        r_lf_milestone = torch.where(
            slot_advanced,
            torch.where(is_tier_boundary, 0.35, 0.12),
            torch.where(is_lf_tf, torch.where((self.profile == 1) | (self.profile == 2), 0.18, 0.08), 0.0),
        )
        # Project Orion macro actions (55..56)
        is_orion_ias = active & (actions == 55)
        is_orion_cc = active & (actions == 56)
        prev_ias = self.ias_lvl.clone()
        self.ias_lvl = torch.where(is_orion_ias, (self.ias_lvl + 1).clamp(max=18), self.ias_lvl)
        self.orion_lithium = torch.where(
            is_orion_ias,
            self.orion_lithium + 100.0 * self.ias_lvl.float(),
            self.orion_lithium,
        )
        self.orion_cc_lvl = torch.where(is_orion_cc, (self.orion_cc_lvl + 1).clamp(max=25), self.orion_cc_lvl)
        r_orion_ms = torch.where(
            is_orion_ias,
            torch.where(prev_ias == 0, 0.25, torch.where(self.profile == 2, 0.14, 0.08)),
            torch.where(is_orion_cc, torch.where((self.profile == 0) | (self.profile == 2), 0.18, 0.12), 0.0),
        )
        r_lf_milestone = r_lf_milestone + r_orion_ms

        # War/ACS & ShipArchitect milestones (v14)
        r_acs_ms = torch.where(
            is_acs_atk,
            torch.where(self.in_active_war | self.open_acs_union_available, 0.45, 0.08),
            torch.where(is_acs_def, torch.where(self.ally_under_attack, 0.50, 0.05), 0.0),
        )
        war_build_scale = torch.where(self.alliance_class == 1, 1.25, 1.0) * (0.5 + 0.5 * self.war_enemy_in_range.clamp(0.0, 1.0))
        is_war_combat_build = self.in_active_war & (~self.is_moon) & (
            (is_unit & (actions >= 30) & (actions <= 36)) | is_custom_ship
        )
        r_war_build = torch.where(
            is_war_combat_build,
            torch.where(is_custom_ship, 0.42, 0.38) * war_build_scale,
            0.0,
        )
        r_lf_milestone = r_lf_milestone + r_acs_ms + r_war_build

        # Units & Defenses (28..46) + Custom Ships (59) with real fleet_power, cargo_capacity, defense_power & unit_busy_h
        unit_h = (spent_m + spent_c) / (
            2500.0 * (1.0 + self.levels[:, 9].float()) * (2.0 ** self.levels[:, 11].float().clamp(max=10.0)) * speed
        )
        self.unit_busy_h = torch.where(is_unit | is_custom_ship, (self.unit_busy_h + unit_h).clamp(max=6.0), self.unit_busy_h)
        unit_val_k = (act_cm + act_cc + act_cd) / 1000.0
        self.cargos = torch.where(u_cargo, self.cargos + unit_batch, self.cargos)
        self.cargo_capacity = torch.where(
            u_sc,
            self.cargo_capacity + unit_batch.float() * 5.0,
            torch.where(u_lc, self.cargo_capacity + unit_batch.float() * 25.0, self.cargo_capacity),
        )
        self.solar_satellites = torch.where(u_sat, self.solar_satellites + unit_batch, self.solar_satellites)
        self.recyclers = torch.where(u_rec, self.recyclers + unit_batch, self.recyclers)
        self.probes = torch.where(u_probe, self.probes + unit_batch, self.probes)
        can_expand = u_col & (self.planet_count < max_pl)
        self.planet_count = torch.where(can_expand, self.planet_count + 1, self.planet_count)
        self.colony_warmup = torch.where(can_expand, (self.colony_warmup + 1.0).clamp(max=10.0), self.colony_warmup)
        self.defenses = torch.where(u_def, self.defenses + unit_batch, self.defenses)
        self.defense_power = torch.where(u_def, self.defense_power + unit_batch.float() * unit_val_k, self.defense_power)
        self.combat_ships = torch.where(u_comb | is_custom_ship, self.combat_ships + unit_batch, self.combat_ships)
        self.fleet_power = torch.where(
            is_custom_ship,
            self.fleet_power + unit_batch.float() * unit_val_k * 1.25,
            torch.where(u_comb, self.fleet_power + unit_batch.float() * unit_val_k, self.fleet_power),
        )

        # 3. Advance 1 virtual OGame hour (t -> t+1)
        _, _, _, lf_ce_cur = self._lifeform_bonuses()
        raid_power = torch.minimum(self.fleet_power * 0.45, self.cargo_capacity * 0.30)
        combat_mult = 1.0 + 0.05 * (self.techs[:, 5] + self.techs[:, 6] + self.techs[:, 7]).float()
        phalanx_mult = 1.0 + 0.08 * self.sensor_phalanx.clamp(max=10).float()
        war_mult = torch.where(self.in_active_war, 1.25, 1.0)
        warrior_mult = torch.where((self.alliance_class == 1) & self.in_active_war, 1.10, 1.0)
        war_cap_mult = torch.where(
            self.in_active_war,
            torch.where(self.alliance_class == 1, 1.35 * 1.15, 1.35),
            1.0,
        )
        raid_rate = (
            torch.where(self.profile == 1, 2.8, torch.where(self.sub_type == 2, 1.5, 0.55))
            * combat_mult
            * (1.0 + lf_ce_cur)
            * phalanx_mult
            * war_mult
            * warrior_mult
        )
        raid_active = (~self.is_moon) & (prev_energy >= 0.0) & (raid_power > 0.0) & (prev_deut >= 500.0)
        max_raid_cap = (prev_prod * 1.6 * war_cap_mult).clamp(min=50_000.0)
        ev_raid_mult = 1.0 + 0.15 * self.event_combat_debris_moon.clamp(0.0, 1.5)
        raid_income = torch.where(raid_active, torch.minimum(max_raid_cap, raid_power * raid_rate * ev_raid_mult * SIM_DT_H), 0.0)
        raid_fuel = torch.where(raid_active, torch.minimum(self.deut * 0.04, raid_income * 0.004), 0.0)
        raid_income_eq = raid_income * 1.75
        self.raid_loot_eq = self.raid_loot_eq + raid_income_eq

        raw_m = self.metal + pm * SIM_DT_H + raid_income
        raw_c = self.crystal + pc * SIM_DT_H + 0.5 * raid_income
        raw_d = (self.deut - raid_fuel).clamp(min=0.0) + pd * SIM_DT_H

        overflow_eq = torch.where(
            self.is_moon,
            torch.zeros_like(raw_m),
            (raw_m - m_cap).clamp(min=0.0)
            + 1.5 * (raw_c - c_cap).clamp(min=0.0)
            + 2.5 * (raw_d - d_cap).clamp(min=0.0),
        )
        self.overflow_waste_eq = self.overflow_waste_eq + overflow_eq
        self.metal = torch.where(self.is_moon, raw_m, torch.minimum(m_cap, raw_m))
        self.crystal = torch.where(self.is_moon, raw_c, torch.minimum(c_cap, raw_c))
        self.deut = torch.where(self.is_moon, raw_d, torch.minimum(d_cap, raw_d))

        # Enemy raid check using real defense_power (+ wartime fleet deterrence & war pressure!)
        econ_lvl = (self.levels[:, 0] + self.levels[:, 1] + self.levels[:, 2]).float() / 3.0
        _, target_def = self.target_military_caps(econ_lvl=econ_lvl)
        res_eq_pre = self.metal + 1.5 * self.crystal + 2.5 * self.deut
        war_threat_mult = torch.where(self.in_active_war, 1.55, 1.0)
        need_def_pow = torch.minimum(target_def.float() * 8.0, (res_eq_pre / 5000.0).clamp(min=40.0)) * war_threat_mult
        eff_protect = self.defense_power + torch.where(self.in_active_war, 0.55 * self.fleet_power, 0.0)
        under_attack = prev_threat & (~self.is_moon) & (eff_protect < need_def_pow)
        unprotected = (1.0 - (eff_protect / need_def_pow.clamp(min=1.0))).clamp(0.0, 1.0)
        jg_shield = torch.where(self.jump_gate >= 1, 0.40, 1.0)
        loss_frac = torch.where(under_attack, (0.12 * war_threat_mult * unprotected * jg_shield).clamp(max=0.45), 0.0)
        loss_m = self.metal * loss_frac
        loss_c = self.crystal * loss_frac
        loss_d = self.deut * loss_frac
        self.metal = self.metal - loss_m
        self.crystal = self.crystal - loss_c
        self.deut = self.deut - loss_d
        raid_loss_eq = loss_m + 1.5 * loss_c + 2.5 * loss_d
        self.raid_loss_eq = self.raid_loss_eq + raid_loss_eq
        attr = torch.where(under_attack, 0.015 * unprotected * jg_shield, 0.0)
        self.defense_power = (self.defense_power * (1.0 - attr)).clamp(min=0.0)
        self.fleet_power = (self.fleet_power * (1.0 - attr)).clamp(min=0.0)

        # Drain queues & complete buildings/researches that finished during this hour
        self.build_busy_h = (self.build_busy_h - SIM_DT_H).clamp(min=0.0)
        bld_done = (self.pending_bld_action >= 0) & (self.build_busy_h <= 0.0)
        done_planet_bld = bld_done & (self.pending_bld_action <= 12)
        done_col = self.pending_bld_action.clamp(0, 12)
        self.levels = self.levels + F.one_hot(done_col, self.levels.shape[1]) * done_planet_bld.unsqueeze(1).long()
        self.max_fields = torch.where(bld_done & (self.pending_bld_action == 12), self.max_fields + 5, self.max_fields)
        done_lb = bld_done & (self.pending_bld_action == 52)
        self.lunar_base = torch.where(done_lb, self.lunar_base + 1, self.lunar_base)
        self.max_fields = torch.where(done_lb, self.max_fields + 3, self.max_fields)
        self.sensor_phalanx = torch.where(bld_done & (self.pending_bld_action == 53), self.sensor_phalanx + 1, self.sensor_phalanx)
        self.jump_gate = torch.where(bld_done & (self.pending_bld_action == 54), self.jump_gate + 1, self.jump_gate)
        self.pending_bld_action = torch.where(bld_done, torch.full_like(self.pending_bld_action, -1), self.pending_bld_action)
        self.building_queue_fill = torch.where(
            self.pending_bld_action >= 0,
            torch.full_like(self.building_queue_fill, 2),
            torch.where(
                self.build_busy_h > 0.0,
                torch.ceil(self.build_busy_h / 2.0).long().clamp(max=2),
                torch.zeros_like(self.building_queue_fill),
            ),
        )

        self.research_busy_h = (self.research_busy_h - SIM_DT_H).clamp(min=0.0)
        res_done = (self.pending_res_action >= 0) & (self.research_busy_h <= 0.0)
        res_col = self.pending_res_action.clamp(0, self.techs.shape[1] - 1)
        self.techs = self.techs + F.one_hot(res_col, self.techs.shape[1]) * res_done.unsqueeze(1).long()
        self.pending_res_action = torch.where(res_done, torch.full_like(self.pending_res_action, -1), self.pending_res_action)
        self.research_busy = (self.pending_res_action >= 0) | (self.research_busy_h > 0.0)
        if next_research_busy is not None:
            self.research_busy = next_research_busy

        self.unit_busy_h = (self.unit_busy_h - SIM_DT_H).clamp(min=0.0)
        self.unit_queue_fill = torch.where(
            self.unit_busy_h > 0.0,
            torch.ceil(self.unit_busy_h).long().clamp(max=3),
            torch.zeros_like(self.unit_queue_fill),
        )
        self.colony_warmup = (self.colony_warmup - (1.0 / 24.0)).clamp(min=0.0)
        if next_threat is None:
            threat_p = torch.where(self.in_active_war, 0.16, 0.08)
            self.incoming_threat = torch.rand(b, device=self.device, generator=generator) < threat_p
        else:
            self.incoming_threat = next_threat

        # 4. Pure multi-horizon outcome reward (zero fake r_invest spending bribes)
        moon_save_r = torch.where(
            moon_fac_affordable,
            torch.full((b,), -0.08, dtype=torch.float32, device=self.device),
            torch.where(readiness[:, 47] >= 0.30, 0.08 * readiness[:, 47], torch.full((b,), 0.01, dtype=torch.float32, device=self.device)),
        )
        moon_active_r = r_moon_milestone + 0.10 * torch.log1p(delta_points / 10.0)
        moon_reward = torch.where(is_save, moon_save_r, torch.where(~was_valid, torch.full_like(moon_save_r, -0.35), moon_active_r))

        prev_prod_safe = prev_prod.clamp(min=1000.0)
        r_overflow = -0.85 * (overflow_eq / prev_prod_safe).clamp(0.0, 1.5)
        r_raid_loss = -0.80 * (raid_loss_eq / prev_prod_safe).clamp(0.0, 1.5)
        r_raid_gain = 0.40 * (raid_income_eq / prev_prod_safe).clamp(0.0, 1.5)

        ne_max, ne_used, new_energy, nm_pow, nc_pow, nd_pow, n_dt, n_fus = self._energy_and_mine_pows(speed)
        nlf_m, nlf_c, nlf_d, _ = self._lifeform_bonuses()
        npm, npc, npd = self._hourly_prod_from_energy(
            ne_max, ne_used, new_energy, nm_pow, nc_pow, nd_pow, n_dt, n_fus, nlf_m, nlf_c, nlf_d,
            speed=speed, single_planet=False,
        )
        new_prod = npm + 1.5 * npc + 2.5 * npd
        r_flow = 0.05 * torch.log1p(new_prod.clamp(min=0.0) / 1000.0)
        r_blackout = torch.where(new_energy < 0.0, -0.60, 0.0)

        r_idle_opp = torch.where(
            high_roi_affordable | (pre_max_sr >= 0.80),
            -0.25,
            torch.where(save_worthwhile, 0.015 * readiness[:, 47], -0.05),
        )
        save_reward = r_flow + r_overflow + r_raid_loss + r_raid_gain + r_blackout + r_idle_opp

        prod_rel = (new_prod - prev_prod) / prev_prod.clamp(min=1500.0)
        r_prod_delta = (8.0 * prod_rel).clamp(-1.0, 3.0)
        r_points = 0.14 * torch.log1p(delta_points / (prev_prod / 1000.0).clamp(min=1.0))
        active_reward = r_prod_delta + r_flow + r_points + r_lf_milestone + r_overflow + r_raid_loss + r_raid_gain + r_blackout
        invalid_reward = -0.35 + r_overflow + r_raid_loss

        planet_reward = torch.where(is_save, save_reward, torch.where(~was_valid, invalid_reward, active_reward))
        return torch.where(self.is_moon, moon_reward, planet_reward)


_EPS = math.e
