"""Full 194-feature / 55-action OGame v11 Physics v2 simulator (Lifeforms + Moons + real queues + real combat power)."""

from __future__ import annotations

import math
import random
from dataclasses import dataclass, field

from battle_ffi import BattleEngineFfi
from bot_ai_schema import (
    SCHEMA_BASE_FEATURE_DIM,
    SCHEMA_FEATURE_DIM,
    SCHEMA_MACRO_ACTION_DIM,
    SCHEMA_MACRO_ACTIONS,
    SCHEMA_STRATEGY_DIM,
)

BASE_FEATURE_DIM = SCHEMA_BASE_FEATURE_DIM
FEATURE_DIM = SCHEMA_FEATURE_DIM
MACRO_ACTION_DIM = SCHEMA_MACRO_ACTION_DIM
STRATEGY_DIM = SCHEMA_STRATEGY_DIM
SIM_SPEED = 20.0
SIM_DT_H = 1.0

MACRO_ACTIONS: list[str] = list(SCHEMA_MACRO_ACTIONS)

TECH_NAMES: list[str] = [
    "astrophysics",
    "energy_technology",
    "plasma_technology",
    "computer_technology",
    "espionage_technology",
    "weapon_technology",
    "shielding_technology",
    "armor_technology",
    "combustion_drive",
    "impulse_drive",
    "hyperspace_drive",
    "laser_technology",
    "ion_technology",
    "hyperspace_technology",
    "intergalactic_research_network",
]

TECH_SOFT_CAPS: dict[str, int] = {
    "astrophysics": 25,
    "energy_technology": 20,
    "plasma_technology": 20,
    "computer_technology": 18,
    "espionage_technology": 12,
    "weapon_technology": 20,
    "shielding_technology": 20,
    "armor_technology": 20,
    "combustion_drive": 18,
    "impulse_drive": 16,
    "hyperspace_drive": 16,
    "laser_technology": 12,
    "ion_technology": 8,
    "hyperspace_technology": 12,
    "intergalactic_research_network": 10,
}

UNIT_NAMES: list[str] = [
    "small_cargo",
    "large_cargo",
    "light_fighter",
    "heavy_fighter",
    "cruiser",
    "battle_ship",
    "battlecruiser",
    "destroyer",
    "bomber",
    "recycler",
    "espionage_probe",
    "solar_satellite",
    "pathfinder",
    "rocket_launcher",
    "light_laser",
    "heavy_laser",
    "gauss_cannon",
    "plasma_turret",
    "colony_ship",
]

# Base prices (metal, crystal, deut, exponential_factor)
BUILDING_PRICES: dict[int, tuple[float, float, float, float]] = {
    0: (60.0, 15.0, 0.0, 1.5),                  # metal_mine
    1: (48.0, 24.0, 0.0, 1.6),                  # crystal_mine
    2: (225.0, 75.0, 0.0, 1.5),                 # deuterium_synthesizer
    3: (75.0, 30.0, 0.0, 1.5),                  # solar_plant
    4: (900.0, 360.0, 180.0, 1.8),              # fusion_plant
    5: (1000.0, 0.0, 0.0, 2.0),                 # metal_store
    6: (1000.0, 500.0, 0.0, 2.0),               # crystal_store
    7: (1000.0, 1000.0, 0.0, 2.0),              # deuterium_store
    8: (400.0, 120.0, 200.0, 2.0),              # robot_factory
    9: (400.0, 200.0, 100.0, 2.0),              # shipyard
    10: (200.0, 400.0, 200.0, 2.0),             # research_lab
    11: (1000000.0, 500000.0, 100000.0, 2.0),   # nano_factory
    12: (0.0, 50000.0, 100000.0, 2.0),          # terraformer
    52: (20000.0, 40000.0, 20000.0, 2.0),       # lunar_base
    53: (20000.0, 40000.0, 10000.0, 2.0),       # sensor_phalanx
    54: (2000000.0, 4000000.0, 2000000.0, 2.0), # jump_gate
}

ORION_PRICES: dict[int, tuple[float, float, float, float]] = {
    55: (84.0, 42.0, 14.0, 1.5),                # orion:upgrade_ias (object #38)
    56: (52500.0, 37500.0, 22500.0, 1.5),       # orion:upgrade_control_center
}

CUSTOM_SHIP_PRICE: tuple[float, float, float] = (45000.0, 25000.0, 8000.0)  # 59: ship_architect:build_custom_ship

LIFEFORM_PRICES: dict[int, tuple[float, float, float, float]] = {
    48: (800.0, 400.0, 100.0, 1.45),     # lifeform:unlock_pop
    49: (4000.0, 2000.0, 600.0, 1.48),   # lifeform:econ_building
    50: (7000.0, 5000.0, 2500.0, 1.45),  # lifeform:tech_econ
    51: (12000.0, 8000.0, 4000.0, 1.45), # lifeform:tech_fleet
}

TECH_PRICES: dict[str, tuple[float, float, float, float]] = {
    "astrophysics": (4000.0, 8000.0, 4000.0, 1.75),
    "energy_technology": (0.0, 800.0, 400.0, 2.0),
    "plasma_technology": (2000.0, 4000.0, 1000.0, 2.0),
    "computer_technology": (0.0, 400.0, 600.0, 2.0),
    "espionage_technology": (200.0, 1000.0, 200.0, 2.0),
    "weapon_technology": (800.0, 200.0, 0.0, 2.0),
    "shielding_technology": (200.0, 600.0, 0.0, 2.0),
    "armor_technology": (1000.0, 0.0, 0.0, 2.0),
    "combustion_drive": (400.0, 0.0, 600.0, 2.0),
    "impulse_drive": (2000.0, 4000.0, 600.0, 2.0),
    "hyperspace_drive": (10000.0, 20000.0, 6000.0, 2.0),
    "laser_technology": (200.0, 100.0, 0.0, 2.0),
    "ion_technology": (1000.0, 300.0, 100.0, 2.0),
    "hyperspace_technology": (0.0, 4000.0, 2000.0, 2.0),
    "intergalactic_research_network": (240000.0, 400000.0, 160000.0, 2.0),
}

UNIT_PRICES: dict[str, tuple[float, float, float]] = {
    "small_cargo": (2000.0, 2000.0, 0.0),
    "large_cargo": (6000.0, 6000.0, 0.0),
    "light_fighter": (3000.0, 1000.0, 0.0),
    "heavy_fighter": (6000.0, 4000.0, 0.0),
    "cruiser": (20000.0, 7000.0, 2000.0),
    "battle_ship": (45000.0, 15000.0, 0.0),
    "battlecruiser": (30000.0, 40000.0, 15000.0),
    "destroyer": (60000.0, 50000.0, 15000.0),
    "bomber": (50000.0, 25000.0, 15000.0),
    "recycler": (10000.0, 6000.0, 2000.0),
    "espionage_probe": (0.0, 1000.0, 0.0),
    "solar_satellite": (0.0, 2000.0, 500.0),
    "pathfinder": (8000.0, 15000.0, 8000.0),
    "rocket_launcher": (2000.0, 0.0, 0.0),
    "light_laser": (1500.0, 500.0, 0.0),
    "heavy_laser": (6000.0, 2000.0, 0.0),
    "gauss_cannon": (20000.0, 15000.0, 2000.0),
    "plasma_turret": (50000.0, 50000.0, 30000.0),
    "colony_ship": (10000.0, 20000.0, 10000.0),
}

SAVE_TARGET_BUCKETS: tuple[int, ...] = (0, 1, 2, 4, 11, 13, 14, 15, 52)


def clamp(v: float, lo: float, hi: float) -> float:
    return max(lo, min(hi, v))


@dataclass
class SimPlanetState:
    profile: int  # 0=MINER, 1=RAIDER, 2=SCIENTIST
    sub_type: int  # 0=DEF, 1=BAL, 2=OFF
    metal: float = 1500.0
    crystal: float = 1000.0
    deut: float = 400.0
    levels: list[int] = field(default_factory=lambda: [1, 1, 0, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0])
    techs: dict[str, int] = field(default_factory=dict)
    solar_satellites: int = 0
    crawlers: int = 0
    cargos: int = 0
    combat_ships: int = 0
    defenses: int = 0
    recyclers: int = 0
    probes: int = 0
    max_temp: int = 45
    planet_count: int = 1
    fleet_slots_used: int = 0
    exp_slots_used: int = 0
    building_queue_fill: int = 0
    unit_queue_fill: int = 0
    is_moon: bool = False
    character_class: int = 0  # 1=Collector, 2=General, 3=Discoverer
    research_busy: bool = False
    max_fields: int = 180
    incoming_threat: bool = False
    empire_avg_econ: float = 0.0
    heavy_combat_ratio: float = 0.0
    colony_warmup: float = 0.0
    build_busy_h: float = 0.0
    research_busy_h: float = 0.0
    unit_busy_h: float = 0.0
    pending_bld_action: int = -1
    pending_res_action: int = -1
    fleet_power: float = -1.0
    cargo_capacity: float = -1.0
    defense_power: float = -1.0
    # v10/v11 Lifeforms state (planets only)
    has_lifeform: bool = False
    lf_pop_lvl: int = 0
    lf_unlocked_slots: int = 0
    lf_econ_lvl: int = 0
    lf_tech_econ_lvl: int = 0
    lf_tech_fleet_lvl: int = 0
    # v10/v11 Moon state
    lunar_base: int = 0
    sensor_phalanx: int = 0
    jump_gate: int = 0
    empire_moon_count: int = 0
    # v12 Project Orion + Alliance War/Class state
    ias_lvl: int = 0
    orion_lithium: float = 0.0
    orion_cc_lvl: int = 0
    orion_cc_busy: bool = False
    orion_anomalies_ready: int = 0
    in_active_war: bool = False
    alliance_class: int = 0  # 0=NONE, 1=WARRIOR, 2=TRADER, 3=RESEARCHER
    # v14 War/ACS, Empire/Role, and Custom Module state
    war_enemy_in_range: float = 0.0
    war_enemy_fleet_ratio: float = 0.0
    ally_under_attack: bool = False
    open_acs_union_available: bool = False
    war_damage_balance: float = 0.0
    target_is_war_enemy: bool = False
    planet_slot: int = 8
    empire_resource_surplus: float = 0.0
    sector_threat_density: float = 0.0
    event_research_speed: float = 0.0
    event_combat_debris_moon: float = 0.0
    event_expedition: float = 0.0
    has_custom_blueprint: bool = False
    pvp_orion_active: bool = False
    # Telemetry accumulators
    account_points: float = 0.0
    overflow_waste_eq: float = 0.0
    raid_loot_eq: float = 0.0
    raid_loss_eq: float = 0.0

    def __post_init__(self) -> None:
        if self.fleet_power < 0.0:
            self.fleet_power = float(self.combat_ships) * 12.0
        if self.cargo_capacity < 0.0:
            self.cargo_capacity = float(self.cargos) * 15.0
        if self.defense_power < 0.0:
            self.defense_power = float(self.defenses) * 6.0
        if self.is_moon:
            self.has_lifeform = False
            self.empire_moon_count = max(1, int(self.empire_moon_count))
        if self.has_lifeform:
            self.lf_unlocked_slots = min(18, max(int(self.lf_unlocked_slots), int(self.lf_pop_lvl)))
            self.lf_pop_lvl = max(int(self.lf_pop_lvl), int(self.lf_unlocked_slots))
        else:
            self.lf_unlocked_slots = 0

    def tech(self, name: str) -> int:
        return int(self.techs.get(name, 0))

    def storage_cap(self, lvl: int) -> float:
        return 5000.0 * math.floor(2.5 * math.exp((20.0 * lvl) / 33.0))

    def sat_energy_each(self) -> int:
        return max(1, int((self.max_temp + 140) // 6))

    def _fusion_online(self, speed: float = SIM_SPEED) -> bool:
        f = self.levels[4]
        if self.is_moon or f <= 0:
            return False
        fusion_deut_h = 10.0 * f * (1.1 ** f) * speed
        d = self.levels[2]
        deut_temp = clamp(1.36 - 0.004 * (self.max_temp - 20.0), 0.2, 1.5)
        pd_base = 10.0 * d * (1.1 ** d) * deut_temp * speed
        return (self.deut + pd_base) >= (fusion_deut_h * 0.5)

    def energy_max(self, speed: float = SIM_SPEED) -> float:
        if self.is_moon:
            return 0.0
        s, f = self.levels[3], self.levels[4]
        e_tech = self.tech("energy_technology")
        solar = 20.0 * s * (1.1 ** s)
        fusion = 30.0 * f * ((1.05 + 0.01 * e_tech) ** f) if self._fusion_online(speed) else 0.0
        sats = float(self.solar_satellites * self.sat_energy_each())
        return solar + fusion + sats

    def energy_used(self) -> float:
        if self.is_moon:
            return 0.0
        m, c, d = self.levels[0], self.levels[1], self.levels[2]
        return 10.0 * m * (1.1 ** m) + 10.0 * c * (1.1 ** c) + 20.0 * d * (1.1 ** d)

    def energy_balance(self, speed: float = SIM_SPEED) -> float:
        if self.is_moon:
            return 0.0
        return self.energy_max(speed) - self.energy_used()

    def max_planets(self) -> int:
        return 1 + ((self.tech("astrophysics") + 1) // 2)

    def fleet_slots_max(self) -> int:
        bonus = 2 if self.character_class == 2 else 0
        return 1 + self.tech("computer_technology") + bonus

    def exp_slots_max(self) -> int:
        astro = self.tech("astrophysics")
        base = int(math.floor(math.sqrt(astro))) if astro >= 1 else 0
        bonus = 2 if (self.character_class == 3 and astro >= 1) else 0
        return base + bonus

    def lifeform_bonuses(self) -> tuple[float, float, float, float]:
        if self.is_moon or not self.has_lifeform:
            return 0.0, 0.0, 0.0, 0.0
        eb = float(self.lf_econ_lvl)
        te = float(self.lf_tech_econ_lvl)
        tf = float(self.lf_tech_fleet_lvl)
        return (
            0.015 * eb + 0.022 * te,
            0.014 * eb + 0.020 * te,
            0.012 * eb + 0.018 * te,
            0.030 * tf,
        )

    def hourly_prod(self, speed: float = SIM_SPEED, single_planet: bool = False) -> tuple[float, float, float]:
        if self.is_moon:
            return 0.0, 0.0, 0.0
        m, c, d, f = self.levels[0], self.levels[1], self.levels[2], self.levels[4]
        e_max = self.energy_max(speed)
        e_used = max(1.0, self.energy_used())
        factor = 1.0 if (e_max - e_used) >= 0.0 else max(0.1, e_max / e_used)
        plasma = self.tech("plasma_technology")
        coll_add = 0.25 if self.character_class == 1 else 0.0
        trader_add = 0.05 if self.alliance_class == 2 else 0.0
        cc_add = 0.002 * float(min(100, max(0, self.orion_cc_lvl)))
        lf_m, lf_c, lf_d, _ = self.lifeform_bonuses()
        if single_planet:
            colony_mult = 1.0
        else:
            eff_colonies = max(0.0, float(max(0, self.planet_count - 1)) - max(0.0, self.colony_warmup))
            colony_mult = 1.0 + 0.45 * min(12.0, eff_colonies)
        deut_temp = clamp(1.36 - 0.004 * (self.max_temp - 20.0), 0.2, 1.5)
        pm = (30.0 * m * (1.1 ** m) * factor * (1.0 + 0.01 * plasma + coll_add + trader_add + cc_add + lf_m) + 30.0) * speed * colony_mult
        pc = (20.0 * c * (1.1 ** c) * factor * (1.0 + 0.0066 * plasma + coll_add + trader_add + cc_add + lf_c) + 15.0) * speed * colony_mult
        pd_gross = (10.0 * d * (1.1 ** d) * factor * (1.0 + 0.0033 * plasma + coll_add + trader_add + cc_add + lf_d) * deut_temp) * speed
        fusion_deut = (10.0 * f * (1.1 ** f) * speed) if self._fusion_online(speed) else 0.0
        pd = max(0.0, pd_gross - fusion_deut) * colony_mult
        return pm, pc, pd

    def weighted_prod_h(self, speed: float = SIM_SPEED, single_planet: bool = False) -> float:
        pm, pc, pd = self.hourly_prod(speed, single_planet=single_planet)
        return pm + 1.5 * pc + 2.5 * pd

    def used_fields(self) -> int:
        if self.is_moon:
            return self.levels[8] + self.levels[9] + self.lunar_base + self.sensor_phalanx + self.jump_gate
        return sum(self.levels[:13])

    def lf_best_roi_vs_mine(self) -> float:
        if self.is_moon or not self.has_lifeform:
            return 0.0
        m = self.levels[0]
        mine_cost = (60.0 + 1.5 * 15.0) * (1.5 ** m)
        mine_delta = 30.0 * ((m + 1) * (1.1 ** (m + 1)) - (m * (1.1 ** m) if m > 0 else 0.0))
        mine_roi = mine_delta / max(1.0, mine_cost)
        pm1, pc1, pd1 = self.hourly_prod(1.0, single_planet=True)
        base_p1 = max(300.0, pm1 + 1.5 * pc1 + 2.5 * pd1)
        eb_cost = (4000.0 + 1.5 * 2000.0 + 2.5 * 600.0) * (1.48 ** min(25, self.lf_econ_lvl))
        lf_roi = (0.015 * base_p1) / max(1.0, eb_cost)
        if self.lf_unlocked_slots >= 2:
            te_cost = (7000.0 + 1.5 * 5000.0 + 2.5 * 2500.0) * (1.45 ** min(20, self.lf_tech_econ_lvl))
            lf_roi = max(lf_roi, (0.021 * base_p1) / max(1.0, te_cost))
        return clamp(lf_roi / max(1e-6, mine_roi), 0.0, 3.0)

    def to_base_features(self, raid_ctx: tuple[float, ...] = (0.0, 0.0, 0.0, 0.0)) -> list[float]:
        m_cap = max(10000.0, self.storage_cap(self.levels[5]))
        c_cap = max(10000.0, self.storage_cap(self.levels[6]))
        d_cap = max(10000.0, self.storage_cap(self.levels[7]))
        pm, pc, pd = self.hourly_prod(100.0, single_planet=True)
        total_res = max(10000.0, self.metal + self.crystal + self.deut)
        drive_sum = self.tech("combustion_drive") + self.tech("impulse_drive") + self.tech("hyperspace_drive")
        combat_sum = self.tech("weapon_technology") + self.tech("shielding_technology") + self.tech("armor_technology")
        planet_econ = (self.levels[0] + self.levels[1] + self.levels[2]) / 3.0
        emp_econ = self.empire_avg_econ if self.empire_avg_econ > 0.0 else planet_econ
        r68 = raid_ctx[4] if len(raid_ctx) > 4 else 0.0
        r69 = raid_ctx[5] if len(raid_ctx) > 5 else 0.0
        r70 = raid_ctx[6] if len(raid_ctx) > 6 else 0.0
        r71 = raid_ctx[7] if len(raid_ctx) > 7 else 0.0
        lf_m, lf_c, lf_d, lf_ce = self.lifeform_bonuses()
        lf_bottleneck = 1.0 if (self.has_lifeform and (not self.is_moon) and self.lf_unlocked_slots < 18) else 0.0

        return [
            # 0..31: Core v3 features
            clamp(math.log1p(max(0.0, self.metal)) / 20.0, 0.0, 1.5),
            clamp(math.log1p(max(0.0, self.crystal)) / 20.0, 0.0, 1.5),
            clamp(math.log1p(max(0.0, self.deut)) / 20.0, 0.0, 1.5),
            clamp(self.metal / m_cap, 0.0, 2.0),
            clamp(self.crystal / c_cap, 0.0, 2.0),
            clamp(self.deut / d_cap, 0.0, 2.0),
            clamp(self.energy_balance() / 5000.0, -1.0, 1.0),
            clamp(self.used_fields() / max(1, self.max_fields), 0.0, 1.5),
            clamp(self.levels[0] / 50.0, 0.0, 1.5),
            clamp(self.levels[1] / 50.0, 0.0, 1.5),
            clamp(self.levels[2] / 50.0, 0.0, 1.5),
            clamp(self.levels[3] / 40.0, 0.0, 1.5),
            clamp(self.levels[8] / 20.0, 0.0, 1.5),
            clamp(self.levels[9] / 20.0, 0.0, 1.5),
            clamp(self.levels[10] / 20.0, 0.0, 1.5),
            clamp(self.levels[11] / 15.0, 0.0, 1.5),
            clamp(self.tech("astrophysics") / 25.0, 0.0, 1.5),
            clamp(self.tech("plasma_technology") / 25.0, 0.0, 1.5),
            clamp(self.tech("weapon_technology") / 25.0, 0.0, 1.5),
            1.0 if self.cargos > 0 else 0.0,
            1.0 if self.research_busy else 0.0,
            1.0 if self.profile == 0 else 0.0,
            1.0 if self.profile == 1 else 0.0,
            1.0 if self.profile == 2 else 0.0,
            1.0 if self.sub_type == 0 else 0.0,
            1.0 if self.sub_type == 1 else 0.0,
            1.0 if self.sub_type == 2 else 0.0,
            1.0 if self.incoming_threat else 0.0,
            raid_ctx[0],
            raid_ctx[1],
            raid_ctx[2],
            raid_ctx[3],
            # 32..63: Expanded Empire + Fleet + Queue + Class telemetry
            clamp(self.levels[4] / 30.0, 0.0, 1.5),
            clamp(self.levels[5] / 20.0, 0.0, 1.5),
            clamp(self.levels[6] / 20.0, 0.0, 1.5),
            clamp(self.levels[7] / 20.0, 0.0, 1.5),
            clamp((self.max_temp + 140.0) / 300.0, 0.0, 1.5),
            clamp(self.planet_count / 15.0, 0.0, 1.5),
            clamp((self.max_planets() - self.planet_count) / 5.0, -0.5, 1.5),
            clamp(self.fleet_slots_used / max(1, self.fleet_slots_max()), 0.0, 1.5),
            clamp(self.exp_slots_used / max(1, self.exp_slots_max()), 0.0, 1.5),
            clamp(self.tech("energy_technology") / 25.0, 0.0, 1.5),
            clamp(self.tech("computer_technology") / 25.0, 0.0, 1.5),
            clamp(drive_sum / 45.0, 0.0, 1.5),
            clamp(combat_sum / 60.0, 0.0, 1.5),
            clamp(math.log1p(max(0, self.combat_ships)) / 12.0, 0.0, 1.5),
            clamp(math.log1p(max(0, self.defenses)) / 12.0, 0.0, 1.5),
            clamp(math.log1p(max(0, self.cargos)) / 10.0, 0.0, 1.5),
            clamp(math.log1p(max(0.0, pm)) / 20.0, 0.0, 1.5),
            clamp(math.log1p(max(0.0, pc)) / 20.0, 0.0, 1.5),
            clamp(math.log1p(max(0.0, pd)) / 20.0, 0.0, 1.5),
            clamp(math.log1p(max(0, self.solar_satellites)) / 10.0, 0.0, 1.5),
            clamp(math.log1p(max(0, self.crawlers)) / 10.0, 0.0, 1.5),
            clamp(math.log1p(max(0, self.recyclers)) / 10.0, 0.0, 1.5),
            clamp(math.log1p(max(0, self.probes)) / 10.0, 0.0, 1.5),
            clamp(self.building_queue_fill / 5.0, 0.0, 1.5),
            clamp(self.unit_queue_fill / 3.0, 0.0, 1.5),
            1.0 if self.is_moon else 0.0,
            1.0 if self.character_class == 1 else 0.0,
            1.0 if self.character_class == 2 else 0.0,
            1.0 if self.character_class == 3 else 0.0,
            clamp(self.energy_max() / max(1.0, self.energy_used()), 0.0, 2.0),
            clamp((self.metal - 1.5 * self.crystal) / total_res, -1.0, 1.0),
            clamp(self.deut / total_res, 0.0, 1.0),
            # 64..71: Bot AI v6 Empire & Tactical Fleet-Comp Telemetry
            clamp((planet_econ / max(1.0, emp_econ)) / 2.0, 0.0, 1.5),
            clamp((self.tech("intergalactic_research_network") + self.levels[10]) / 30.0, 0.0, 1.5),
            clamp(max(0, self.max_planets() - self.planet_count) / max(1, self.max_planets()), 0.0, 1.0),
            clamp(self.heavy_combat_ratio, 0.0, 1.0),
            clamp(r68, 0.0, 1.0),
            clamp(r69, 0.0, 1.0),
            clamp(r70, 0.0, 1.5),
            clamp(r71, 0.0, 1.5),
            # 72..79: Lifeforms telemetry (v10/v11)
            1.0 if (self.has_lifeform and not self.is_moon) else 0.0,
            clamp(self.lf_unlocked_slots / 18.0, 0.0, 1.0),
            lf_bottleneck,
            clamp(lf_m, 0.0, 2.0),
            clamp(lf_c, 0.0, 2.0),
            clamp(lf_d, 0.0, 2.0),
            clamp(lf_ce, 0.0, 2.0),
            clamp(self.lf_best_roi_vs_mine() / 2.0, 0.0, 1.5),
            # 80..83: Moons telemetry (v10/v11)
            clamp(self.lunar_base / 15.0, 0.0, 1.5),
            clamp(self.sensor_phalanx / 12.0, 0.0, 1.5),
            clamp(self.jump_gate / 3.0, 0.0, 1.5),
            clamp(self.empire_moon_count / 10.0, 0.0, 1.5),
            # 84..89: Project Orion + Alliance War/Class telemetry (v12)
            clamp(self.ias_lvl / 18.0, 0.0, 1.5),
            clamp(math.log1p(max(0.0, self.orion_lithium)) / 14.0, 0.0, 1.5),
            clamp(self.orion_cc_lvl / 25.0, 0.0, 1.5),
            clamp(self.orion_anomalies_ready / 3.0, 0.0, 1.0),
            1.0 if self.in_active_war else 0.0,
            clamp(self.alliance_class / 3.0, 0.0, 1.0),
            # 90..95: War & ACS tactical telemetry (v14)
            clamp(self.war_enemy_in_range, 0.0, 1.0),
            clamp(self.war_enemy_fleet_ratio, 0.0, 1.5),
            1.0 if self.ally_under_attack else 0.0,
            1.0 if self.open_acs_union_available else 0.0,
            clamp(self.war_damage_balance, -1.0, 1.0),
            1.0 if (self.target_is_war_enemy or (len(raid_ctx) >= 4 and raid_ctx[3] >= 0.99 and self.in_active_war)) else 0.0,
            # 96..99: Empire vision & planet specialization (v14)
            1.0 if ((not self.is_moon) and (self.levels[0] < 30 or self.levels[1] < 25 or self.levels[2] < 25)) else 0.0,
            clamp((8.0 - float(self.planet_slot)) / 7.0, -1.0, 1.0),
            clamp(self.empire_resource_surplus, 0.0, 1.5),
            clamp(self.sector_threat_density, 0.0, 1.0),
            # 100..103: Custom modules & GalacticEvents (v14)
            clamp(self.event_research_speed, 0.0, 1.5),
            clamp(self.event_combat_debris_moon, 0.0, 1.5),
            clamp(self.event_expedition, 0.0, 1.5),
            1.0 if (self.has_custom_blueprint or self.pvp_orion_active) else 0.0,
        ]

    def to_features(
        self,
        raid_ctx: tuple[float, ...] = (0.0, 0.0, 0.0, 0.0),
        include_action_signals: bool | None = None,
    ) -> list[float]:
        base = self.to_base_features(raid_ctx)
        is_raid_query = any(abs(v) > 1e-9 for v in raid_ctx)
        if include_action_signals is None:
            include_action_signals = not is_raid_query
        if not include_action_signals:
            return base + [0.0] * (MACRO_ACTION_DIM * 2)
        legal_sig, readiness_sig = compute_action_signals(self)
        return base + legal_sig + readiness_sig


def action_cost(state: SimPlanetState, action_idx: int) -> tuple[float, float, float]:
    if 0 <= action_idx <= 12:
        bm, bc, bd, fac = BUILDING_PRICES[action_idx]
        mult = fac ** state.levels[action_idx]
        return bm * mult, bc * mult, bd * mult
    if 13 <= action_idx <= 27:
        tech_name = TECH_NAMES[action_idx - 13]
        bm, bc, bd, fac = TECH_PRICES[tech_name]
        mult = fac ** state.tech(tech_name)
        return bm * mult, bc * mult, bd * mult
    if 28 <= action_idx <= 46:
        unit_name = UNIT_NAMES[action_idx - 28]
        return UNIT_PRICES[unit_name]
    if 48 <= action_idx <= 51:
        bm, bc, bd, fac = LIFEFORM_PRICES[action_idx]
        lvl = (
            state.lf_pop_lvl
            if action_idx == 48
            else (
                state.lf_econ_lvl
                if action_idx == 49
                else (state.lf_tech_econ_lvl if action_idx == 50 else state.lf_tech_fleet_lvl)
            )
        )
        mult = fac ** min(25, max(0, lvl))
        return bm * mult, bc * mult, bd * mult
    if 52 <= action_idx <= 54:
        bm, bc, bd, fac = BUILDING_PRICES[action_idx]
        lvl = state.lunar_base if action_idx == 52 else (state.sensor_phalanx if action_idx == 53 else state.jump_gate)
        mult = fac ** min(15, max(0, lvl))
        return bm * mult, bc * mult, bd * mult
    if action_idx in ORION_PRICES:
        bm, bc, bd, fac = ORION_PRICES[action_idx]
        lvl = state.ias_lvl if action_idx == 55 else state.orion_cc_lvl
        mult = fac ** min(25, max(0, lvl))
        return bm * mult, bc * mult, bd * mult
    if action_idx == 59:
        return CUSTOM_SHIP_PRICE
    return 0.0, 0.0, 0.0


def _requirements_met(state: SimPlanetState, action_idx: int) -> bool:
    free_fields = state.max_fields - state.used_fields()
    remaining_fields = free_fields - state.building_queue_fill

    # Moon facilities (52..54)
    if 52 <= action_idx <= 54:
        if not state.is_moon or state.building_queue_fill >= 2:
            return False
        if action_idx == 52:  # lunar_base
            return state.lunar_base < 15 and remaining_fields >= 1
        # Hard Moon Anti-Deadlock: phalanx & jump_gate require >= 2 free fields
        if remaining_fields <= 1:
            return False
        if action_idx == 53:  # sensor_phalanx
            return state.lunar_base >= 1 and state.sensor_phalanx < 12
        # 54: jump_gate
        return (
            state.lunar_base >= 1
            and state.tech("hyperspace_technology") >= 7
            and state.empire_moon_count >= 2
            and state.jump_gate == 0
        )

    # Lifeforms macro actions (48..51)
    if 48 <= action_idx <= 51:
        if state.is_moon or not state.has_lifeform or state.energy_balance() < 0.0:
            return False
        if action_idx == 48:
            return state.lf_unlocked_slots < 18
        if action_idx == 49:
            return state.lf_econ_lvl < 25
        if action_idx == 50:
            return state.lf_unlocked_slots >= 2 and state.lf_tech_econ_lvl < 20
        return state.lf_unlocked_slots >= 4 and state.lf_tech_fleet_lvl < 20

    if action_idx <= 12:
        if state.is_moon:
            if action_idx not in (8, 9):
                return False
            # Hard Moon Anti-Deadlock: when <= 1 field remains, ONLY lunar_base (52) is legal!
            if remaining_fields <= 1:
                return False
            return state.levels[action_idx] < 12
        # Reserve 1 planet field on non-moons so terraformer stays reachable before full saturation
        effective_limit = state.max_fields if action_idx == 12 else max(0, state.max_fields - 1)
        if state.used_fields() + state.building_queue_fill >= effective_limit:
            return False
        if action_idx == 4:
            return state.levels[2] >= 5 and state.tech("energy_technology") >= 3
        if action_idx == 11:
            return state.levels[8] >= 10 and state.tech("computer_technology") >= 10
        if action_idx == 12:
            return state.levels[11] >= 1 and state.tech("energy_technology") >= 12 and state.energy_balance() >= 0
        return True

    if 13 <= action_idx <= 27:
        if state.is_moon or state.research_busy:
            return False
        lab = state.levels[10]
        if lab < 1:
            return False
        tname = TECH_NAMES[action_idx - 13]
        if tname == "astrophysics":
            return lab >= 3 and state.tech("espionage_technology") >= 4 and state.tech("impulse_drive") >= 3
        if tname == "energy_technology":
            return lab >= 1
        if tname == "plasma_technology":
            return lab >= 4 and state.tech("energy_technology") >= 8 and state.tech("laser_technology") >= 10 and state.tech("ion_technology") >= 5
        if tname == "computer_technology":
            return lab >= 1
        if tname == "espionage_technology":
            return lab >= 3
        if tname == "weapon_technology":
            return lab >= 4
        if tname == "shielding_technology":
            return lab >= 6 and state.tech("energy_technology") >= 3
        if tname == "armor_technology":
            return lab >= 2
        if tname == "combustion_drive":
            return lab >= 1 and state.tech("energy_technology") >= 1
        if tname == "impulse_drive":
            return lab >= 2 and state.tech("energy_technology") >= 1
        if tname == "hyperspace_drive":
            return lab >= 7 and state.tech("hyperspace_technology") >= 3
        if tname == "laser_technology":
            return lab >= 1 and state.tech("energy_technology") >= 2
        if tname == "ion_technology":
            return lab >= 4 and state.tech("laser_technology") >= 5 and state.tech("energy_technology") >= 4
        if tname == "hyperspace_technology":
            return lab >= 7 and state.tech("energy_technology") >= 5 and state.tech("shielding_technology") >= 5
        if tname == "intergalactic_research_network":
            return lab >= 10 and state.tech("computer_technology") >= 8 and state.tech("hyperspace_technology") >= 8
        return False

    if 28 <= action_idx <= 46:
        sy = state.levels[9]
        if sy < 1 or state.unit_queue_fill >= 3:
            return False
        uname = UNIT_NAMES[action_idx - 28]
        if uname == "small_cargo":
            return sy >= 2 and state.tech("combustion_drive") >= 2
        if uname == "large_cargo":
            return sy >= 4 and state.tech("combustion_drive") >= 6
        if uname == "light_fighter":
            return sy >= 1 and state.tech("combustion_drive") >= 1
        if uname == "heavy_fighter":
            return sy >= 3 and state.tech("armor_technology") >= 2 and state.tech("impulse_drive") >= 2
        if uname == "cruiser":
            return sy >= 5 and state.tech("impulse_drive") >= 4 and state.tech("ion_technology") >= 2
        if uname == "battle_ship":
            return sy >= 7 and state.tech("hyperspace_drive") >= 4
        if uname == "battlecruiser":
            return sy >= 8 and state.tech("hyperspace_technology") >= 5 and state.tech("hyperspace_drive") >= 5 and state.tech("laser_technology") >= 12
        if uname == "destroyer":
            return sy >= 9 and state.tech("hyperspace_drive") >= 6 and state.tech("hyperspace_technology") >= 5
        if uname == "bomber":
            return sy >= 8 and state.tech("impulse_drive") >= 6 and state.tech("plasma_technology") >= 5
        if uname == "recycler":
            return sy >= 4 and state.tech("combustion_drive") >= 6 and state.tech("shielding_technology") >= 2
        if uname == "espionage_probe":
            return sy >= 3 and state.tech("combustion_drive") >= 3 and state.tech("espionage_technology") >= 2
        if uname == "solar_satellite":
            return not state.is_moon and sy >= 1
        if uname == "pathfinder":
            return sy >= 5 and state.tech("hyperspace_drive") >= 2 and state.character_class == 3
        if uname == "rocket_launcher":
            return sy >= 1
        if uname == "light_laser":
            return sy >= 2 and state.tech("energy_technology") >= 1 and state.tech("laser_technology") >= 3
        if uname == "heavy_laser":
            return sy >= 4 and state.tech("energy_technology") >= 3 and state.tech("laser_technology") >= 6
        if uname == "gauss_cannon":
            return sy >= 6 and state.tech("energy_technology") >= 6 and state.tech("weapon_technology") >= 3 and state.tech("shielding_technology") >= 1
        if uname == "plasma_turret":
            return sy >= 8 and state.tech("plasma_technology") >= 7
        if uname == "colony_ship":
            return sy >= 4 and state.tech("impulse_drive") >= 3 and state.planet_count < state.max_planets()
        return False

    # 47: save_resources (always allowed on moons; on planets blocked during energy deficit or near overflow)
    if action_idx in (55, 56):
        if state.is_moon or state.energy_balance() < 0:
            return False
        if action_idx == 55:  # orion:upgrade_ias
            return (
                state.building_queue_fill < 2
                and remaining_fields >= 10
                and state.ias_lvl < 18
                and state.tech("astrophysics") >= 5
                and state.levels[9] >= 5
                and state.tech("combustion_drive") >= 1
            )
        # 56: orion:upgrade_control_center
        return state.ias_lvl >= 1 and (not state.orion_cc_busy) and state.orion_cc_lvl < 25

    if action_idx in (57, 58, 59):
        if state.is_moon or state.energy_balance() < 0:
            return False
        if action_idx == 57:  # acs:launch_or_join_attack
            return (
                state.combat_ships >= 20
                and (state.fleet_slots_max() - state.fleet_slots_used) >= 2
                and (state.in_active_war or state.open_acs_union_available)
            )
        if action_idx == 58:  # acs:defend_ally
            return (
                state.combat_ships >= 20
                and (state.fleet_slots_max() - state.fleet_slots_used) >= 2
                and state.ally_under_attack
            )
        # 59: ship_architect:build_custom_ship
        return state.has_custom_blueprint and state.levels[9] >= 6 and state.unit_queue_fill < 3

    if state.is_moon:
        return True
    if state.energy_balance() < 0:
        return False
    return True


def _is_action_prereq_ok(state: SimPlanetState, action_idx: int) -> bool:
    """Check OGame prerequisites, queue limits, PHP-parity caps, and incremental mine energy guards."""
    if not (0 <= action_idx < MACRO_ACTION_DIM):
        return False
    if not _requirements_met(state, action_idx):
        return False

    eb = state.energy_balance()
    free_fields = state.max_fields - state.used_fields()
    remaining_fields = free_fields - state.building_queue_fill
    econ_lvl = (state.levels[0] + state.levels[1] + state.levels[2]) / 3.0

    if action_idx <= 12:
        if state.building_queue_fill >= 2:
            return False
        if action_idx in (0, 1, 2):
            if eb <= 0 or (state.levels[3] == 0 and state.levels[4] == 0):
                return False
            factor = 20.0 if action_idx == 2 else 10.0
            cur_lvl = state.levels[action_idx]
            nxt_lvl = cur_lvl + 1
            delta_e = math.ceil(factor * nxt_lvl * (1.1 ** nxt_lvl)) - (
                math.ceil(factor * cur_lvl * (1.1 ** cur_lvl)) if cur_lvl > 0 else 0
            )
            if eb < max(1, delta_e):
                return False
        elif action_idx == 3:
            if eb >= 0 and state.levels[4] >= 8 and (eb >= 100 or remaining_fields <= 5):
                return False
        elif action_idx in (5, 6, 7):
            cur_lvl = state.levels[action_idx]
            if econ_lvl >= 42.0:
                storage_cap = 26
            elif econ_lvl >= 34.0:
                storage_cap = 22
            elif econ_lvl >= 26.0:
                storage_cap = 18
            elif econ_lvl >= 18.0:
                storage_cap = 14
            else:
                storage_cap = 11
            if cur_lvl >= storage_cap:
                return False
            res_amt = state.metal if action_idx == 5 else (state.crystal if action_idx == 6 else state.deut)
            cap_amt = max(10000.0, state.storage_cap(cur_lvl))
            ratio = res_amt / cap_amt
            if cur_lvl >= 1 and ratio < 0.72:
                return False
            if (not state.is_moon) and remaining_fields <= 3 and cur_lvl >= 10 and ratio < 0.92:
                return False
        elif action_idx == 12:
            if free_fields > 10:
                return False
        return True

    if 28 <= action_idx <= 46:
        if action_idx == 39:
            return eb < 50.0
        if (not state.is_moon) and eb < 0.0:
            return False
        if action_idx == 38:
            probe_cap = 120 if state.profile == 1 else 75
            return state.probes < probe_cap
        if action_idx == 37:
            rec_cap = min(2500, max(30, int(math.ceil(state.combat_ships * 0.25)) + 40))
            return state.recyclers < rec_cap
        if action_idx in (28, 29):
            prof_cargo_cap = 4000 if state.profile == 0 else (8000 if state.profile == 1 else 5000)
            cargo_cap = min(prof_cargo_cap, max(120, int(round(30.0 * (1.18 ** min(28.0, econ_lvl))))))
            if state.cargos >= cargo_cap:
                return False
            if action_idx == 28 and econ_lvl >= 12.0 and state.cargos >= min(600, int(math.ceil(cargo_cap / 4.0))):
                return False
            return True
        target_combat, target_def = target_military_caps(state)
        if action_idx in (41, 42, 43, 44, 45):
            return state.defenses < target_def
        if action_idx in (30, 31, 32, 33, 34, 35, 36, 40):
            return state.combat_ships < target_combat
        return True

    return True


def is_action_valid(state: SimPlanetState, action_idx: int) -> bool:
    """Check OGame legality + affordability + energy/moon/lifeform guards."""
    legal, _ = compute_action_signals(state)
    return 0 <= action_idx < MACRO_ACTION_DIM and legal[action_idx] > 0.5


def valid_action_mask(state: SimPlanetState) -> list[bool]:
    legal, _ = compute_action_signals(state)
    return [v > 0.5 for v in legal]


def compute_action_signals(state: SimPlanetState) -> tuple[list[float], list[float]]:
    """Compute exact 55D legal_mask and 55D action_readiness matching PHP BotAiFfiService 1:1."""
    m_cap = max(10000.0, state.storage_cap(state.levels[5]))
    c_cap = max(10000.0, state.storage_cap(state.levels[6]))
    d_cap = max(10000.0, state.storage_cap(state.levels[7]))

    legal = [0.0] * MACRO_ACTION_DIM
    readiness = [0.0] * MACRO_ACTION_DIM
    any_legal = False

    for a in range(MACRO_ACTION_DIM):
        if a == 47:
            continue
        if not _is_action_prereq_ok(state, a):
            continue
        cm, cc, cd = action_cost(state, a)
        if state.metal >= cm and state.crystal >= cc and state.deut >= cd:
            legal[a] = 1.0
            readiness[a] = 1.0
            any_legal = True
        elif (not state.is_moon) and (cm > m_cap or cc > c_cap or cd > d_cap):
            readiness[a] = 0.05
        else:
            rm = (state.metal / cm) if cm > 0.0 else 1.0
            rc = (state.crystal / cc) if cc > 0.0 else 1.0
            rd = (state.deut / cd) if cd > 0.0 else 1.0
            readiness[a] = clamp(min(rm, rc, rd), 0.0, 1.0)

    # 47: save_resources (parity with PHP 9b3540a4 save_overflow_guard: block on energy deficit,
    # legally buildable overflow store, or metal+crystal >= 95% when any other action is legal)
    can_upgrade_overflow = (not state.is_moon) and (
        ((state.metal / m_cap) >= 0.88 and legal[5] >= 0.5)
        or ((state.crystal / c_cap) >= 0.88 and legal[6] >= 0.5)
        or ((state.deut / d_cap) >= 0.88 and legal[7] >= 0.5)
    )
    mc_full = (not state.is_moon) and (state.metal / m_cap) >= 0.95 and (state.crystal / c_cap) >= 0.95
    eb_ok = state.is_moon or (state.energy_balance() >= 0.0)
    if (eb_ok and not can_upgrade_overflow and not mc_full) or not any_legal:
        legal[47] = 1.0

    best_save_prog = 0.0
    for k in SAVE_TARGET_BUCKETS:
        rk = readiness[k]
        if 0.25 <= rk < 1.0 and rk > best_save_prog:
            best_save_prog = rk
    readiness[47] = best_save_prog

    return legal, readiness


def compute_strategy_targets(state: SimPlanetState) -> tuple[float, list[float]]:
    """Compute optimal continuous batch_scale and 4 strategy scalars in [0, 1]."""
    res_total = state.metal + state.crystal * 1.5 + state.deut * 2.5
    base_scale = clamp(math.log1p(max(0.0, res_total)) / 18.0, 0.10, 0.95)
    if state.profile == 1:
        base_scale = clamp(base_scale + 0.15, 0.15, 1.0)
    elif state.sub_type == 0:
        base_scale = clamp(base_scale * 0.85, 0.10, 0.90)

    astro = state.tech("astrophysics")
    exp_headroom = clamp((state.exp_slots_max() - state.exp_slots_used) / 3.0, 0.0, 1.0) if astro >= 1 else 0.0
    exp_appetite = clamp(
        (0.55 if state.profile == 2 else 0.35) * exp_headroom + (0.20 if state.character_class == 3 else 0.0),
        0.0,
        1.0,
    )

    imbalance = abs(state.metal - 1.5 * state.crystal) / max(20000.0, state.metal + state.crystal + state.deut)
    deut_short = 1.0 if state.deut < 25000.0 and state.metal > 300000.0 else 0.0
    merchant_urgency = clamp(0.20 + 0.55 * imbalance + 0.35 * deut_short, 0.0, 1.0)

    colony_room = clamp((state.max_planets() - state.planet_count) / 3.0, 0.0, 1.0)
    colonize_priority = clamp(0.85 * colony_room if colony_room > 0 else 0.05, 0.0, 1.0)

    fleet_agg = 0.25 if state.profile == 0 else (0.78 if state.profile == 1 else 0.42)
    if state.sub_type == 2:
        fleet_agg += 0.18
    elif state.sub_type == 0:
        fleet_agg -= 0.15
    if state.character_class == 2:
        fleet_agg += 0.10
    fleet_agg = clamp(fleet_agg, 0.05, 1.0)

    acs_appetite = 0.15
    if state.ally_under_attack:
        acs_appetite += 0.35
    if state.open_acs_union_available:
        acs_appetite += 0.30
    if state.in_active_war and state.war_enemy_fleet_ratio >= 0.4:
        acs_appetite += 0.25
    if state.profile == 1 or state.alliance_class == 1:
        acs_appetite += 0.15
    acs_appetite = clamp(acs_appetite, 0.05, 1.0)

    if state.in_active_war:
        war_posture = 0.62
        if state.alliance_class == 1:
            war_posture += 0.18
        if state.war_enemy_in_range > 0.2:
            war_posture += 0.12
        if state.war_damage_balance < 0.0:
            war_posture += 0.10
    else:
        war_posture = 0.15 + (0.12 if state.profile == 1 else 0.0)
    war_posture = clamp(war_posture, 0.05, 1.0)

    return base_scale, [exp_appetite, merchant_urgency, colonize_priority, fleet_agg, acs_appetite, war_posture]


def target_military_caps(state: SimPlanetState) -> tuple[int, int]:
    """Compute economy-proportional (target_combat_ships, target_defenses) caps per archetype."""
    econ_lvl = (state.levels[0] + state.levels[1] + state.levels[2]) / 3.0
    if state.is_moon:
        return 250, 250
    if econ_lvl < 8.0:
        target_combat = 5 if (state.profile == 1 or state.sub_type == 2) else 0
        target_def = 10
        return target_combat, target_def

    base = int(8.0 * (1.22 ** min(25.0, econ_lvl - 8.0)))
    ship_mult = 1.8 if state.profile == 1 else (0.75 if state.profile == 0 else 1.0)
    def_mult = 0.7 if state.profile == 1 else (1.3 if state.profile == 0 else 1.0)
    if state.sub_type == 2:
        ship_mult *= 1.5
        def_mult *= 0.6
    elif state.sub_type == 0:
        ship_mult *= 0.5
        def_mult *= 2.0

    return max(5, int(base * ship_mult)), max(10, int(base * def_mult))


def _estimate_mine_roi_payback_h(state: SimPlanetState, action_idx: int) -> float:
    """Compute exact payback time in hours (cost_eq / delta_empire_prod_h) for mines, plasma, astro, LF econ."""
    cm, cc, cd = action_cost(state, action_idx)
    cost_eq = cm + 1.5 * cc + 2.5 * cd
    if cost_eq <= 0.0:
        return 1e9
    base_p = state.weighted_prod_h(SIM_SPEED)
    if action_idx in (0, 1, 2):
        lvl = state.levels[action_idx]
        state.levels[action_idx] = lvl + 1
        delta_p = state.weighted_prod_h(SIM_SPEED) - base_p
        state.levels[action_idx] = lvl
        return cost_eq / max(1.0, delta_p) if delta_p > 0.0 else 1e9
    if action_idx == 15:  # plasma_technology
        lvl = state.tech("plasma_technology")
        state.techs["plasma_technology"] = lvl + 1
        delta_p = state.weighted_prod_h(SIM_SPEED) - base_p
        state.techs["plasma_technology"] = lvl
        return cost_eq / max(1.0, delta_p) if delta_p > 0.0 else 1e9
    if action_idx == 13:  # astrophysics
        delta_p = base_p * (0.225 / max(1.0, 1.0 + 0.45 * max(0, state.planet_count - 1)))
        return cost_eq / max(1.0, delta_p) if delta_p > 0.0 else 1e9
    if action_idx == 49:  # lifeform:econ_building
        lvl = state.lf_econ_lvl
        state.lf_econ_lvl = lvl + 1
        delta_p = state.weighted_prod_h(SIM_SPEED) - base_p
        state.lf_econ_lvl = lvl
        return cost_eq / max(1.0, delta_p) if delta_p > 0.0 else 1e9
    if action_idx == 50:  # lifeform:tech_econ
        lvl = state.lf_tech_econ_lvl
        state.lf_tech_econ_lvl = lvl + 1
        delta_p = state.weighted_prod_h(SIM_SPEED) - base_p
        state.lf_tech_econ_lvl = lvl
        return cost_eq / max(1.0, delta_p) if delta_p > 0.0 else 1e9
    return 1e9


def roi_reference_action(state: SimPlanetState) -> tuple[int, float, list[float]]:
    """Deterministic mathematical ROI reference player covering Planets, Lifeforms, and Moons."""
    legal_f, readiness = compute_action_signals(state)
    mask = [v > 0.5 for v in legal_f]
    batch_scale, strategy = compute_strategy_targets(state)

    # 0. Moon facility progression (anti-deadlock lunar_base -> robot -> jump_gate / phalanx)
    if state.is_moon:
        free_fields = max(0, state.max_fields - state.used_fields())
        if free_fields <= 2 and mask[52]:
            return 52, batch_scale, strategy
        if mask[54]:
            return 54, batch_scale, strategy
        if state.levels[8] < 4 and mask[8]:
            return 8, batch_scale, strategy
        if state.sensor_phalanx < 6 and mask[53]:
            return 53, batch_scale, strategy
        if state.lunar_base < 8 and mask[52]:
            return 52, batch_scale, strategy
        if state.levels[8] < 8 and mask[8]:
            return 8, batch_scale, strategy
        if mask[53]:
            return 53, batch_scale, strategy
        if mask[47]:
            return 47, batch_scale, strategy
        for idx, ok in enumerate(mask):
            if ok:
                return idx, batch_scale, strategy
        return 47, batch_scale, strategy

    # 1. Energy recovery
    eb = state.energy_balance()
    free_fields = max(0, state.max_fields - state.used_fields())
    if eb < 20 or (state.levels[3] == 0 and state.levels[4] == 0):
        prefer_fusion = mask[4] and state.deut > 500.0 and (state.levels[3] >= 18 or free_fields <= 10 or state.levels[4] >= 8)
        if prefer_fusion:
            return 4, batch_scale, strategy
        if mask[3]:
            return 3, batch_scale, strategy
        if mask[4]:
            return 4, batch_scale, strategy
        if mask[39] and state.max_temp > -40:
            return 39, clamp(abs(eb) / 1500.0, 0.15, 1.0), strategy

    # 2. Storage overflow protection >= 82%
    m_cap = max(10000.0, state.storage_cap(state.levels[5]))
    c_cap = max(10000.0, state.storage_cap(state.levels[6]))
    d_cap = max(10000.0, state.storage_cap(state.levels[7]))
    if state.metal / m_cap >= 0.82 and mask[5]:
        return 5, batch_scale, strategy
    if state.crystal / c_cap >= 0.82 and mask[6]:
        return 6, batch_scale, strategy
    if state.deut / d_cap >= 0.82 and mask[7]:
        return 7, batch_scale, strategy

    # 3. Tight planet fields -> Terraformer
    if free_fields <= 5 and mask[12]:
        return 12, batch_scale, strategy

    # 4. Immediate colony expansion
    if state.planet_count < state.max_planets() and mask[46]:
        return 46, 0.1, strategy

    # 5. Pre-mine power when mines are energy-blocked
    if eb >= 0 and not any(mask[i] for i in (0, 1, 2)):
        min_delta_e = min(
            math.ceil((20.0 if i == 2 else 10.0) * (state.levels[i] + 1) * (1.1 ** (state.levels[i] + 1)))
            - (math.ceil((20.0 if i == 2 else 10.0) * state.levels[i] * (1.1 ** state.levels[i])) if state.levels[i] > 0 else 0)
            for i in (0, 1, 2)
        )
        if eb < min_delta_e:
            prefer_fusion = mask[4] and (state.levels[3] >= 18 or free_fields <= 10 or state.levels[4] >= 8)
            if prefer_fusion:
                return 4, batch_scale, strategy
            if mask[3]:
                return 3, batch_scale, strategy
            if mask[4]:
                return 4, batch_scale, strategy
            if mask[39] and state.max_temp > -40:
                return 39, 0.25, strategy

    # 6. Build speed acceleration (Robot / Nanite)
    econ_lvl = (state.levels[0] + state.levels[1] + state.levels[2]) / 3.0
    m_cm, m_cc, _ = action_cost(state, 0)
    mine_build_h = (m_cm + m_cc) / (2500.0 * (1.0 + state.levels[8]) * (2.0 ** state.levels[11]) * SIM_SPEED)
    if mine_build_h > 1.5:
        if mask[11]:
            return 11, batch_scale, strategy
        if state.levels[8] < 10 and mask[8]:
            return 8, batch_scale, strategy

    # 6.5. Lifeforms pop unlock up to relevant slot tier when cheap relative to mines
    if state.has_lifeform and mask[48] and state.lf_unlocked_slots < min(18, int(econ_lvl * 0.7) + 2):
        cm_lf, cc_lf, cd_lf = action_cost(state, 48)
        if (cm_lf + 1.5 * cc_lf + 2.5 * cd_lf) <= max(20000.0, state.weighted_prod_h(SIM_SPEED) * 0.8):
            return 48, batch_scale, strategy

    # 6.6. V14 War/ACS & ShipArchitect emergency / wartime response
    if state.ally_under_attack and len(mask) > 58 and mask[58]:
        return 58, batch_scale, strategy
    if (state.in_active_war or state.open_acs_union_available) and len(mask) > 57 and mask[57]:
        if state.open_acs_union_available or state.war_enemy_in_range >= 0.45:
            return 57, batch_scale, strategy
    if state.in_active_war and (state.alliance_class == 1 or state.profile == 1 or state.war_enemy_in_range >= 0.50):
        target_combat_war, _ = target_military_caps(state)
        if state.combat_ships < int(target_combat_war * 0.85):
            for war_a in (59, 34, 33, 35, 32, 36, 30):
                if war_a < len(mask) and mask[war_a]:
                    return war_a, batch_scale, strategy

    # 7. Exact ROI ranking over mines + plasma + astrophysics + Lifeforms econ
    roi_candidates: list[tuple[float, int]] = []
    for cand in (0, 1, 2, 13, 15, 49, 50):
        if mask[cand]:
            payback = _estimate_mine_roi_payback_h(state, cand)
            if state.profile == 2 and cand in (13, 15, 50):
                payback *= 0.70
            elif state.profile == 0 and cand in (0, 1, 2, 15, 49, 50):
                payback *= 0.85
            roi_candidates.append((payback, cand))
    if roi_candidates:
        roi_candidates.sort(key=lambda pair: pair[0])
        if state.profile == 1 and econ_lvl >= 10.0:
            if state.has_lifeform and mask[51] and state.lf_tech_fleet_lvl < 8:
                return 51, batch_scale, strategy
            target_combat, _ = target_military_caps(state)
            if state.combat_ships < int(target_combat * 0.5):
                for raider_a in (18, 19, 20, 22, 23, 34, 32, 33, 30, 29):
                    if mask[raider_a]:
                        return raider_a, batch_scale, strategy
        return roi_candidates[0][1], batch_scale, strategy

    # 8. Smart saving when high-ROI target is >= 65% ready (aligned with V13b/V14 save reward)
    if mask[47] and readiness[47] >= 0.65:
        return 47, batch_scale, strategy

    # 9. Essential tech & facility unlocks + LF fleet tech
    prereq_order = [10, 14, 16, 17, 21, 22, 24, 25, 26, 23, 27, 8, 9, 29, 28, 51, 48]
    if state.profile == 1 or state.sub_type == 2:
        prereq_order = [51, 18, 19, 20, 22, 23, 34, 32, 33, 30, 29, 37, 38] + prereq_order
    elif state.sub_type == 0 or state.incoming_threat:
        total_res_eq = state.metal + 1.5 * state.crystal + 2.5 * state.deut
        need_def_pow = max(40.0, total_res_eq / 5000.0)
        if state.defense_power < need_def_pow:
            prereq_order = [45, 44, 43, 42, 41] + prereq_order

    for idx in prereq_order:
        if mask[idx]:
            return idx, batch_scale, strategy

    if mask[47]:
        return 47, batch_scale, strategy

    for idx, ok in enumerate(mask):
        if ok:
            return idx, batch_scale, strategy
    return 47, batch_scale, strategy


heuristic_teacher_v4 = roi_reference_action


def generate_synthetic_macro_dataset(
    n_samples: int = 30000,
    seed: int = 101,
) -> list[tuple[list[float], int, float, list[float]]]:
    """Generate unified 4-tier + Lifeforms + Moons 194D curriculum labeled by ROI teacher."""
    rng = random.Random(seed)
    rows: list[tuple[list[float], int, float, list[float]]] = []

    for i in range(n_samples):
        is_moon = rng.random() < 0.08
        tier = i % 4
        if is_moon:
            lb = rng.randint(0, 6)
            rob = rng.randint(0, min(8, max(0, lb * 2))) if lb > 0 else 0
            sy = rng.randint(0, min(6, max(0, lb))) if lb > 0 else 0
            phx = rng.randint(0, min(6, lb)) if lb > 0 else 0
            jg = 0 if rng.random() < 0.85 else (1 if lb >= 2 else 0)
            used_m = rob + sy + lb + phx + jg
            # Include 1-field fresh moons & tight-field moons to hammer the anti-deadlock invariant
            max_f = 1 if lb == 0 else max(used_m + rng.choice([1, 1, 2, 3, 5]), 1 + lb * 3)
            m_res = rng.uniform(25_000, 5_000_000)
            c_res = rng.uniform(45_000, 7_000_000)
            d_res = rng.uniform(25_000, 4_000_000)
            techs = {
                "hyperspace_technology": rng.randint(4, 12),
                "astrophysics": rng.randint(5, 16),
                "computer_technology": rng.randint(6, 14),
            }
            state = SimPlanetState(
                profile=i % 3,
                sub_type=(i // 3) % 3,
                metal=m_res,
                crystal=c_res,
                deut=d_res,
                levels=[0, 0, 0, 0, 0, 0, 0, 0, rob, sy, 0, 0, 0],
                techs=techs,
                max_temp=rng.randint(-50, 30),
                planet_count=rng.randint(3, 10),
                building_queue_fill=0 if rng.random() < 0.85 else 1,
                is_moon=True,
                character_class=rng.choice([0, 1, 2, 3]),
                max_fields=max_f,
                lunar_base=lb,
                sensor_phalanx=phx,
                jump_gate=jg,
                empire_moon_count=rng.randint(1, 5),
            )
        else:
            if tier == 0:
                m_res, c_res, d_res = rng.uniform(300, 35000), rng.uniform(200, 20000), rng.uniform(0, 10000)
                min_lvl, max_lvl = 0, 9
            elif tier == 1:
                m_res, c_res, d_res = rng.uniform(30000, 900000), rng.uniform(15000, 450000), rng.uniform(5000, 220000)
                min_lvl, max_lvl = 8, 21
            elif tier == 2:
                m_res, c_res, d_res = rng.uniform(400_000, 12_000_000), rng.uniform(200_000, 6_000_000), rng.uniform(80_000, 3_000_000)
                min_lvl, max_lvl = 20, 31
            else:
                m_res, c_res, d_res = rng.uniform(2_000_000, 50_000_000), rng.uniform(1_000_000, 24_000_000), rng.uniform(400_000, 12_000_000)
                min_lvl, max_lvl = 28, 36

            techs = {
                "astrophysics": rng.randint(0 if tier == 0 else tier * 4, min(21, max_lvl // 2 + 3)),
                "energy_technology": rng.randint(0 if tier == 0 else tier * 4, min(20, max_lvl // 2 + 3)),
                "plasma_technology": rng.randint(0 if tier <= 1 else tier * 3, min(18, max_lvl // 2 + 1)),
                "computer_technology": rng.randint(1 if tier == 0 else tier * 4, min(18, max_lvl // 2 + 3)),
                "espionage_technology": rng.randint(0 if tier == 0 else tier * 3, min(16, max_lvl // 2 + 2)),
                "weapon_technology": rng.randint(0 if tier == 0 else tier * 3, min(18, max_lvl // 2 + 2)),
                "shielding_technology": rng.randint(0 if tier == 0 else tier * 3, min(18, max_lvl // 2 + 2)),
                "armor_technology": rng.randint(0 if tier == 0 else tier * 3, min(18, max_lvl // 2 + 2)),
                "combustion_drive": rng.randint(0 if tier == 0 else tier * 3, min(16, max_lvl // 2 + 2)),
                "impulse_drive": rng.randint(0 if tier == 0 else tier * 3, min(14, max_lvl // 2 + 1)),
                "hyperspace_drive": rng.randint(0 if tier <= 1 else tier * 2, min(14, max_lvl // 2)),
                "laser_technology": rng.randint(0 if tier == 0 else tier * 3, min(16, max_lvl // 2 + 2)),
                "ion_technology": rng.randint(0 if tier <= 1 else tier * 2, min(12, max_lvl // 2)),
                "hyperspace_technology": rng.randint(0 if tier <= 1 else tier * 2, min(13, max_lvl // 2)),
                "intergalactic_research_network": rng.randint(0, 7 if tier == 3 else (4 if tier == 2 else 1)),
            }

            lv0 = rng.randint(min_lvl, max_lvl)
            lv1 = rng.randint(max(0, min_lvl - 2), max(1, max_lvl - 1))
            lv2 = rng.randint(max(0, min_lvl - 4), max(1, max_lvl - 2))
            sol = 0 if (tier == 0 and rng.random() < 0.12) else rng.randint(max(1, lv0 - 3), min(35, lv0 + 4))
            fus = rng.randint(11, 18) if tier == 3 else (rng.randint(6, 14) if tier == 2 else rng.randint(0, max(1, max_lvl // 3)))
            st0 = rng.randint(8, 14) if tier == 3 else rng.randint(0, max(2, max_lvl // 2))
            st1 = rng.randint(7, 13) if tier == 3 else rng.randint(0, max(2, max_lvl // 2))
            st2 = rng.randint(6, 12) if tier == 3 else rng.randint(0, max(2, max_lvl // 2))
            rob = rng.randint(10, 14) if tier >= 2 else rng.randint(0, min(12, max_lvl // 2 + 2))
            sy = rng.randint(8, 14) if tier >= 2 else rng.randint(0, min(12, max_lvl // 2 + 2))
            lab = rng.randint(8, 14) if tier >= 2 else rng.randint(0, min(12, max_lvl // 2 + 2))
            nan = rng.randint(2, 6) if tier == 3 else (rng.randint(1, 4) if tier == 2 else rng.randint(0, 2 if tier == 1 else 0))
            tf = rng.randint(1, 4) if tier == 3 else (rng.randint(0, 3) if tier == 2 else 0)
            used_p = lv0 + lv1 + lv2 + sol + fus + st0 + st1 + st2 + rob + sy + lab + nan + tf
            max_f = used_p + (rng.choice([1, 2, 3, 5, 12]) if tier >= 2 else rng.randint(20, 100))

            combat_cnt = rng.randint(0, 2500 if tier >= 2 else (200 if tier == 1 else 15))
            planet_cnt = rng.randint(1, max(1, 1 + (techs["astrophysics"] + 1) // 2))
            planet_econ_avg = (lv0 + lv1 + lv2) / 3.0
            has_lf = rng.random() < 0.85
            lf_pop = rng.randint(0, 18) if has_lf else 0
            lf_ec = rng.randint(0, min(20, tier * 5 + 4)) if has_lf else 0
            lf_te = rng.randint(0, min(15, tier * 4 + 2)) if (has_lf and lf_pop >= 2) else 0
            lf_tf = rng.randint(0, min(15, tier * 4 + 2)) if (has_lf and lf_pop >= 4) else 0

            state = SimPlanetState(
                profile=i % 3,
                sub_type=(i // 3) % 3,
                metal=m_res,
                crystal=c_res,
                deut=d_res,
                levels=[lv0, lv1, lv2, sol, fus, st0, st1, st2, rob, sy, lab, nan, tf],
                techs=techs,
                solar_satellites=rng.randint(0, 450 if tier >= 2 else 30),
                crawlers=rng.randint(0, 200 if tier >= 2 else 0),
                cargos=0 if (tier == 0 and rng.random() < 0.45) else rng.randint(2, 800),
                combat_ships=combat_cnt,
                defenses=rng.randint(0, 3000 if tier >= 2 else 40),
                recyclers=rng.randint(0, 120 if tier >= 1 else 5),
                probes=rng.randint(0, 150),
                max_temp=rng.randint(-80, 120),
                planet_count=planet_cnt,
                fleet_slots_used=rng.randint(0, 6),
                exp_slots_used=rng.randint(0, 3),
                building_queue_fill=rng.randint(0, 2),
                unit_queue_fill=rng.randint(0, 2),
                is_moon=False,
                character_class=rng.choice([0, 1, 2, 3]),
                research_busy=rng.random() < 0.20,
                max_fields=max_f,
                incoming_threat=rng.random() < 0.08,
                empire_avg_econ=max(1.0, planet_econ_avg * rng.uniform(0.65, 1.50)) if planet_cnt > 1 else 0.0,
                heavy_combat_ratio=rng.uniform(0.0, 0.85) if (tier > 0 and combat_cnt > 0) else 0.0,
                colony_warmup=rng.uniform(0.0, 1.0) if (planet_cnt > 1 and rng.random() < 0.35) else 0.0,
                has_lifeform=has_lf,
                lf_pop_lvl=lf_pop,
                lf_unlocked_slots=lf_pop,
                lf_econ_lvl=lf_ec,
                lf_tech_econ_lvl=lf_te,
                lf_tech_fleet_lvl=lf_tf,
                empire_moon_count=rng.randint(0, 3) if tier >= 2 else 0,
                ias_lvl=0 if tier == 0 else (rng.randint(0, 4) if tier == 1 else rng.randint(0, 12)),
                orion_lithium=rng.uniform(0.0, 500_000.0) if tier >= 1 else 0.0,
                orion_cc_lvl=rng.randint(0, 3) if tier <= 1 else rng.randint(0, 15),
                orion_cc_busy=rng.random() < 0.05,
                orion_anomalies_ready=rng.randint(0, 4) if tier >= 1 else 0,
                in_active_war=(in_war := (rng.random() < 0.30)),
                alliance_class=rng.randint(1, 3),
                war_enemy_in_range=rng.uniform(0.0, 1.0) if in_war else 0.0,
                war_enemy_fleet_ratio=rng.uniform(0.0, 1.2) if in_war else 0.0,
                ally_under_attack=rng.random() < (0.25 if in_war else 0.05),
                open_acs_union_available=rng.random() < (0.30 if in_war else 0.06),
                war_damage_balance=rng.uniform(-1.0, 1.0) if in_war else 0.0,
                planet_slot=rng.randint(1, 15),
                empire_resource_surplus=rng.uniform(0.0, 1.1) if planet_cnt > 1 else 0.0,
                sector_threat_density=rng.uniform(0.25, 1.0) if in_war else rng.uniform(0.0, 0.35),
                event_research_speed=rng.uniform(0.0, 0.75) if rng.random() < 0.15 else 0.0,
                event_combat_debris_moon=rng.uniform(0.0, 1.2) if rng.random() < 0.15 else 0.0,
                event_expedition=rng.uniform(0.0, 1.0) if rng.random() < 0.15 else 0.0,
                has_custom_blueprint=(tier >= 2) and (rng.random() < 0.20),
                pvp_orion_active=(tier >= 1) and (rng.random() < 0.25),
            )

        action_idx, batch_scale, strategy = heuristic_teacher_v4(state)
        rows.append((state.to_features(), action_idx, batch_scale, strategy))

    return rows


def compute_strategy_rl_reward(
    state: SimPlanetState,
    strategy_act: list[float],
    prev_energy: float | None = None,
    prev_threat: bool | None = None,
    prev_metal: float | None = None,
    prev_crystal: float | None = None,
    prev_deut: float | None = None,
) -> float:
    """Contextual diagnostic helper for strategy[4] alignment (supervised in V11, no clamped Gaussian PPO)."""
    pe = state.energy_balance() if prev_energy is None else prev_energy
    pt = state.incoming_threat if prev_threat is None else prev_threat
    pm = state.metal if prev_metal is None else prev_metal
    pc = state.crystal if prev_crystal is None else prev_crystal
    pd = state.deut if prev_deut is None else prev_deut

    exp_app = clamp(float(strategy_act[0]), 0.0, 1.0)
    merc_urg = clamp(float(strategy_act[1]), 0.0, 1.0)
    col_pri = clamp(float(strategy_act[2]), 0.0, 1.0)
    flt_agg = clamp(float(strategy_act[3]), 0.0, 1.0)

    r_st = 0.0
    if state.tech("astrophysics") >= 1 and state.exp_slots_used < state.exp_slots_max() and state.cargos >= 4 and pe >= 0.0:
        r_st += 0.10 * exp_app
    elif state.tech("astrophysics") < 1 or state.cargos < 4:
        r_st -= 0.08 * exp_app

    tot_res = max(20000.0, pm + pc + pd)
    imb = abs(pm - 1.5 * pc) / tot_res
    d_short = 1.0 if (pd < 25000.0 and pm > 300000.0) else 0.0
    m_need = clamp(imb + 0.4 * d_short, 0.0, 1.0)
    r_st += 0.12 * (2.0 * m_need - 0.7) * merc_urg

    econ_lvl = (state.levels[0] + state.levels[1] + state.levels[2]) / 3.0
    if state.planet_count < state.max_planets() and econ_lvl >= 6.0:
        r_st += 0.14 * col_pri
    else:
        r_st -= 0.08 * col_pri

    if state.combat_ships >= 10 and state.cargos >= 5 and (not pt) and pe >= 0.0:
        r_st += 0.14 * flt_agg
    elif pt or state.combat_ships < 4 or pe < 0.0:
        r_st -= 0.18 * flt_agg
    return r_st


def _complete_pending_building(state: SimPlanetState, bld_act: int) -> None:
    if 0 <= bld_act <= 12:
        state.levels[bld_act] += 1
        if bld_act == 12:
            state.max_fields += 5
    elif bld_act == 52:
        state.lunar_base += 1
        state.max_fields += 3
    elif bld_act == 53:
        state.sensor_phalanx += 1
    elif bld_act == 54:
        state.jump_gate += 1


def step_planet(
    state: SimPlanetState,
    action_idx: int,
    rng: random.Random,
    strategy_act: list[float] | None = None,
    batch_scale: float = 0.5,
    speed: float = SIM_SPEED,
) -> float:
    """Physics v2 step: validate & debit action at t BEFORE simulating hour t -> t+1, pure outcome rewards."""
    del strategy_act
    pm0, pc0, pd0 = state.hourly_prod(speed)
    prev_prod = pm0 + 1.5 * pc0 + 2.5 * pd0
    prev_energy = state.energy_balance(speed)
    prev_threat = state.incoming_threat
    prev_deut = state.deut
    m_cap = max(10000.0, state.storage_cap(state.levels[5]))
    c_cap = max(10000.0, state.storage_cap(state.levels[6]))
    d_cap = max(10000.0, state.storage_cap(state.levels[7]))
    pre_ratios = (state.metal / m_cap, state.crystal / c_cap, state.deut / d_cap)
    free_before = max(0, state.max_fields - state.used_fields())

    # 1. Validate chosen action at observed state t BEFORE advancing the hour
    legal_f, readiness = compute_action_signals(state)
    was_valid = 0 <= action_idx < MACRO_ACTION_DIM and legal_f[action_idx] > 0.5
    high_roi_affordable = any(legal_f[i] > 0.5 for i in (0, 1, 2, 13, 15, 49, 50))
    moon_fac_affordable = state.is_moon and any(legal_f[i] > 0.5 for i in (8, 9, 52, 53, 54))
    save_worthwhile = readiness[47] >= 0.65

    spent_m = 0.0
    spent_c = 0.0
    spent_d = 0.0
    r_moon_milestone = 0.0
    r_lf_milestone = 0.0

    # 2. Execute & debit legal action at t
    if action_idx != 47 and was_valid:
        cm, cc, cd = action_cost(state, action_idx)
        spent_m, spent_c, spent_d = cm, cc, cd

        if action_idx <= 12 or 52 <= action_idx <= 54:
            state.metal -= cm
            state.crystal -= cc
            state.deut -= cd
            cur_lvl = (
                state.levels[action_idx]
                if action_idx <= 12
                else (state.lunar_base if action_idx == 52 else (state.sensor_phalanx if action_idx == 53 else state.jump_gate))
            )
            nxt_lvl = cur_lvl + 1
            early_div = max(1.0, 4.0 - nxt_lvl / 2.0) if action_idx <= 10 else 1.0
            build_h = (cm + cc) / (2500.0 * (1.0 + state.levels[8]) * (2.0 ** min(10, state.levels[11])) * speed * early_div)
            state.pending_bld_action = action_idx
            state.build_busy_h = min(12.0, build_h)
            if state.is_moon:
                if action_idx == 52:
                    r_moon_milestone = 0.85 if free_before <= 2 else 0.35
                elif action_idx == 54:
                    r_moon_milestone = 1.30
                elif action_idx == 53:
                    r_moon_milestone = 0.65
                elif action_idx == 8:
                    r_moon_milestone = 0.45
                else:
                    r_moon_milestone = 0.25
        elif 13 <= action_idx <= 27:
            state.metal -= cm
            state.crystal -= cc
            state.deut -= cd
            t_idx = action_idx - 13
            irn = state.tech("intergalactic_research_network")
            lab_eff = max(1.0, state.levels[10] * (1.0 + 0.7 * min(irn, max(0, state.planet_count - 1))))
            disc_mult = 0.75 if state.character_class == 3 else 1.0
            ev_res_div = 1.0 + clamp(state.event_research_speed, 0.0, 1.5)
            res_h = ((cm + cc) / (1000.0 * (1.0 + lab_eff) * speed)) * disc_mult / ev_res_div
            state.pending_res_action = t_idx
            state.research_busy_h = min(12.0, res_h)
            state.research_busy = True
        elif 48 <= action_idx <= 51:
            state.metal -= cm
            state.crystal -= cc
            state.deut -= cd
            if action_idx == 48:
                prev_slots = state.lf_unlocked_slots
                state.lf_pop_lvl += 1
                state.lf_unlocked_slots = min(18, state.lf_pop_lvl)
                if state.lf_unlocked_slots in (2, 4, 6, 12, 18) and state.lf_unlocked_slots > prev_slots:
                    r_lf_milestone = 0.35
                elif state.lf_unlocked_slots > prev_slots:
                    r_lf_milestone = 0.12
            elif action_idx == 49:
                state.lf_econ_lvl += 1
            elif action_idx == 50:
                state.lf_tech_econ_lvl += 1
            else:
                state.lf_tech_fleet_lvl += 1
                r_lf_milestone = 0.18 if state.profile in (1, 2) else 0.08
        elif action_idx == 55:  # orion:upgrade_ias
            state.metal -= cm
            state.crystal -= cc
            state.deut -= cd
            state.ias_lvl += 1
            state.orion_lithium += 100.0 * state.ias_lvl
            r_lf_milestone = 0.25 if state.ias_lvl == 1 else (0.14 if state.profile == 2 else 0.08)
        elif action_idx == 56:  # orion:upgrade_control_center
            state.metal -= cm
            state.crystal -= cc
            state.deut -= cd
            state.orion_cc_lvl += 1
            r_lf_milestone = 0.18 if state.profile in (0, 2) else 0.12
        elif action_idx == 57:  # acs:launch_or_join_attack
            acs_fuel = min(state.deut * 0.05, 15000.0)
            state.deut = max(0.0, state.deut - acs_fuel)
            spent_d = acs_fuel
            r_lf_milestone = 0.45 if (state.in_active_war or state.open_acs_union_available) else 0.08
        elif action_idx == 58:  # acs:defend_ally
            r_lf_milestone = 0.50 if state.ally_under_attack else 0.05
        elif action_idx == 59:  # ship_architect:build_custom_ship
            max_m = int(state.metal // cm) if cm > 0.0 else 9999
            max_c = int(state.crystal // cc) if cc > 0.0 else 9999
            max_d = int(state.deut // cd) if cd > 0.0 else 9999
            max_aff = max(1, min(max_m, max_c, max_d))
            bs = clamp(float(batch_scale), 0.0, 1.0)
            batch_n = min(max_aff, max(1, int(round(1.0 + bs * 8.0))))
            spent_m, spent_c, spent_d = cm * batch_n, cc * batch_n, cd * batch_n
            state.metal -= spent_m
            state.crystal -= spent_c
            state.deut -= spent_d
            unit_h = (spent_m + spent_c) / (2500.0 * (1.0 + state.levels[9]) * (2.0 ** min(10, state.levels[11])) * speed)
            state.unit_busy_h = min(6.0, state.unit_busy_h + unit_h)
            unit_val_k = (cm + cc + cd) / 1000.0
            state.combat_ships += batch_n
            state.fleet_power += batch_n * unit_val_k * 1.25
            if state.in_active_war:
                r_lf_milestone = 0.42 * (1.25 if state.alliance_class == 1 else 1.0) * (0.5 + 0.5 * clamp(state.war_enemy_in_range, 0.0, 1.0))
        else:
            uname = UNIT_NAMES[action_idx - 28]
            max_m = int(state.metal // cm) if cm > 0.0 else 9999
            max_c = int(state.crystal // cc) if cc > 0.0 else 9999
            max_d = int(state.deut // cd) if cd > 0.0 else 9999
            max_aff = max(1, min(max_m, max_c, max_d))
            bs = clamp(float(batch_scale), 0.0, 1.0)
            if uname == "colony_ship":
                batch_n = 1
            elif uname == "solar_satellite":
                need_sats = (
                    max(1, int(math.ceil(max(20.0, abs(prev_energy)) * 1.1 / state.sat_energy_each())))
                    if prev_energy < 0
                    else 2
                )
                batch_n = min(max_aff, min(50, need_sats))
            else:
                desired = max(1, int(round(1.0 + bs * 15.0)))
                batch_n = min(max_aff, desired)

            spent_m, spent_c, spent_d = cm * batch_n, cc * batch_n, cd * batch_n
            state.metal -= spent_m
            state.crystal -= spent_c
            state.deut -= spent_d
            unit_h = (spent_m + spent_c) / (2500.0 * (1.0 + state.levels[9]) * (2.0 ** min(10, state.levels[11])) * speed)
            state.unit_busy_h = min(6.0, state.unit_busy_h + unit_h)

            unit_val_k = (cm + cc + cd) / 1000.0
            if uname == "small_cargo":
                state.cargos += batch_n
                state.cargo_capacity += batch_n * 5.0
            elif uname == "large_cargo":
                state.cargos += batch_n
                state.cargo_capacity += batch_n * 25.0
            elif uname == "solar_satellite":
                state.solar_satellites += batch_n
            elif uname == "recycler":
                state.recyclers += batch_n
            elif uname == "espionage_probe":
                state.probes += batch_n
            elif uname == "colony_ship":
                if state.planet_count < state.max_planets():
                    state.planet_count += 1
                    state.colony_warmup = min(10.0, state.colony_warmup + 1.0)
            elif uname in ("rocket_launcher", "light_laser", "heavy_laser", "gauss_cannon", "plasma_turret"):
                state.defenses += batch_n
                state.defense_power += batch_n * unit_val_k
            else:
                state.combat_ships += batch_n
                state.fleet_power += batch_n * unit_val_k
                if state.is_moon:
                    r_moon_milestone = 0.20
                elif state.in_active_war and (30 <= action_idx <= 36):
                    r_lf_milestone += 0.38 * (1.25 if state.alliance_class == 1 else 1.0) * (0.5 + 0.5 * clamp(state.war_enemy_in_range, 0.0, 1.0))

    delta_points = (spent_m + spent_c + spent_d) / 1000.0
    state.account_points += delta_points

    # 3. Advance 1 virtual OGame hour (t -> t+1): production, raids, overflow, enemy attack, queue completions
    _, _, _, lf_ce = state.lifeform_bonuses()
    raid_power = min(state.fleet_power * 0.45, state.cargo_capacity * 0.30)
    combat_mult = 1.0 + 0.05 * (
        state.tech("weapon_technology") + state.tech("shielding_technology") + state.tech("armor_technology")
    )
    phalanx_mult = 1.0 + 0.08 * min(10, state.sensor_phalanx)
    war_mult = 1.25 if state.in_active_war else 1.0
    warrior_mult = 1.10 if (state.alliance_class == 1 and state.in_active_war) else 1.0
    war_cap_mult = (1.35 * (1.15 if state.alliance_class == 1 else 1.0)) if state.in_active_war else 1.0
    raid_rate = (2.8 if state.profile == 1 else (1.5 if state.sub_type == 2 else 0.55)) * combat_mult * (1.0 + lf_ce) * phalanx_mult * war_mult * warrior_mult
    raid_active = (not state.is_moon) and prev_energy >= 0.0 and raid_power > 0.0 and prev_deut >= 500.0
    max_raid_cap = max(50_000.0, prev_prod * 1.6 * war_cap_mult)
    ev_raid_mult = 1.0 + 0.15 * clamp(state.event_combat_debris_moon, 0.0, 1.5)
    raid_income = min(max_raid_cap, raid_power * raid_rate * ev_raid_mult * SIM_DT_H) if raid_active else 0.0
    raid_fuel = min(state.deut * 0.04, raid_income * 0.004) if raid_active else 0.0
    raid_income_eq = raid_income * 1.75
    state.raid_loot_eq += raid_income_eq

    raw_m = state.metal + pm0 * SIM_DT_H + raid_income
    raw_c = state.crystal + pc0 * SIM_DT_H + 0.5 * raid_income
    raw_d = max(0.0, state.deut - raid_fuel) + pd0 * SIM_DT_H

    if state.is_moon:
        overflow_eq = 0.0
        state.metal = raw_m
        state.crystal = raw_c
        state.deut = raw_d
    else:
        overflow_eq = (
            max(0.0, raw_m - m_cap)
            + 1.5 * max(0.0, raw_c - c_cap)
            + 2.5 * max(0.0, raw_d - d_cap)
        )
        state.overflow_waste_eq += overflow_eq
        state.metal = min(m_cap, raw_m)
        state.crystal = min(c_cap, raw_c)
        state.deut = min(d_cap, raw_d)

    # Enemy raid check using real defense_power (+ wartime fleet deterrence & war pressure!)
    raid_loss_eq = 0.0
    if prev_threat and (not state.is_moon):
        res_eq = state.metal + 1.5 * state.crystal + 2.5 * state.deut
        _, target_def = target_military_caps(state)
        war_threat_mult = 1.55 if state.in_active_war else 1.0
        need_def_pow = min(float(target_def) * 8.0, max(40.0, res_eq / 5000.0)) * war_threat_mult
        eff_protect = state.defense_power + (0.55 * state.fleet_power if state.in_active_war else 0.0)
        if eff_protect < need_def_pow:
            unprotected = clamp(1.0 - (eff_protect / max(1.0, need_def_pow)), 0.0, 1.0)
            jg_shield = 0.40 if state.jump_gate >= 1 else 1.0
            loss_frac = min(0.45, 0.12 * war_threat_mult * unprotected * jg_shield)
            loss_m = state.metal * loss_frac
            loss_c = state.crystal * loss_frac
            loss_d = state.deut * loss_frac
            state.metal -= loss_m
            state.crystal -= loss_c
            state.deut -= loss_d
            raid_loss_eq = loss_m + 1.5 * loss_c + 2.5 * loss_d
            state.raid_loss_eq += raid_loss_eq
            # Small realistic combat attrition on unprotected defenders
            attr = 0.015 * unprotected * jg_shield
            state.defense_power = max(0.0, state.defense_power * (1.0 - attr))
            state.fleet_power = max(0.0, state.fleet_power * (1.0 - attr))

    # Drain queues & complete constructions/researches that finished during this hour
    state.build_busy_h = max(0.0, state.build_busy_h - SIM_DT_H)
    if state.pending_bld_action >= 0 and state.build_busy_h <= 0.0:
        _complete_pending_building(state, state.pending_bld_action)
        state.pending_bld_action = -1
    state.building_queue_fill = (
        2 if state.pending_bld_action >= 0 else (min(2, int(math.ceil(state.build_busy_h / 2.0))) if state.build_busy_h > 0.0 else 0)
    )

    state.research_busy_h = max(0.0, state.research_busy_h - SIM_DT_H)
    if state.pending_res_action >= 0 and state.research_busy_h <= 0.0:
        tname = TECH_NAMES[state.pending_res_action]
        state.techs[tname] = state.tech(tname) + 1
        state.pending_res_action = -1
    state.research_busy = (state.pending_res_action >= 0) or (state.research_busy_h > 0.0)

    state.unit_busy_h = max(0.0, state.unit_busy_h - SIM_DT_H)
    state.unit_queue_fill = min(3, int(math.ceil(state.unit_busy_h))) if state.unit_busy_h > 0.0 else 0

    state.colony_warmup = max(0.0, state.colony_warmup - (1.0 / 24.0))
    state.incoming_threat = rng.random() < (0.16 if state.in_active_war else 0.08)

    # 4. Pure multi-horizon outcome reward (zero fake r_invest spending bribes)
    if state.is_moon:
        if action_idx == 47:
            if moon_fac_affordable:
                return -0.08
            return 0.08 * readiness[47] if readiness[47] >= 0.30 else 0.01
        if not was_valid:
            return -0.35
        return r_moon_milestone + 0.10 * math.log1p(delta_points / 10.0)

    r_overflow = -0.85 * clamp(overflow_eq / max(1000.0, prev_prod), 0.0, 1.5)
    r_raid_loss = -0.80 * clamp(raid_loss_eq / max(1000.0, prev_prod), 0.0, 1.5)
    r_raid_gain = 0.40 * clamp(raid_income_eq / max(1000.0, prev_prod), 0.0, 1.5)

    npm, npc, npd = state.hourly_prod(speed)
    new_prod = npm + 1.5 * npc + 2.5 * npd
    new_energy = state.energy_balance(speed)
    r_flow = 0.05 * math.log1p(max(0.0, new_prod) / 1000.0)
    r_blackout = -0.60 if new_energy < 0.0 else 0.0

    if action_idx == 47:
        # V13b: curb passive waiting bias (V12/V13 drifted Épargne 0.3% -> 6.9%, costing -4.5% prod/h vs V11).
        # Reward waiting only when genuinely close (>= 65%) to an unaffordable target and below 80% storage fill.
        r_idle_opp = (
            -0.25
            if (high_roi_affordable or max(pre_ratios) >= 0.80)
            else (0.015 * readiness[47] if save_worthwhile else -0.05)
        )
        return r_flow + r_overflow + r_raid_loss + r_raid_gain + r_blackout + r_idle_opp

    if not was_valid:
        return -0.35 + r_overflow + r_raid_loss

    prod_rel = (new_prod - prev_prod) / max(1500.0, prev_prod)
    r_prod_delta = clamp(8.0 * prod_rel, -1.0, 3.0)
    r_points = 0.14 * math.log1p(delta_points / max(1.0, prev_prod / 1000.0))

    return r_prod_delta + r_flow + r_points + r_lf_milestone + r_overflow + r_raid_loss + r_raid_gain + r_blackout


def generate_combat_rollouts(
    battle_ffi: BattleEngineFfi,
    n_samples: int = 3000,
    seed: int = 42,
) -> list[tuple[list[float], float]]:
    """Generate diverse 194-float combat target scores via libbattle_engine_ffi.so (exact ship-only debris)."""
    rng = random.Random(seed)
    samples: list[tuple[list[float], float]] = []

    for i in range(n_samples):
        scenario = i % 4
        scale_mult = 1 if rng.random() < 0.55 else rng.choice([5, 25, 120, 350])
        late_tier = rng.random() < 0.45
        if scenario == 0:
            pure_frigo = rng.random() < 0.65
            att_lf = 0 if rng.random() < 0.35 else rng.randint(5, 80) * scale_mult
            att_cr = 0 if rng.random() < 0.45 else rng.randint(0, 20) * scale_mult
            att_bs = 0 if rng.random() < 0.5 else rng.randint(0, 8) * scale_mult
            att_bc = 0 if rng.random() < 0.55 else rng.randint(0, 6) * scale_mult
            att_cargo = 0 if (att_lf + att_cr + att_bs > 0 and rng.random() < 0.15) else rng.randint(20, 220) * min(200, max(1, scale_mult))
            def_rl = 0 if pure_frigo else (0 if rng.random() < 0.7 else rng.randint(1, 15))
            def_ll = 0 if pure_frigo else (0 if rng.random() < 0.75 else rng.randint(1, 10))
            def_gauss = 0
            def_plasma = 0
            def_lf = 0 if pure_frigo else (0 if rng.random() < 0.8 else rng.randint(1, 8))
            def_cr, def_bs, def_bc = 0, 0, 0
            loot = rng.randint(120_000, 4_500_000) * min(6, max(1, scale_mult // 5))
            is_inactive = rng.random() < 0.75
            dist = rng.randint(500, 5000)
        elif scenario == 1:
            bunker_mult = 1 if rng.random() < 0.55 else rng.choice([4, 15, 40])
            att_lf = rng.randint(10, 140) * scale_mult
            att_cr = rng.randint(0, 28) * scale_mult
            att_bs = rng.randint(0, 14) * scale_mult
            att_bc = rng.randint(0, 6) * scale_mult
            att_cargo = 0 if rng.random() < 0.25 else rng.randint(5, 110) * min(200, max(1, scale_mult))
            def_rl = rng.randint(250, 1400) * bunker_mult
            def_ll = rng.randint(150, 800) * bunker_mult
            def_gauss = rng.randint(25, 140) * bunker_mult
            def_plasma = rng.randint(5, 35) * bunker_mult
            def_lf = rng.randint(30, 250) * bunker_mult
            def_cr = rng.randint(0, 40) * bunker_mult
            def_bs = rng.randint(0, 25) * bunker_mult
            def_bc = rng.randint(0, 15) * bunker_mult
            loot = rng.randint(3_000, 45_000)
            is_inactive = False
            dist = rng.randint(4000, 18000)
        elif scenario == 2:
            att_lf = rng.randint(20, 400) * scale_mult
            att_cr = rng.randint(5, 85) * scale_mult
            att_bs = rng.randint(0, 40) * scale_mult
            att_bc = rng.randint(0, 30) * scale_mult
            att_cargo = rng.randint(10, 140) * min(200, max(1, scale_mult))
            def_rl = rng.randint(10, 350) * min(25, scale_mult)
            def_ll = rng.randint(5, 180) * min(25, scale_mult)
            def_gauss = rng.randint(0, 30) * min(15, scale_mult)
            def_plasma = rng.randint(0, 10) * min(15, scale_mult)
            def_lf = rng.randint(0, 120) * min(25, scale_mult)
            def_cr = rng.randint(0, 30) * min(15, scale_mult)
            def_bs = rng.randint(0, 20) * min(10, scale_mult)
            def_bc = rng.randint(0, 12) * min(10, scale_mult)
            loot = rng.randint(20_000, 1_500_000) * min(5, max(1, scale_mult // 5))
            is_inactive = rng.random() < 0.35
            dist = rng.randint(1000, 12000)
        else:
            att_lf = 0
            att_cr = 0
            att_bs = 0
            att_bc = 0
            att_cargo = rng.randint(5, 150) * (1 if not late_tier else rng.choice([1, 20, 150]))
            def_rl = rng.randint(20, 450)
            def_ll = rng.randint(10, 200)
            def_gauss = 0 if rng.random() < 0.6 else rng.randint(1, 20)
            def_plasma = 0
            def_lf = rng.randint(0, 40)
            def_cr = 0 if rng.random() < 0.7 else rng.randint(1, 15)
            def_bs, def_bc = 0, 0
            loot = rng.randint(150_000, 2_500_000)
            is_inactive = rng.random() < 0.45
            dist = rng.randint(800, 10000)

        is_war = rng.random() < 0.15
        att_units = {202: att_cargo, 204: att_lf, 206: att_cr, 207: att_bs, 215: att_bc}
        def_units = {204: def_lf, 206: def_cr, 207: def_bs, 215: def_bc, 401: def_rl, 402: def_ll, 404: def_gauss, 406: def_plasma}

        if late_tier:
            att_tech = (rng.randint(16, 30), rng.randint(16, 30), rng.randint(16, 30))
            def_tech = (rng.randint(12, 24), rng.randint(12, 24), rng.randint(12, 24))
        else:
            att_tech = (rng.randint(4, 15), rng.randint(4, 15), rng.randint(4, 15))
            def_tech = (rng.randint(2, 13), rng.randint(2, 13), rng.randint(2, 13))

        res = battle_ffi.simulate(att_units, def_units, att_tech, def_tech)
        att_won = res["attacker_won"] > 0.5
        # Standard OGame debris: 30% of destroyed SHIP metal+crystal (defenses do not form debris unless DiDF)
        actual_debris = 0.3 * (res.get("def_ship_loss_mc", res["def_loss_value"]) + res.get("att_ship_loss_mc", 0.0))
        expected_ship_debris = 0.3 * (def_lf * 4000.0 + def_cr * 27000.0 + def_bs * 60000.0 + def_bc * 70000.0)
        est_fuel = (att_lf * 20.0 + att_cr * 300.0 + att_bs * 500.0 + att_bc * 250.0 + att_cargo * 20.0) * max(1.0, dist / 2500.0)
        total_gain = (loot if att_won else 0.0) + actual_debris
        net = total_gain - res["att_loss_value"] - est_fuel
        denom = max(50_000.0, total_gain + res["att_loss_value"] + est_fuel)
        profitable_win = att_won and net > 0.0
        wealth_bonus = (0.20 * min(1.0, total_gain / 300_000.0)) if profitable_win else 0.0
        base_bias = 0.30 if profitable_win else (-0.25 if att_won else -0.55)
        target = max(-1.0, min(1.0, base_bias + 0.50 * (net / denom) + wealth_bonus))

        total_att = att_lf + att_cr + att_bs + att_bc
        total_def = def_rl + def_ll + def_gauss + def_plasma
        total_def_ships = def_lf + def_cr + def_bs + def_bc
        heavy_def_ratio = (def_gauss + def_plasma) / max(1, total_def)
        target_cap_ratio = (def_bs + def_bc) / max(1, total_def_ships)
        comb_lv = rng.randint(12, 24) if late_tier else rng.randint(4, 14)
        imp_lv = rng.randint(10, 22) if late_tier else rng.randint(2, 12)
        hyp_lv = rng.randint(8, 22) if late_tier else rng.randint(0, 10)
        planet_cargos = att_cargo if rng.random() < 0.65 else max(att_cargo, rng.randint(500, 45000))
        planet_combat = total_att if rng.random() < 0.65 else max(total_att, rng.randint(200, 12000))
        state = SimPlanetState(
            profile=rng.randint(0, 2),
            sub_type=rng.randint(0, 2),
            metal=10 ** rng.uniform(3.0, 8.0),
            crystal=10 ** rng.uniform(3.0, 7.7),
            deut=10 ** rng.uniform(2.5, 7.3),
            levels=[rng.randint(1, 38), rng.randint(1, 34), rng.randint(0, 32), rng.randint(1, 30)] + [rng.randint(0, 14) for _ in range(9)],
            techs={
                "astrophysics": rng.randint(0, 18),
                "plasma_technology": rng.randint(0, 16),
                "weapon_technology": att_tech[0],
                "shielding_technology": att_tech[1],
                "armor_technology": att_tech[2],
                "combustion_drive": comb_lv,
                "impulse_drive": imp_lv,
                "hyperspace_drive": hyp_lv,
            },
            cargos=planet_cargos,
            combat_ships=planet_combat,
            defenses=rng.randint(0, 500),
            character_class=rng.choice([0, 1, 2, 3]),
            heavy_combat_ratio=(att_bs + att_bc) / max(1, total_att),
            in_active_war=is_war,
            alliance_class=rng.randint(1, 3),
            war_enemy_fleet_ratio=min(1.5, total_att / max(1.0, float(total_def_ships + total_def // 4))) if is_war else 0.0,
            ally_under_attack=(is_war and rng.random() < 0.20),
            war_damage_balance=rng.uniform(-1.0, 1.0) if is_war else 0.0,
            target_is_war_enemy=is_war,
        )
        raid_signal = max(
            0.0,
            min(1.0, (0.45 if is_inactive else 0.15) + (0.35 if is_war else 0.0) - min(0.35, dist / 20000.0)),
        )
        omit_optional = rng.random() < 0.12
        feats = state.to_features(
            (
                min(1.5, math.log1p(loot) / 20.0),
                min(1.5, math.log1p(expected_ship_debris) / 20.0),
                min(1.5, math.log1p(total_def + total_def_ships) / 15.0),
                raid_signal,
                0.0 if omit_optional else heavy_def_ratio,
                0.0 if omit_optional else target_cap_ratio,
                0.0 if omit_optional else min(1.5, math.log1p(est_fuel) / 14.0),
                min(1.5, dist / 20000.0),
            )
        )
        samples.append((feats, target))

    return samples
