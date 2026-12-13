"""ctypes wrapper around OGameX libbattle_engine_ffi.so for fast RL combat rollouts."""

from __future__ import annotations

import ctypes
import json
import os
from typing import Any

# Canonical Gameforge OGame unit stats: (attack, shield, hull, metal, crystal, deut, rapidfire)
UNIT_STATS: dict[int, tuple[float, float, float, int, int, int, dict[int, int]]] = {
    202: (5.0, 10.0, 4000.0, 2000, 2000, 0, {210: 5, 212: 5}),          # small_cargo
    203: (5.0, 25.0, 12000.0, 6000, 6000, 0, {210: 5, 212: 5}),         # large_cargo
    204: (50.0, 10.0, 4000.0, 3000, 1000, 0, {210: 5, 212: 5}),         # light_fighter
    205: (150.0, 25.0, 10000.0, 6000, 4000, 0, {202: 3, 210: 5, 212: 5}), # heavy_fighter
    206: (400.0, 50.0, 27000.0, 20000, 7000, 2000, {204: 6, 210: 5, 212: 5, 401: 10}), # cruiser
    207: (1000.0, 200.0, 60000.0, 45000, 15000, 0, {210: 5, 212: 5}),   # battle_ship
    208: (50.0, 100.0, 30000.0, 10000, 20000, 10000, {210: 5, 212: 5}), # colony_ship
    209: (1.0, 10.0, 16000.0, 10000, 6000, 2000, {210: 5, 212: 5}),     # recycler
    210: (0.01, 0.01, 1000.0, 0, 1000, 0, {}),                           # espionage_probe
    211: (1000.0, 500.0, 75000.0, 50000, 25000, 15000, {210: 5, 212: 5, 401: 20, 402: 20, 403: 10, 404: 5, 405: 10, 406: 5}), # bomber
    212: (1.0, 1.0, 2000.0, 0, 2000, 500, {}),                           # solar_satellite
    213: (2000.0, 500.0, 110000.0, 60000, 50000, 15000, {210: 5, 212: 5, 215: 2, 402: 10}), # destroyer
    214: (200000.0, 50000.0, 9000000.0, 5000000, 4000000, 1000000, {202: 250, 203: 250, 204: 200, 205: 100, 206: 33, 207: 30, 208: 250, 209: 250, 210: 1250, 211: 25, 212: 1250, 213: 5, 215: 15, 401: 200, 402: 200, 403: 100, 404: 50, 405: 100}), # deathstar
    215: (700.0, 400.0, 70000.0, 30000, 40000, 15000, {202: 3, 203: 3, 205: 4, 206: 4, 207: 7, 210: 5, 212: 5}), # battlecruiser
    217: (1.0, 1.0, 4000.0, 2000, 2000, 1000, {}),                       # crawler
    218: (2800.0, 700.0, 140000.0, 85000, 55000, 20000, {207: 7, 211: 4, 213: 3, 210: 5, 212: 5}), # reaper
    219: (200.0, 100.0, 23000.0, 8000, 15000, 8000, {204: 3, 205: 2, 206: 3, 210: 5, 212: 5}), # pathfinder
    401: (80.0, 20.0, 2000.0, 2000, 0, 0, {}),                           # rocket_launcher
    402: (100.0, 25.0, 2000.0, 1500, 500, 0, {}),                        # light_laser
    403: (250.0, 100.0, 8000.0, 6000, 2000, 0, {}),                      # heavy_laser
    404: (1100.0, 200.0, 35000.0, 20000, 15000, 2000, {}),               # gauss_cannon
    405: (150.0, 500.0, 8000.0, 2000, 6000, 0, {}),                      # ion_cannon (OGame exact: 2k M / 6k C)
    406: (3000.0, 300.0, 100000.0, 50000, 50000, 30000, {}),             # plasma_turret
    407: (1.0, 2000.0, 20000.0, 10000, 10000, 0, {}),                    # small_shield_dome
    408: (1.0, 10000.0, 100000.0, 50000, 50000, 0, {}),                  # large_shield_dome
}

DEFENSE_UNIT_IDS: frozenset[int] = frozenset({401, 402, 403, 404, 405, 406, 407, 408})


class BattleEngineFfi:
    """Calls libbattle_engine_ffi.so via ctypes with analytical fallback."""

    def __init__(self, lib_path: str | None = None) -> None:
        self._lib = None
        candidates = [
            lib_path,
            os.environ.get("OGAMEX_BATTLE_FFI_LIB"),
            os.path.join(os.getcwd(), "storage/rust-libs/libbattle_engine_ffi.so"),
            "/content/libbattle_engine_ffi.so",
        ]
        for path in candidates:
            if path and os.path.isfile(path):
                try:
                    lib = ctypes.CDLL(path)
                    lib.fight_battle_rounds.argtypes = [ctypes.c_char_p]
                    lib.fight_battle_rounds.restype = ctypes.c_void_p
                    lib.free_battle_result.argtypes = [ctypes.c_void_p]
                    lib.free_battle_result.restype = None
                    self._lib = lib
                    break
                except OSError:
                    self._lib = None

    @property
    def native_available(self) -> bool:
        return self._lib is not None

    @staticmethod
    def _build_fleet(
        fleet_id: int,
        owner_id: int,
        units: dict[int, int],
        weapon_tech: int,
        shield_tech: int,
        armor_tech: int,
    ) -> dict[str, Any]:
        w_mult = 1.0 + 0.1 * weapon_tech
        s_mult = 1.0 + 0.1 * shield_tech
        a_mult = 1.0 + 0.1 * armor_tech
        fleet_units: dict[str, Any] = {}
        for uid, amount in units.items():
            if amount <= 0 or uid not in UNIT_STATS:
                continue
            atk, shd, hull, _, _, _, rf = UNIT_STATS[uid]
            fleet_units[str(uid)] = {
                "unit_id": uid,
                "amount": int(amount),
                "attack_power": atk * w_mult,
                "shield_points": shd * s_mult,
                "hull_plating": (hull * 0.1) * a_mult,
                "rapidfire": {str(k): v for k, v in rf.items()},
            }
        return {
            "fleet_mission_id": fleet_id,
            "owner_id": owner_id,
            "units": fleet_units,
        }

    def simulate(
        self,
        attacker_units: dict[int, int],
        defender_units: dict[int, int],
        att_tech: tuple[int, int, int] = (8, 8, 8),
        def_tech: tuple[int, int, int] = (6, 6, 6),
    ) -> dict[str, float]:
        if self._lib is None:
            return self._analytical_fallback(attacker_units, defender_units, att_tech, def_tech)

        payload = json.dumps(
            {
                "attacker_fleets": [
                    self._build_fleet(1, 1, attacker_units, *att_tech)
                ],
                "defender_fleets": [
                    self._build_fleet(2, 2, defender_units, *def_tech)
                ],
            }
        ).encode("utf-8")

        ptr = self._lib.fight_battle_rounds(payload)
        if not ptr:
            return self._analytical_fallback(attacker_units, defender_units, att_tech, def_tech)

        try:
            raw_bytes = ctypes.cast(ptr, ctypes.c_char_p).value
            decoded = json.loads(raw_bytes.decode("utf-8")) if raw_bytes else {}
        finally:
            self._lib.free_battle_result(ptr)

        rounds = decoded.get("rounds", []) if isinstance(decoded, dict) else decoded

        att_loss_val = 0.0
        att_ship_loss_mc = 0.0
        def_loss_val = 0.0
        def_ship_loss_val = 0.0
        def_ship_loss_mc = 0.0
        def_defense_loss_val = 0.0
        att_alive = sum(attacker_units.values())
        def_alive = sum(defender_units.values())

        if rounds:
            last = rounds[-1]
            att_alive = sum(u["amount"] for u in last.get("attacker_ships", {}).values())
            def_alive = sum(u["amount"] for u in last.get("defender_ships", {}).values())
            for uid_str, uinfo in last.get("attacker_losses", {}).items():
                uid = int(uid_str)
                if uid in UNIT_STATS:
                    _, _, _, m, c, d, _ = UNIT_STATS[uid]
                    amt = float(uinfo["amount"])
                    att_loss_val += amt * (m + c + d)
                    if uid not in DEFENSE_UNIT_IDS:
                        att_ship_loss_mc += amt * (m + c)
            for uid_str, uinfo in last.get("defender_losses", {}).items():
                uid = int(uid_str)
                if uid in UNIT_STATS:
                    _, _, _, m, c, d, _ = UNIT_STATS[uid]
                    amt = float(uinfo["amount"])
                    val = amt * (m + c + d)
                    def_loss_val += val
                    if uid in DEFENSE_UNIT_IDS:
                        def_defense_loss_val += val
                    else:
                        def_ship_loss_val += val
                        def_ship_loss_mc += amt * (m + c)

        attacker_won = 1.0 if (att_alive > 0 and def_alive == 0) else 0.0
        return {
            "attacker_won": attacker_won,
            "att_loss_value": att_loss_val,
            "att_ship_loss_mc": att_ship_loss_mc,
            "def_loss_value": def_loss_val,
            "def_ship_loss_value": def_ship_loss_val,
            "def_ship_loss_mc": def_ship_loss_mc,
            "def_defense_loss_value": def_defense_loss_val,
        }

    @staticmethod
    def _analytical_fallback(
        attacker_units: dict[int, int],
        defender_units: dict[int, int],
        att_tech: tuple[int, int, int],
        def_tech: tuple[int, int, int],
    ) -> dict[str, float]:
        att_pow = sum(
            cnt * UNIT_STATS[uid][0] * (1.0 + 0.1 * att_tech[0])
            for uid, cnt in attacker_units.items()
            if uid in UNIT_STATS and cnt > 0
        )
        def_pow = sum(
            cnt * (UNIT_STATS[uid][0] * (1.0 + 0.1 * def_tech[0]) + UNIT_STATS[uid][2] * 0.02)
            for uid, cnt in defender_units.items()
            if uid in UNIT_STATS and cnt > 0
        )
        def_ship_val = sum(
            cnt * (UNIT_STATS[uid][3] + UNIT_STATS[uid][4] + UNIT_STATS[uid][5])
            for uid, cnt in defender_units.items()
            if uid in UNIT_STATS and uid not in DEFENSE_UNIT_IDS and cnt > 0
        )
        def_ship_mc = sum(
            cnt * (UNIT_STATS[uid][3] + UNIT_STATS[uid][4])
            for uid, cnt in defender_units.items()
            if uid in UNIT_STATS and uid not in DEFENSE_UNIT_IDS and cnt > 0
        )
        def_def_val = sum(
            cnt * (UNIT_STATS[uid][3] + UNIT_STATS[uid][4] + UNIT_STATS[uid][5])
            for uid, cnt in defender_units.items()
            if uid in UNIT_STATS and uid in DEFENSE_UNIT_IDS and cnt > 0
        )
        att_val = sum(
            cnt * (UNIT_STATS[uid][3] + UNIT_STATS[uid][4] + UNIT_STATS[uid][5])
            for uid, cnt in attacker_units.items()
            if uid in UNIT_STATS and cnt > 0
        )
        att_mc = sum(
            cnt * (UNIT_STATS[uid][3] + UNIT_STATS[uid][4])
            for uid, cnt in attacker_units.items()
            if uid in UNIT_STATS and cnt > 0
        )
        ratio = att_pow / max(1.0, att_pow + def_pow)
        won = 1.0 if ratio > 0.58 else 0.0
        return {
            "attacker_won": won,
            "att_loss_value": att_val * (1.0 - ratio) * 0.45,
            "att_ship_loss_mc": att_mc * (1.0 - ratio) * 0.45,
            "def_loss_value": (def_ship_val + def_def_val) * ratio,
            "def_ship_loss_value": def_ship_val * ratio,
            "def_ship_loss_mc": def_ship_mc * ratio,
            "def_defense_loss_value": def_def_val * ratio,
        }
