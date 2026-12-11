"""Full 168-feature / 48-action OGame v9 action-aware outcome-driven economy + empire + FFI combat simulator."""

from __future__ import annotations

import math
import random
from dataclasses import dataclass, field

from battle_ffi import BattleEngineFfi

BASE_FEATURE_DIM = 72
FEATURE_DIM = 168
MACRO_ACTION_DIM = 48
STRATEGY_DIM = 4
SIM_SPEED = 20.0
SIM_DT_H = 1.0

MACRO_ACTIONS: list[str] = [
    # 0..12: Buildings
    "build_building:metal_mine",
    "build_building:crystal_mine",
    "build_building:deuterium_synthesizer",
    "build_building:solar_plant",
    "build_building:fusion_plant",
    "build_building:metal_store",
    "build_building:crystal_store",
    "build_building:deuterium_store",
    "build_building:robot_factory",
    "build_building:shipyard",
    "build_building:research_lab",
    "build_building:nano_factory",
    "build_building:terraformer",
    # 13..27: Granular Researches
    "launch_research:astrophysics",
    "launch_research:energy_technology",
    "launch_research:plasma_technology",
    "launch_research:computer_technology",
    "launch_research:espionage_technology",
    "launch_research:weapon_technology",
    "launch_research:shielding_technology",
    "launch_research:armor_technology",
    "launch_research:combustion_drive",
    "launch_research:impulse_drive",
    "launch_research:hyperspace_drive",
    "launch_research:laser_technology",
    "launch_research:ion_technology",
    "launch_research:hyperspace_technology",
    "launch_research:intergalactic_research_network",
    # 28..46: Granular Ships & Defenses
    "build_unit:small_cargo",
    "build_unit:large_cargo",
    "build_unit:light_fighter",
    "build_unit:heavy_fighter",
    "build_unit:cruiser",
    "build_unit:battle_ship",
    "build_unit:battlecruiser",
    "build_unit:destroyer",
    "build_unit:bomber",
    "build_unit:recycler",
    "build_unit:espionage_probe",
    "build_unit:solar_satellite",
    "build_unit:pathfinder",
    "build_unit:rocket_launcher",
    "build_unit:light_laser",
    "build_unit:heavy_laser",
    "build_unit:gauss_cannon",
    "build_unit:plasma_turret",
    "build_unit:colony_ship",
    # 47: Explicit resource saving
    "strategic:save_resources",
]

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
    0: (60.0, 15.0, 0.0, 1.5),       # metal_mine
    1: (48.0, 24.0, 0.0, 1.6),       # crystal_mine
    2: (225.0, 75.0, 0.0, 1.5),      # deuterium_synthesizer
    3: (75.0, 30.0, 0.0, 1.5),       # solar_plant
    4: (900.0, 360.0, 180.0, 1.8),   # fusion_plant
    5: (1000.0, 0.0, 0.0, 2.0),      # metal_store
    6: (1000.0, 500.0, 0.0, 2.0),    # crystal_store
    7: (1000.0, 1000.0, 0.0, 2.0),   # deuterium_store
    8: (400.0, 120.0, 200.0, 2.0),   # robot_factory
    9: (400.0, 200.0, 100.0, 2.0),   # shipyard
    10: (200.0, 400.0, 200.0, 2.0),  # research_lab
    11: (1000000.0, 500000.0, 100000.0, 2.0),  # nano_factory
    12: (0.0, 50000.0, 100000.0, 2.0),         # terraformer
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
    account_points: float = 0.0
    overflow_waste_eq: float = 0.0
    raid_loot_eq: float = 0.0
    raid_loss_eq: float = 0.0

    def tech(self, name: str) -> int:
        return int(self.techs.get(name, 0))

    def storage_cap(self, lvl: int) -> float:
        return 5000.0 * math.floor(2.5 * math.exp((20.0 * lvl) / 33.0))

    def sat_energy_each(self) -> int:
        return max(1, int((self.max_temp + 140) // 6))

    def energy_max(self) -> float:
        s, f = self.levels[3], self.levels[4]
        e_tech = self.tech("energy_technology")
        solar = 20.0 * s * (1.1 ** s)
        fusion = 30.0 * f * ((1.05 + 0.01 * e_tech) ** f) if f > 0 else 0.0
        sats = float(self.solar_satellites * self.sat_energy_each())
        return solar + fusion + sats

    def energy_used(self) -> float:
        m, c, d = self.levels[0], self.levels[1], self.levels[2]
        return 10.0 * m * (1.1 ** m) + 10.0 * c * (1.1 ** c) + 20.0 * d * (1.1 ** d)

    def energy_balance(self) -> float:
        return self.energy_max() - self.energy_used()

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

    def hourly_prod(self, speed: float = SIM_SPEED) -> tuple[float, float, float]:
        if self.is_moon:
            return 0.0, 0.0, 0.0
        m, c, d, f = self.levels[0], self.levels[1], self.levels[2], self.levels[4]
        e_used = max(1.0, self.energy_used())
        factor = 1.0 if self.energy_balance() >= 0 else max(0.1, self.energy_max() / e_used)
        plasma = self.tech("plasma_technology")
        collector_mult = 1.25 if self.character_class == 1 else 1.0
        eff_colonies = max(0.0, float(max(0, self.planet_count - 1)) - max(0.0, self.colony_warmup))
        colony_mult = 1.0 + 0.55 * min(12.0, eff_colonies)
        deut_temp = clamp(1.36 - 0.004 * (self.max_temp - 20.0), 0.2, 1.5)
        pm = (30.0 * m * (1.1 ** m) * factor * (1.0 + 0.01 * plasma) * collector_mult + 30.0) * speed * colony_mult
        pc = (20.0 * c * (1.1 ** c) * factor * (1.0 + 0.0066 * plasma) * collector_mult + 15.0) * speed * colony_mult
        pd_gross = (10.0 * d * (1.1 ** d) * factor * (1.0 + 0.0033 * plasma) * collector_mult * deut_temp) * speed
        fusion_deut = (10.0 * f * (1.1 ** f) * speed) if f > 0 else 0.0
        pd = max(0.0, pd_gross - fusion_deut) * colony_mult
        return pm, pc, pd

    def weighted_prod_h(self, speed: float = SIM_SPEED) -> float:
        pm, pc, pd = self.hourly_prod(speed)
        return pm + 1.5 * pc + 2.5 * pd

    def used_fields(self) -> int:
        return sum(self.levels[:12])

    def to_base_features(self, raid_ctx: tuple[float, ...] = (0.0, 0.0, 0.0, 0.0)) -> list[float]:
        m_cap = max(10000.0, self.storage_cap(self.levels[5]))
        c_cap = max(10000.0, self.storage_cap(self.levels[6]))
        d_cap = max(10000.0, self.storage_cap(self.levels[7]))
        pm, pc, pd = self.hourly_prod(100.0)
        total_res = max(10000.0, self.metal + self.crystal + self.deut)
        drive_sum = self.tech("combustion_drive") + self.tech("impulse_drive") + self.tech("hyperspace_drive")
        combat_sum = self.tech("weapon_technology") + self.tech("shielding_technology") + self.tech("armor_technology")
        planet_econ = (self.levels[0] + self.levels[1] + self.levels[2]) / 3.0
        emp_econ = self.empire_avg_econ if self.empire_avg_econ > 0.0 else planet_econ
        r68 = raid_ctx[4] if len(raid_ctx) > 4 else 0.0
        r69 = raid_ctx[5] if len(raid_ctx) > 5 else 0.0
        r70 = raid_ctx[6] if len(raid_ctx) > 6 else 0.0
        r71 = raid_ctx[7] if len(raid_ctx) > 7 else 0.0

        return [
            # 0..31: Core v3 features (exact backward alignment)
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
    return 0.0, 0.0, 0.0


def _requirements_met(state: SimPlanetState, action_idx: int) -> bool:
    if action_idx <= 12:
        if state.is_moon and action_idx not in (8, 9):
            return False
        # Reserve 1 planet field on non-moons so terraformer stays reachable before full saturation
        effective_limit = state.max_fields if (state.is_moon or action_idx == 12) else max(0, state.max_fields - 1)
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

    # 47: save_resources (illegal during deficit or near storage saturation)
    m_cap = max(10000.0, state.storage_cap(state.levels[5]))
    c_cap = max(10000.0, state.storage_cap(state.levels[6]))
    d_cap = max(10000.0, state.storage_cap(state.levels[7]))
    if state.energy_balance() < 0:
        return False
    if max(state.metal / m_cap, state.crystal / c_cap, state.deut / d_cap) >= 0.88:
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
            delta_e = math.ceil(factor * nxt_lvl * (1.1 ** nxt_lvl)) - (math.ceil(factor * cur_lvl * (1.1 ** cur_lvl)) if cur_lvl > 0 else 0)
            if eb < max(1, delta_e):
                return False
        elif action_idx == 3:
            # Fusion transition guard (matches BotAiFfiService.php)
            if eb >= 0 and state.levels[4] >= 8 and (eb >= 100 or remaining_fields <= 5):
                return False
        elif action_idx in (5, 6, 7):
            cur_lvl = state.levels[action_idx]
            storage_cap = 15 if econ_lvl >= 26.0 else (13 if econ_lvl >= 18.0 else 11)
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
            # Terraformer only allowed when fields are genuinely running low (<= 10)
            if free_fields > 10:
                return False
        return True

    if 28 <= action_idx <= 46:
        if action_idx == 39:
            if eb >= 50:
                return False
            return True
        if eb < 0:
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
    """Check OGame legality + affordability + energy guards."""
    if not _is_action_prereq_ok(state, action_idx):
        return False
    cm, cc, cd = action_cost(state, action_idx)
    return state.metal >= cm and state.crystal >= cc and state.deut >= cd


def valid_action_mask(state: SimPlanetState) -> list[bool]:
    mask = [is_action_valid(state, i) for i in range(MACRO_ACTION_DIM)]
    if not any(mask):
        mask[47] = True  # strategic:save_resources fallback when nothing can be queued
    return mask


SAVE_TARGET_BUCKETS: tuple[int, ...] = (0, 1, 2, 4, 11, 13, 14, 15)


def compute_action_signals(state: SimPlanetState) -> tuple[list[float], list[float]]:
    """Compute exact 48D legal_mask and 48D action_readiness matching PHP BotAiFfiService 1:1."""
    m_cap = max(10000.0, state.storage_cap(state.levels[5]))
    c_cap = max(10000.0, state.storage_cap(state.levels[6]))
    d_cap = max(10000.0, state.storage_cap(state.levels[7]))

    legal = [0.0] * MACRO_ACTION_DIM
    readiness = [0.0] * MACRO_ACTION_DIM
    any_legal = False

    for a in range(47):
        if not _is_action_prereq_ok(state, a):
            continue
        cm, cc, cd = action_cost(state, a)
        if state.metal >= cm and state.crystal >= cc and state.deut >= cd:
            legal[a] = 1.0
            readiness[a] = 1.0
            any_legal = True
        elif cm > m_cap or cc > c_cap or cd > d_cap:
            # Prereqs met, but exceeds current storage capacity (signals storage upgrade needed)
            readiness[a] = 0.05
        else:
            rm = (state.metal / cm) if cm > 0.0 else 1.0
            rc = (state.crystal / cc) if cc > 0.0 else 1.0
            rd = (state.deut / cd) if cd > 0.0 else 1.0
            readiness[a] = clamp(min(rm, rc, rd), 0.0, 1.0)

    if _is_action_prereq_ok(state, 47):
        legal[47] = 1.0
        any_legal = True
    if not any_legal:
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
    if state.profile == 1:  # RAIDER
        base_scale = clamp(base_scale + 0.15, 0.15, 1.0)
    elif state.sub_type == 0:  # DEFENSIVE
        base_scale = clamp(base_scale * 0.85, 0.10, 0.90)

    astro = state.tech("astrophysics")
    exp_headroom = clamp((state.exp_slots_max() - state.exp_slots_used) / 3.0, 0.0, 1.0) if astro >= 1 else 0.0
    exp_appetite = clamp((0.55 if state.profile == 2 else 0.35) * exp_headroom + (0.20 if state.character_class == 3 else 0.0), 0.0, 1.0)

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

    return base_scale, [exp_appetite, merchant_urgency, colonize_priority, fleet_agg]


def target_military_caps(state: SimPlanetState) -> tuple[int, int]:
    """Compute economy-proportional (target_combat_ships, target_defenses) caps per archetype."""
    econ_lvl = (state.levels[0] + state.levels[1] + state.levels[2]) / 3.0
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
    """Compute exact payback time in hours (cost_eq / delta_empire_prod_h) for mines, plasma, astro."""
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
    if action_idx == 13:  # astrophysics (1 new colony per 2 levels -> +0.275x empire prod per level)
        delta_p = base_p * (0.275 / max(1.0, 1.0 + 0.55 * max(0, state.planet_count - 1)))
        return cost_eq / max(1.0, delta_p) if delta_p > 0.0 else 1e9
    return 1e9


def roi_reference_action(state: SimPlanetState) -> tuple[int, float, list[float]]:
    """Deterministic mathematical ROI reference player (benchmark opponent & clean BC warm-start)."""
    legal_f, readiness = compute_action_signals(state)
    mask = [v > 0.5 for v in legal_f]
    batch_scale, strategy = compute_strategy_targets(state)

    # 1. Energy recovery (prefer Fusion over Solar on high-solar / tight-field worlds)
    eb = state.energy_balance()
    free_fields = max(0, state.max_fields - state.used_fields())
    if not state.is_moon and (eb < 20 or (state.levels[3] == 0 and state.levels[4] == 0)):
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
    if not state.is_moon and free_fields <= 5 and mask[12]:
        return 12, batch_scale, strategy

    # 4. Immediate colony expansion
    if state.planet_count < state.max_planets() and mask[46]:
        return 46, 0.1, strategy

    # 5. Pre-mine power when mines are energy-blocked
    if not state.is_moon and eb >= 0 and not any(mask[i] for i in (0, 1, 2)):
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

    # 6. Check if build time for next mine is slow -> Robot / Nanite acceleration
    econ_lvl = (state.levels[0] + state.levels[1] + state.levels[2]) / 3.0
    m_cm, m_cc, _ = action_cost(state, 0)
    mine_build_h = (m_cm + m_cc) / (2500.0 * (1.0 + state.levels[8]) * (2.0 ** state.levels[11]) * SIM_SPEED)
    if mine_build_h > 1.5:
        if mask[11]:
            return 11, batch_scale, strategy
        if state.levels[8] < 10 and mask[8]:
            return 8, batch_scale, strategy

    # 7. Exact ROI ranking over mines + plasma + astrophysics
    roi_candidates: list[tuple[float, int]] = []
    for cand in (0, 1, 2, 13, 15):
        if mask[cand]:
            payback = _estimate_mine_roi_payback_h(state, cand)
            if state.profile == 2 and cand in (13, 15):
                payback *= 0.70
            elif state.profile == 0 and cand in (0, 1, 2, 15):
                payback *= 0.85
            roi_candidates.append((payback, cand))
    if roi_candidates:
        roi_candidates.sort(key=lambda pair: pair[0])
        # Raiders also invest in combat/drive techs & ships once economy is running
        if state.profile == 1 and econ_lvl >= 10.0:
            target_combat, _ = target_military_caps(state)
            if state.combat_ships < int(target_combat * 0.5):
                for raider_a in (18, 19, 20, 22, 23, 34, 32, 33, 30, 29):
                    if mask[raider_a]:
                        return raider_a, batch_scale, strategy
        return roi_candidates[0][1], batch_scale, strategy

    # 8. Smart saving: if a high-ROI mine/fusion/nanite/astro/plasma is >= 50% ready, WAIT instead of spamming turrets!
    if mask[47] and readiness[47] >= 0.45:
        return 47, batch_scale, strategy

    # 9. Essential tech & facility unlocks (Lab, Energy Tech, Computer Tech, Drives, Shipyard, Cargos)
    prereq_order = [10, 14, 16, 17, 21, 22, 24, 25, 26, 23, 27, 8, 9, 29, 28]
    if state.profile == 1 or state.sub_type == 2:
        prereq_order = [18, 19, 20, 22, 23, 34, 32, 33, 30, 29, 37, 38] + prereq_order
    elif state.sub_type == 0 or state.incoming_threat:
        # Proportional defense ONLY up to needed threat cover (never mindless turret spam)
        total_res_eq = state.metal + 1.5 * state.crystal + 2.5 * state.deut
        need_def = min(target_military_caps(state)[1], max(15, int(total_res_eq / 25000.0)))
        if state.defenses < need_def:
            prereq_order = [45, 44, 43, 42, 41] + prereq_order

    for idx in prereq_order:
        if mask[idx]:
            return idx, batch_scale, strategy

    # 10. Otherwise save resources rather than burning stockpile on useless filler
    if mask[47]:
        return 47, batch_scale, strategy

    for idx, ok in enumerate(mask):
        if ok:
            return idx, batch_scale, strategy
    return 47, batch_scale, strategy


# Backward-compatible alias
heuristic_teacher_v4 = roi_reference_action


def generate_synthetic_macro_dataset(
    n_samples: int = 30000,
    seed: int = 101,
) -> list[tuple[list[float], int, float, list[float]]]:
    """Generate diverse 64-float empire + planet states labeled by OGameX v4 teacher."""
    rng = random.Random(seed)
    rows: list[tuple[list[float], int, float, list[float]]] = []

    for i in range(n_samples):
        tier = i % 3
        if tier == 0:
            m_res, c_res, d_res = rng.uniform(300, 35000), rng.uniform(200, 20000), rng.uniform(0, 10000)
            max_lvl = 10
        elif tier == 1:
            m_res, c_res, d_res = rng.uniform(30000, 900000), rng.uniform(15000, 450000), rng.uniform(5000, 220000)
            max_lvl = 24
        else:
            m_res, c_res, d_res = rng.uniform(500000, 40_000_000), rng.uniform(250000, 18_000_000), rng.uniform(100000, 9_000_000)
            max_lvl = 40

        techs = {
            "astrophysics": rng.randint(0, min(19, max_lvl // 2 + 1)),
            "energy_technology": rng.randint(0, min(18, max_lvl // 2 + 2)),
            "plasma_technology": rng.randint(0, min(16, max_lvl // 2)),
            "computer_technology": rng.randint(1, min(18, max_lvl // 2 + 2)),
            "espionage_technology": rng.randint(0, min(16, max_lvl // 2 + 2)),
            "weapon_technology": rng.randint(0, min(18, max_lvl // 2 + 1)),
            "shielding_technology": rng.randint(0, min(18, max_lvl // 2 + 1)),
            "armor_technology": rng.randint(0, min(18, max_lvl // 2 + 1)),
            "combustion_drive": rng.randint(0, min(16, max_lvl // 2 + 2)),
            "impulse_drive": rng.randint(0, min(14, max_lvl // 2 + 1)),
            "hyperspace_drive": rng.randint(0, min(12, max_lvl // 2)),
            "laser_technology": rng.randint(0, min(16, max_lvl // 2 + 2)),
            "ion_technology": rng.randint(0, min(14, max_lvl // 2 + 1)),
            "hyperspace_technology": rng.randint(0, min(14, max_lvl // 2)),
            "intergalactic_research_network": rng.randint(0, 6 if tier == 2 else 2),
        }

        lv0 = rng.randint(0 if tier == 0 else 1, max_lvl)
        lv1 = rng.randint(0 if tier == 0 else 1, max_lvl)
        lv2 = rng.randint(0, max(1, max_lvl - 2))
        combat_cnt = rng.randint(0, 1500 if tier > 0 else 20)
        planet_cnt = rng.randint(1, max(1, 1 + (techs["astrophysics"] + 1) // 2))
        planet_econ_avg = (lv0 + lv1 + lv2) / 3.0

        state = SimPlanetState(
            profile=i % 3,
            sub_type=(i // 3) % 3,
            metal=m_res,
            crystal=c_res,
            deut=d_res,
            levels=[
                lv0,
                lv1,
                lv2,
                rng.randint(0 if (tier == 0 and rng.random() < 0.15) else 1, max(2, max_lvl - 2)),
                rng.randint(0, max_lvl // 2),
                rng.randint(0, max(2, max_lvl // 2 + 2)),
                rng.randint(0, max(2, max_lvl // 2 + 2)),
                rng.randint(0, max(2, max_lvl // 2 + 2)),
                rng.randint(0, min(14, max_lvl // 2 + 1)),
                rng.randint(0, min(14, max_lvl // 2 + 1)),
                rng.randint(0, min(14, max_lvl // 2 + 1)),
                rng.randint(0, 6 if tier == 2 else 2),
                0,
            ],
            techs=techs,
            solar_satellites=rng.randint(0, 400 if tier > 0 else 10),
            crawlers=rng.randint(0, 200 if tier > 0 else 0),
            cargos=0 if (tier == 0 and rng.random() < 0.5) else rng.randint(2, 600),
            combat_ships=combat_cnt,
            defenses=rng.randint(0, 3000 if tier > 0 else 30),
            recyclers=rng.randint(0, 120 if tier > 0 else 5),
            probes=rng.randint(0, 150),
            max_temp=rng.randint(-80, 120),
            planet_count=planet_cnt,
            fleet_slots_used=rng.randint(0, 6),
            exp_slots_used=rng.randint(0, 3),
            building_queue_fill=rng.randint(0, 3),
            unit_queue_fill=rng.randint(0, 2),
            is_moon=rng.random() < 0.05,
            character_class=rng.choice([0, 1, 2, 3]),
            research_busy=rng.random() < 0.25,
            incoming_threat=rng.random() < 0.08,
            empire_avg_econ=max(1.0, planet_econ_avg * rng.uniform(0.65, 1.50)) if planet_cnt > 1 else 0.0,
            heavy_combat_ratio=rng.uniform(0.0, 0.85) if (tier > 0 and combat_cnt > 0) else 0.0,
            colony_warmup=rng.uniform(0.0, 1.0) if (planet_cnt > 1 and rng.random() < 0.35) else 0.0,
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
    """Piste A: contextual RL reward for continuous strategic heads [exp, merchant, colonize, aggression]."""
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


def step_planet(
    state: SimPlanetState,
    action_idx: int,
    rng: random.Random,
    strategy_act: list[float] | None = None,
) -> float:
    """Advance one virtual OGame hour (dt=1h) with pure physics & outcome-driven rewards (zero fake bribes)."""
    del strategy_act
    pm0, pc0, pd0 = state.hourly_prod(SIM_SPEED)
    prev_prod = pm0 + 1.5 * pc0 + 2.5 * pd0
    prev_energy = state.energy_balance()
    prev_threat = state.incoming_threat
    prev_deut = state.deut

    # 1. Advance 1 virtual hour: drain queues, grow colonies, collect production & raid loot
    state.build_busy_h = max(0.0, state.build_busy_h - SIM_DT_H)
    state.building_queue_fill = min(2, int(math.ceil(state.build_busy_h / 2.0))) if state.build_busy_h > 0.0 else 0
    state.research_busy_h = max(0.0, state.research_busy_h - SIM_DT_H)
    state.research_busy = state.research_busy_h > 0.0
    state.colony_warmup = max(0.0, state.colony_warmup - 0.15)

    m_cap = max(10000.0, state.storage_cap(state.levels[5]))
    c_cap = max(10000.0, state.storage_cap(state.levels[6]))
    d_cap = max(10000.0, state.storage_cap(state.levels[7]))

    # Real raid loot scaled by combat fleet + cargos + combat/drive techs
    raid_cap = min(state.combat_ships, state.cargos)
    combat_mult = 1.0 + 0.05 * (state.tech("weapon_technology") + state.tech("shielding_technology") + state.tech("armor_technology"))
    raid_rate = (26.0 if state.profile == 1 else (14.0 if state.sub_type == 2 else 5.0)) * combat_mult
    raid_active = (not state.is_moon) and prev_energy >= 0.0 and raid_cap > 0 and prev_deut >= 500.0
    raid_income = (float(raid_cap) * raid_rate * SIM_DT_H) if raid_active else 0.0
    raid_fuel = min(prev_deut * 0.04, raid_income * 0.004) if raid_active else 0.0
    raid_income_eq = raid_income * 1.75  # 1.0 metal + 0.5*1.5 crystal
    state.raid_loot_eq += raid_income_eq

    raw_m = state.metal + pm0 * SIM_DT_H + raid_income
    raw_c = state.crystal + pc0 * SIM_DT_H + 0.5 * raid_income
    raw_d = max(0.0, state.deut - raid_fuel) + pd0 * SIM_DT_H

    overflow_eq = (
        max(0.0, raw_m - m_cap)
        + 1.5 * max(0.0, raw_c - c_cap)
        + 2.5 * max(0.0, raw_d - d_cap)
    )
    state.overflow_waste_eq += overflow_eq

    state.metal = min(m_cap, raw_m)
    state.crystal = min(c_cap, raw_c)
    state.deut = min(d_cap, raw_d)

    # Simulated enemy raid check on undefended stockpiles
    raid_loss_eq = 0.0
    if prev_threat and (not state.is_moon):
        res_eq = state.metal + 1.5 * state.crystal + 2.5 * state.deut
        target_combat, target_def = target_military_caps(state)
        need_def = min(target_def, max(10, int(res_eq / 25000.0)))
        if state.defenses < need_def:
            unprotected = 1.0 - (state.defenses / max(1.0, float(need_def)))
            loss_frac = 0.12 * unprotected
            loss_m = state.metal * loss_frac
            loss_c = state.crystal * loss_frac
            loss_d = state.deut * loss_frac
            state.metal -= loss_m
            state.crystal -= loss_c
            state.deut -= loss_d
            raid_loss_eq = loss_m + 1.5 * loss_c + 2.5 * loss_d
            state.raid_loss_eq += raid_loss_eq

    pre_ratios = (state.metal / m_cap, state.crystal / c_cap, state.deut / d_cap)
    legal_f, readiness = compute_action_signals(state)
    was_valid = legal_f[action_idx] > 0.5
    high_roi_affordable = any(legal_f[i] > 0.5 for i in (0, 1, 2, 13, 15))
    save_worthwhile = readiness[47] >= 0.45

    # Next hour threat draw
    state.incoming_threat = rng.random() < 0.08

    # Outcome penalties shared by ALL actions (real OGame physics)
    r_overflow = -0.80 * clamp(overflow_eq / max(1000.0, prev_prod), 0.0, 1.5)
    r_raid_loss = -0.75 * clamp(raid_loss_eq / max(1000.0, prev_prod), 0.0, 1.5)
    r_raid_gain = 0.35 * clamp(raid_income_eq / max(1000.0, prev_prod), 0.0, 1.5)

    if action_idx == 47:
        npm, npc, npd = state.hourly_prod(SIM_SPEED)
        new_prod = npm + 1.5 * npc + 2.5 * npd
        r_flow = 0.04 * math.log1p(max(0.0, new_prod) / 1000.0)
        r_blackout = -0.55 if state.energy_balance() < 0.0 else 0.0
        # Opportunity penalty if sitting idle while an immediate high-ROI mine/tech or overflow rescue is available
        r_idle_opp = -0.14 if (high_roi_affordable or max(pre_ratios) >= 0.86) else (0.06 * readiness[47] if save_worthwhile else -0.02)
        return r_flow + r_overflow + r_raid_loss + r_raid_gain + r_blackout + r_idle_opp

    if not was_valid:
        return -0.35 + r_overflow + r_raid_loss

    cm, cc, cd = action_cost(state, action_idx)
    spent_m, spent_c, spent_d = cm, cc, cd

    w_type = 0.80
    if action_idx <= 12:
        free_before = state.max_fields - state.used_fields()
        state.metal -= cm
        state.crystal -= cc
        state.deut -= cd
        state.levels[action_idx] += 1
        # Exact Gameforge OGame building time formula -> real Robot/Nanite payoff!
        build_h = (cm + cc) / (2500.0 * (1.0 + state.levels[8]) * (2.0 ** state.levels[11]) * SIM_SPEED)
        state.build_busy_h = min(12.0, state.build_busy_h + build_h)
        state.building_queue_fill = min(2, int(math.ceil(state.build_busy_h / 2.0))) if state.build_busy_h > 0.0 else 0
        if action_idx == 12:
            state.max_fields += 5
            w_type = 0.70 if free_before <= 5 else 0.15
        elif action_idx in (0, 1, 2):
            w_type = 1.15 if state.profile == 0 else 1.00
        elif action_idx in (3, 4):
            w_type = 0.90 if prev_energy < 150.0 else 0.10
        elif action_idx in (5, 6, 7):
            sr = pre_ratios[action_idx - 5]
            w_type = 0.75 if sr >= 0.78 else 0.05
        elif action_idx in (8, 11):
            w_type = 0.95
        elif action_idx == 10:
            w_type = 1.10 if state.profile == 2 else 0.75
        else:
            w_type = 0.65
    elif 13 <= action_idx <= 27:
        state.metal -= cm
        state.crystal -= cc
        state.deut -= cd
        tname = TECH_NAMES[action_idx - 13]
        prev_t = state.tech(tname)
        state.techs[tname] = prev_t + 1
        irn = state.tech("intergalactic_research_network")
        lab_eff = max(1.0, state.levels[10] * (1.0 + 0.6 * min(irn, max(0, state.planet_count - 1))))
        res_h = (cm + cc) / (1000.0 * (1.0 + lab_eff) * SIM_SPEED)
        state.research_busy_h = min(12.0, state.research_busy_h + res_h)
        state.research_busy = state.research_busy_h > 0.0
        soft_cap = TECH_SOFT_CAPS.get(tname, 16)
        if prev_t >= soft_cap:
            w_type = 0.15
        elif tname in ("astrophysics", "plasma_technology"):
            w_type = 1.25 if state.profile == 2 else 1.05
        elif tname in ("weapon_technology", "shielding_technology", "armor_technology", "combustion_drive", "impulse_drive", "hyperspace_drive"):
            w_type = 1.10 if state.profile == 1 else (0.95 if state.profile == 2 else 0.60)
        else:
            w_type = 1.00 if state.profile == 2 else 0.75
    else:
        uname = UNIT_NAMES[action_idx - 28]
        max_m = int(state.metal // cm) if cm > 0.0 else 9999
        max_c = int(state.crystal // cc) if cc > 0.0 else 9999
        max_d = int(state.deut // cd) if cd > 0.0 else 9999
        max_aff = max(1, min(max_m, max_c, max_d))
        if uname == "colony_ship":
            batch_n = 1
        elif uname == "solar_satellite":
            need_sats = max(1, int(math.ceil(max(20.0, abs(prev_energy)) * 1.1 / state.sat_energy_each()))) if prev_energy < 0 else 2
            batch_n = min(max_aff, min(50, need_sats))
        else:
            batch_n = min(max_aff, 4)

        spent_m, spent_c, spent_d = cm * batch_n, cc * batch_n, cd * batch_n
        state.metal -= spent_m
        state.crystal -= spent_c
        state.deut -= spent_d

        if uname in ("small_cargo", "large_cargo"):
            state.cargos += batch_n
            cargo_need = 120 if state.profile == 1 else 40
            w_type = 0.70 if state.cargos <= cargo_need else 0.08
        elif uname == "solar_satellite":
            state.solar_satellites += batch_n
            w_type = 0.85 if prev_energy < 0.0 else 0.05
        elif uname == "recycler":
            state.recyclers += batch_n
            w_type = 0.65 if (state.profile == 1 and state.recyclers <= 60) else 0.12
        elif uname == "espionage_probe":
            state.probes += batch_n
            w_type = 0.55 if state.probes <= 25 else 0.08
        elif uname == "colony_ship":
            if state.planet_count < state.max_planets():
                state.planet_count += 1
                state.colony_warmup = min(10.0, state.colony_warmup + 1.0)
                w_type = 1.25
        elif uname in ("rocket_launcher", "light_laser", "heavy_laser", "gauss_cannon", "plasma_turret"):
            state.defenses += batch_n
            res_eq = state.metal + 1.5 * state.crystal + 2.5 * state.deut
            need_def = max(15, int(res_eq / 25000.0))
            if (state.sub_type == 0 or prev_threat) and state.defenses <= need_def:
                w_type = 0.55
            else:
                w_type = 0.05
        else:
            state.combat_ships += batch_n
            w_type = 1.10 if state.profile == 1 else (0.90 if state.sub_type == 2 else 0.20)

    # Real OGame account points: exact 1 point = 1,000 resources invested
    state.account_points += (spent_m + spent_c + spent_d) / 1000.0
    spent_eq = spent_m + 1.5 * spent_c + 2.5 * spent_d

    npm, npc, npd = state.hourly_prod(SIM_SPEED)
    new_prod = npm + 1.5 * npc + 2.5 * npd
    prod_rel = (new_prod - prev_prod) / max(1500.0, prev_prod)

    r_prod_delta = clamp(8.0 * prod_rel, -1.0, 3.0)
    r_prod_flow = 0.04 * math.log1p(max(0.0, new_prod) / 1000.0)
    r_invest = 0.28 * w_type * math.log1p(spent_eq / max(2000.0, prev_prod))
    r_blackout = -0.55 if state.energy_balance() < 0.0 else 0.0

    # Real opportunity cost when blowing resources on low-value defense/cargo/filler while saving for a mine/tech or mine available
    r_waste = 0.0
    if 28 <= action_idx <= 45 and action_idx != 39 and w_type <= 0.25 and (high_roi_affordable or save_worthwhile):
        r_waste = -0.22

    return r_prod_delta + r_prod_flow + r_invest + r_overflow + r_raid_loss + r_raid_gain + r_blackout + r_waste


def generate_combat_rollouts(
    battle_ffi: BattleEngineFfi,
    n_samples: int = 3000,
    seed: int = 42,
) -> list[tuple[list[float], float]]:
    """Generate diverse 64-float combat target scores via libbattle_engine_ffi.so."""
    rng = random.Random(seed)
    samples: list[tuple[list[float], float]] = []

    for i in range(n_samples):
        scenario = i % 4
        scale_mult = 1 if rng.random() < 0.55 else rng.choice([5, 25, 120, 350])
        late_tier = rng.random() < 0.45
        if scenario == 0:
            # Pure-frigo & lightly escorted frigo raids across early to late-game fleet scales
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
            # Defended bunkers with low-to-modest loot across scales (discriminates hard vs frigos)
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
            # Teach tactical head to strongly distinguish unescorted cargos vs defended targets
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
        actual_debris = 0.3 * res["def_loss_value"]
        # Pre-battle feature[29] matches BotCombatService::expectedDebris (enemy fleet debris potential, not post-battle damage)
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
        # Home planet parked fleet (f45/f47) can be larger than the dispatched raid wave (matches BotAiFfiService)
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
        )
        raid_signal = max(
            0.0,
            min(1.0, (0.45 if is_inactive else 0.15) + (0.35 if is_war else 0.0) - min(0.35, dist / 20000.0)),
        )
        # Keep tactical head resilient when optional metadata (heavy_def, cap, fuel) is omitted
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
