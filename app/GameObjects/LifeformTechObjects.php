<?php

namespace OGame\GameObjects;

use Illuminate\Support\Facades\Lang;
use OGame\Enums\LifeformType;
use OGame\GameObjects\Models\Fields\GameObjectAssets;
use OGame\GameObjects\Models\Fields\GameObjectPrice;
use OGame\GameObjects\Models\Fields\GameObjectRequirement;
use OGame\GameObjects\Models\LifeformTechObject;

class LifeformTechObjects
{
    /**
     * Returns all lifeform tech objects.
     *
     * Source: lifeform/ogame_v13_definitive_100pct_master.json → lifeformsData.research
     * Cost formula:  floor(BaseCost * CostFactor^(TargetLevel-1) * TargetLevel)
     * Duration formula: floor(TargetLevel * DurationBase * DurationFactor^TargetLevel / UniverseSpeed)
     *
     * Special bonus types:
     *   - 'expedition_slots': bonusBase = integer number of extra slots per level
     *   - 'planet_fields':    bonusBase = integer number of extra fields per level
     *   - 'class_bonus':      bonusBase = 1 means "amplifies all class bonuses" (Collector/General/Explorer)
     *   - All others:         bonusBase = decimal percentage added per level
     *
     * @return array<LifeformTechObject>
     */
    public static function get(): array
    {
        $techs = [];

        // ==========================================
        // 1. HUMANS TECHNOLOGIES (11201 - 11218)
        // ==========================================
        // [id => [machineName, title, tier, slot, metal, crystal, deuterium, costFactor,
        //         bonusType, bonusBase, bonusScope, durationBase, durationFactor]]
        $humanTechs = [
            // Tier 1 (slots 1-6)
            11201 => ['intergalactic_envoys', 'Ambassadeurs intergalactiques', 1, 1, 5000, 2500, 500, 1.30, 'expedition_slots', 1.0, 'empire', 1000, 1.20],
            11202 => ['high_performance_extractors', 'Extracteurs à haute performance', 1, 2, 7000, 10000, 5000, 1.50, 'metal_production', 0.06, 'planet', 2000, 1.30],
            11203 => ['fusion_drives', 'Moteurs à fusion', 1, 3, 15000, 10000, 5000, 1.30, 'cargo_capacity', 0.50, 'planet', 4000, 1.30],
            11204 => ['stealth_field_generator', 'Générateur de champ de camouflage', 1, 4, 20000, 15000, 7500, 1.30, 'fuel_consumption', 0.10, 'empire', 6000, 1.30],
            11205 => ['orbital_densification', 'Planque orbitale', 1, 5, 25000, 20000, 10000, 1.30, 'planet_fields', 4.0, 'planet', 8000, 1.30],
            11206 => ['automated_recycling', 'IA de recherche', 1, 6, 35000, 25000, 15000, 1.50, 'research_speed', 0.10, 'empire', 10000, 1.35],

            // Tier 2 (slots 7-12)
            11207 => ['improved_lab_equipment', 'Terraformeur à haute performance', 2, 7, 70000, 40000, 20000, 1.30, 'planet_fields', 0.10, 'planet', 16000, 1.30],
            11208 => ['plasma_igniters', 'Technologies d\'extraction améliorées', 2, 8, 80000, 50000, 20000, 1.50, 'all_production', 0.06, 'planet', 18000, 1.35],
            11209 => ['reinforced_cargo_bays', 'Chasseur léger Mk II', 2, 9, 32000, 24000, 10000, 1.50, 'light_fighter_boost', 0.30, 'empire', 12000, 1.25],
            11210 => ['efficient_burn_injectors', 'Croiseur Mk II', 2, 10, 64000, 48000, 20000, 1.50, 'cruiser_boost', 0.30, 'empire', 14000, 1.25],
            11211 => ['energy_grid_matrix', 'Technologie de laboratoire améliorée', 2, 11, 120000, 80000, 40000, 1.50, 'research_speed', 0.10, 'empire', 24000, 1.35],
            11212 => ['deuterium_synthesizer_optimization', 'Terraformeur à plasma', 2, 12, 100000, 40000, 30000, 1.30, 'planet_fields', 0.10, 'planet', 20000, 1.30],

            // Tier 3 (slots 13-18)
            11213 => ['subspace_sensors', 'Propulseurs à faible température', 3, 13, 200000, 100000, 100000, 1.40, 'fuel_consumption', 0.10, 'empire', 32000, 1.40],
            11214 => ['shield_matrix_overhaul', 'Bombardier Mk II', 3, 14, 120000, 50000, 20000, 1.20, 'bomber_boost', 0.30, 'empire', 28000, 1.30],
            11215 => ['synthetic_hull_plating', 'Destructeur Mk II', 3, 15, 160000, 120000, 50000, 1.50, 'destroyer_boost', 0.30, 'empire', 36000, 1.35],
            11216 => ['deep_core_mining', 'Traqueur Mk II', 3, 16, 250000, 150000, 100000, 1.30, 'pathfinder_boost', 0.30, 'empire', 40000, 1.35],
            11217 => ['telepathic_network', 'Assistants robotiques', 3, 17, 300000, 200000, 150000, 1.40, 'research_speed', 0.20, 'empire', 48000, 1.40],
            11218 => ['supercomputer', 'Superordinateur', 3, 18, 500000, 300000, 200000, 1.20, 'research_speed', 0.30, 'empire', 60000, 1.40],
        ];

        foreach ($humanTechs as $id => $def) {
            $techs[] = self::createTech(
                id: $id,
                machineName: $def[0],
                title: $def[1],
                tier: $def[2],
                slotIndex: $def[3],
                metal: $def[4],
                crystal: $def[5],
                deuterium: $def[6],
                factor: $def[7],
                bonusType: $def[8],
                bonusPerLevel: $def[9],
                bonusScope: $def[10],
                durationBase: $def[11],
                durationFactor: $def[12],
                lifeformType: LifeformType::HUMANS
            );
        }

        // ==========================================
        // 2. ROCK'TAL TECHNOLOGIES (12201 - 12218)
        // ==========================================
        $rocktalTechs = [
            // Tier 1 (slots 1-6)
            12201 => ['volcanic_batteries', 'Batteries volcaniques', 1, 1, 10000, 6000, 1000, 1.50, 'energy_production', 0.25, 'planet', 1000, 1.20],
            12202 => ['acoustic_scanning', 'Sondage acoustique', 1, 2, 7500, 12500, 5000, 1.50, 'metal_production', 0.08, 'planet', 2000, 1.30],
            12203 => ['high_energy_pump_systems', 'Système de pompage à haute énergie', 1, 3, 15000, 10000, 5000, 1.50, 'deuterium_production', 0.08, 'planet', 4000, 1.30],
            12204 => ['cargo_hold_expansion', 'Extension d\'espace fret (vaisseaux civils)', 1, 4, 20000, 15000, 7500, 1.30, 'cargo_capacity', 0.30, 'planet', 6000, 1.30],
            12205 => ['magma_powered_production', 'Extraction magmatique', 1, 5, 25000, 20000, 10000, 1.40, 'crystal_production', 0.08, 'planet', 8000, 1.30],
            12206 => ['geothermal_power_plants', 'Centrales géothermiques', 1, 6, 50000, 30000, 10000, 1.50, 'energy_production', 0.25, 'planet', 10000, 1.35],

            // Tier 2 (slots 7-12)
            12207 => ['depth_sounders', 'Sondage en profondeur', 2, 7, 70000, 40000, 20000, 1.50, 'metal_production', 0.08, 'planet', 16000, 1.30],
            12208 => ['ion_crystal_enhancement', 'Renforcement à cristaux ioniques (chasseurs lourds)', 2, 8, 80000, 50000, 20000, 1.50, 'heavy_fighter_boost', 0.30, 'empire', 18000, 1.35],
            12209 => ['improved_stellarator', 'Stellarator amélioré', 2, 9, 100000, 60000, 20000, 1.50, 'deuterium_production', 0.10, 'planet', 20000, 1.30],
            12210 => ['hardened_diamond_drill', 'Têtes de forage en diamant renforcées', 2, 10, 120000, 70000, 30000, 1.50, 'metal_production', 0.08, 'planet', 22000, 1.30],
            12211 => ['seismic_mining_technology', 'Technologies d\'extraction sismique', 2, 11, 140000, 80000, 40000, 1.50, 'all_mine_production', 0.08, 'planet', 24000, 1.35],
            12212 => ['magma_refinery_overhaul', 'Pompes au magma', 2, 12, 150000, 90000, 50000, 1.50, 'energy_production', 0.08, 'planet', 26000, 1.35],

            // Tier 3 (slots 13-18)
            12213 => ['rocktal_armor_alloys', 'Module à cristaux ioniques', 3, 13, 200000, 120000, 60000, 1.40, 'crystal_production', 0.10, 'planet', 32000, 1.40],
            12214 => ['crystalline_hull_reinforcement', 'Construction optimisée de silos', 3, 14, 220000, 130000, 70000, 1.30, 'storage_capacity', 0.10, 'planet', 34000, 1.30],
            12215 => ['subterranean_bunkers', 'Émetteur d\'énergie à diamants', 3, 15, 240000, 140000, 80000, 1.40, 'energy_production', 0.10, 'planet', 36000, 1.35],
            12216 => ['superheated_plasma_drill', 'Intensification du bouclier à l\'obsidienne', 3, 16, 300000, 180000, 100000, 1.40, 'shield_power', 0.30, 'empire', 42000, 1.40],
            12217 => ['obsidian_shield_generators', 'Boucliers runiques', 3, 17, 400000, 250000, 150000, 1.50, 'shield_power', 0.10, 'empire', 50000, 1.40],
            12218 => ['rune_mastery', 'Renfort du collecteur rocta', 3, 18, 600000, 360000, 240000, 1.70, 'class_bonus', 1.0, 'empire', 70000, 1.50],
        ];

        foreach ($rocktalTechs as $id => $def) {
            $techs[] = self::createTech(
                id: $id,
                machineName: $def[0],
                title: $def[1],
                tier: $def[2],
                slotIndex: $def[3],
                metal: $def[4],
                crystal: $def[5],
                deuterium: $def[6],
                factor: $def[7],
                bonusType: $def[8],
                bonusPerLevel: $def[9],
                bonusScope: $def[10],
                durationBase: $def[11],
                durationFactor: $def[12],
                lifeformType: LifeformType::ROCKTAL
            );
        }

        // ==========================================
        // 3. MECHAS TECHNOLOGIES (13201 - 13218)
        // ==========================================
        $mechasTechs = [
            // Tier 1 (slots 1-6)
            13201 => ['catalytic_capacitors', 'Technique de catalyse', 1, 1, 10000, 6000, 1000, 1.50, 'deuterium_production', 0.08, 'planet', 1000, 1.20],
            13202 => ['energy_efficient_network', 'Moteur à plasma', 1, 2, 7500, 12500, 5000, 1.30, 'fleet_speed', 0.50, 'empire', 2000, 1.30],
            13203 => ['nanite_hull_repairers', 'Module d\'optimisation', 1, 3, 15000, 10000, 5000, 1.50, 'fuel_consumption', 0.05, 'empire', 4000, 1.30],
            13204 => ['automated_conveyor_belts', 'IA du dépôt', 1, 4, 20000, 15000, 7500, 1.30, 'storage_capacity', 0.10, 'planet', 6000, 1.30],
            13205 => ['overclocked_targeting', 'Révision complète (chasseur léger)', 1, 5, 32000, 24000, 10000, 1.50, 'light_fighter_boost', 0.30, 'empire', 8000, 1.25],
            13206 => ['robotic_salvage_crews', 'Chaîne de production automatisée', 1, 6, 35000, 25000, 15000, 1.30, 'shipyard_speed', 0.30, 'planet', 10000, 1.30],

            // Tier 2 (slots 7-12)
            13207 => ['quantum_processor_cores', 'IA de drone améliorée', 2, 7, 70000, 40000, 20000, 1.30, 'research_speed', 0.10, 'empire', 16000, 1.30],
            13208 => ['heavy_plasma_batteries', 'Technique de recyclage expérimental', 2, 8, 80000, 50000, 20000, 1.40, 'debris_recovery', 0.30, 'empire', 18000, 1.35],
            13209 => ['automated_fleet_drydocks', 'Révision complète (croiseur)', 2, 9, 64000, 48000, 20000, 1.50, 'cruiser_boost', 0.30, 'empire', 14000, 1.25],
            13210 => ['hyperdrive_booster', 'Pilote automatique Slingshot', 2, 10, 100000, 60000, 30000, 1.20, 'pathfinder_boost', 0.10, 'empire', 20000, 1.30],
            13211 => ['neural_network_computing', 'Supraconducteurs à haute température', 2, 11, 120000, 70000, 35000, 1.30, 'energy_production', 0.10, 'planet', 22000, 1.30],
            13212 => ['ion_shield_diffusers', 'Révision complète (vaisseau de bataille)', 2, 12, 160000, 120000, 50000, 1.50, 'battleship_boost', 0.30, 'empire', 26000, 1.35],

            // Tier 3 (slots 13-18)
            13213 => ['antimatter_weapons', 'Intelligence artificielle collective', 3, 13, 200000, 120000, 60000, 1.50, 'research_speed', 0.10, 'empire', 32000, 1.40],
            13214 => ['adaptive_forcefields', 'Révision complète (traqueur)', 3, 14, 250000, 150000, 80000, 1.40, 'pathfinder_boost', 0.30, 'empire', 36000, 1.40],
            13215 => ['modular_ship_chassis', 'Révision complète (bombardier)', 3, 15, 300000, 200000, 100000, 1.50, 'bomber_boost', 0.30, 'empire', 42000, 1.40],
            13216 => ['nanorobotic_assemblers', 'Révision complète (destructeur)', 3, 16, 400000, 250000, 150000, 1.50, 'destroyer_boost', 0.30, 'empire', 48000, 1.40],
            13217 => ['singularity_core_engines', 'Technique d\'armement expérimentale', 3, 17, 350000, 220000, 120000, 1.50, 'weapon_power', 0.30, 'empire', 44000, 1.40],
            13218 => ['autonomous_mothership_ai', 'Renforcement du général des Mécas', 3, 18, 500000, 300000, 200000, 1.50, 'class_bonus', 1.0, 'empire', 60000, 1.40],
        ];

        foreach ($mechasTechs as $id => $def) {
            $techs[] = self::createTech(
                id: $id,
                machineName: $def[0],
                title: $def[1],
                tier: $def[2],
                slotIndex: $def[3],
                metal: $def[4],
                crystal: $def[5],
                deuterium: $def[6],
                factor: $def[7],
                bonusType: $def[8],
                bonusPerLevel: $def[9],
                bonusScope: $def[10],
                durationBase: $def[11],
                durationFactor: $def[12],
                lifeformType: LifeformType::MECHAS
            );
        }

        // ==========================================
        // 4. KAELESH TECHNOLOGIES (14201 - 14218)
        // ==========================================
        $kaeleshTechs = [
            // Tier 1 (slots 1-6)
            14201 => ['psionic_astral_maps', 'Récupération de chaleur', 1, 1, 10000, 6000, 1000, 1.50, 'deuterium_production', 0.03, 'planet', 1000, 1.20],
            14202 => ['void_deuterium_filtering', 'Traitement au sulfure', 1, 2, 7000, 10000, 5000, 1.50, 'deuterium_production', 0.06, 'planet', 2000, 1.30],
            14203 => ['astral_reconnaissance', 'Réseau psionique', 1, 3, 15000, 10000, 5000, 1.50, 'crystal_production', 0.10, 'planet', 4000, 1.30],
            14204 => ['warp_harmonic_drives', 'Faisceau de traction télékinésique', 1, 4, 20000, 15000, 7500, 1.50, 'cargo_capacity', 0.06, 'planet', 6000, 1.30],
            14205 => ['telepathic_probe_link', 'Technologie de détection améliorée', 1, 5, 25000, 20000, 10000, 1.50, 'probe_speed', 0.06, 'empire', 8000, 1.30],
            14206 => ['crystalline_resonators', 'Compresseur neuromodal', 1, 6, 35000, 25000, 15000, 1.30, 'research_speed', 0.30, 'empire', 10000, 1.30],

            // Tier 2 (slots 7-12)
            14207 => ['vortex_harvesting', 'Neuro-interface', 2, 7, 70000, 40000, 20000, 1.50, 'expedition_finds', 0.10, 'empire', 16000, 1.30],
            14208 => ['astral_cloak', 'Réseau d\'analyse superglobal', 2, 8, 80000, 50000, 20000, 1.20, 'espionage_power', 0.30, 'empire', 18000, 1.35],
            14209 => ['dimensional_cargo_folds', 'Surcadençage (chasseur lourd)', 2, 9, 32000, 24000, 10000, 1.50, 'heavy_fighter_boost', 0.30, 'empire', 12000, 1.25],
            14210 => ['psionic_expedition_guidance', 'Système de propulsion télékinétique', 2, 10, 100000, 60000, 30000, 1.50, 'fuel_consumption', 0.06, 'empire', 2000, 1.30],
            14211 => ['void_energy_collectors', 'Sixième sens', 2, 11, 120000, 70000, 35000, 1.30, 'expedition_finds', 0.20, 'empire', 22000, 1.30],
            14212 => ['dark_matter_attunement', 'Harmonisateur psychique', 2, 12, 150000, 90000, 45000, 1.50, 'research_speed', 0.10, 'empire', 26000, 1.35],

            // Tier 3 (slots 13-18)
            14213 => ['tachyon_sensors', 'Intelligence collective optimisée', 3, 13, 200000, 120000, 60000, 1.50, 'research_speed', 0.10, 'empire', 32000, 1.40],
            14214 => ['psionic_barrier', 'Surcadençage (grand transporteur)', 3, 14, 250000, 150000, 80000, 1.50, 'cargo_capacity', 0.30, 'planet', 36000, 1.40],
            14215 => ['astral_compression_mining', 'Capteurs gravitationnels', 3, 15, 300000, 200000, 100000, 1.50, 'expedition_dark_matter', 0.10, 'empire', 42000, 1.40],
            14216 => ['chronos_accelerator', 'Surcadençage (vaisseau de bataille)', 3, 16, 350000, 220000, 120000, 1.50, 'battleship_boost', 0.30, 'empire', 44000, 1.40],
            14217 => ['nexus_transcendence', 'Matrice de protection psionique', 3, 17, 500000, 300000, 200000, 1.50, 'shield_power', 0.10, 'empire', 55000, 1.40],
            14218 => ['kaelesh_ascension', 'Renforcement d\'explorateur kaelesh', 3, 18, 300000, 180000, 120000, 1.70, 'class_bonus', 1.0, 'empire', 50000, 1.50],
        ];

        foreach ($kaeleshTechs as $id => $def) {
            $techs[] = self::createTech(
                id: $id,
                machineName: $def[0],
                title: $def[1],
                tier: $def[2],
                slotIndex: $def[3],
                metal: $def[4],
                crystal: $def[5],
                deuterium: $def[6],
                factor: $def[7],
                bonusType: $def[8],
                bonusPerLevel: $def[9],
                bonusScope: $def[10],
                durationBase: $def[11],
                durationFactor: $def[12],
                lifeformType: LifeformType::KAELESH
            );
        }

        return $techs;
    }

    /**
     * Helper to instantiate a LifeformTechObject with accurate OGame v13 data.
     */
    private static function createTech(
        int $id,
        string $machineName,
        string $title,
        int $tier,
        int $slotIndex,
        int $metal,
        int $crystal,
        int $deuterium,
        float $factor,
        string $bonusType,
        float $bonusPerLevel,
        string $bonusScope,
        int $durationBase,
        float $durationFactor,
        LifeformType $lifeformType
    ): LifeformTechObject {
        $t = new LifeformTechObject();
        $t->id = $id;
        $t->title = $title;
        $t->machine_name = $machineName;
        $t->class_name = 'lifeformTech' . $id;

        // Compute requirements based on race and tech tier
        $reqMap = match ($lifeformType) {
            LifeformType::HUMANS => match ($tier) {
                1 => ['research_centre' => 1],
                2 => ['research_centre' => 5, 'academy_of_sciences' => 1],
                3 => ['research_centre' => 8, 'neuro_calibration_centre' => 1],
                default => ['research_centre' => 1],
            },
            LifeformType::ROCKTAL => match ($tier) {
                1 => ['rune_technologium' => 1],
                2 => ['rune_technologium' => 5, 'rune_forge' => 1],
                3 => ['rune_technologium' => 8, 'oriktorium' => 1],
                default => ['rune_technologium' => 1],
            },
            LifeformType::MECHAS => match ($tier) {
                1 => ['robotics_research_centre' => 1],
                2 => ['robotics_research_centre' => 5, 'update_network' => 1],
                3 => ['robotics_research_centre' => 8, 'quantum_computer_centre' => 1],
                default => ['robotics_research_centre' => 1],
            },
            LifeformType::KAELESH => match ($tier) {
                1 => ['vortex_chamber' => 1],
                2 => ['vortex_chamber' => 5, 'halls_of_realisation' => 1],
                3 => ['vortex_chamber' => 8, 'forum_of_transcendence' => 1],
                default => ['vortex_chamber' => 1],
            },
            default => [],
        };

        $reqObjects = [];
        foreach ($reqMap as $reqMachineName => $reqLevel) {
            $reqObjects[] = new GameObjectRequirement($reqMachineName, $reqLevel);
        }
        $t->requirements = $reqObjects;

        $techDescriptions = [
            // Humans
            11201 => 'Les ambassadeurs intergalactiques sont capables de traquer des civilisations extraterrestres. De plus, à chaque avancée, ils augmentent la vitesse des vols de reconnaissance pour trouver d\'autres formes de vie dans la vue galaxie. Gardez en tête que l\'exploration n\'est pas sans danger et que des vaisseaux disparaissent de temps à autre.',
            11202 => 'Chaque avancée des extracteurs à haute performance augmente la production de métal, cristal et de deutérium sur toutes les planètes.',
            11203 => 'Cette technologie de moteur rend les vaisseaux civils plus rapides. Chaque avancée augmente la vitesse.',
            11204 => 'À chaque avancée, les générateurs de champ de camouflage réduisent le cout et la durée de développement de la technologie d\'espionnage.',
            11205 => 'Elle permet d\'y cacher une partie des ressources en stock pour qu\'elles échappent aux regards des pilleurs. Une planque augmente la capacité de stockage.',
            11206 => 'Grâce à l\'IA de recherche, les projets de recherche peuvent être achevés plus rapidement. Chaque avancée permet d\'augmenter la vitesse de recherche.',
            11207 => 'Chaque avancée du terraformeur à haute performance réduit le coût, l\'énergie requise et la durée de construction du terraformeur.',
            11208 => 'Chaque avancée des technologies d\'extraction augmente la production de métal, cristal et de deutérium sur toutes les planètes.',
            11209 => 'Chaque avancée d\'étude du chasseur léger Mk II augmente les points de structure, la puissance du bouclier, la puissance de tir, la capacité de fret ainsi que la vitesse de base des chasseurs légers Mk II.',
            11210 => 'Chaque avancée du croiseur Mk II augmente les points de structure, la puissance du bouclier, la puissance de tir, la capacité de fret ainsi que la vitesse de base des croiseurs.',
            11211 => 'Grâce à la technologie de laboratoire améliorée, vos projets de recherche peuvent être menés à terme plus rapidement. Chaque avancée permet d\'augmenter la vitesse de recherche.',
            11212 => 'Chaque avancée du terraformeur à plasma réduit le coût, l\'énergie requise et la durée de construction du terraformeur.',
            11213 => 'À chaque avancée, les propulseurs à basse température réduisent le cout et le temps de développement de la technologie d\'espionnage.',
            11214 => 'Chaque avancée du bombardier Mk II augmente les points de structure, la puissance du bouclier, la puissance de tir, la capacité de fret ainsi que la vitesse de base des bombardiers.',
            11215 => 'Chaque avancée d\'étude du destructeur Mk II augmente les points de structure, la puissance du bouclier, la puissance de tir, la capacité de fret ainsi que la vitesse de base des destructeurs.',
            11216 => 'Chaque avancée du traqueur Mk II augmente les points de structure, la puissance du bouclier, la puissance de tir, la capacité de fret ainsi que la vitesse de base des traqueurs.',
            11217 => 'Grâce aux assistants robotiques, vos projets de recherche peuvent être menés à terme plus rapidement. Chaque avancée permet d\'augmenter la vitesse de recherche.',
            11218 => 'Avec le superordinateur, menez vos projets de recherche en astrophysique à terme plus rapidement. Chaque avancée permet d\'augmenter la vitesse de recherche.',
            // Rock'tal
            12201 => 'Les Roctas exploitent la chaleur du magma planétaire pour affiner leur production énergétique. Grâce aux températures extrêmement élevées, il est possible de stocker temporairement de grandes quantités d\'énergie de manière en toute efficacité, ce qui permet d\'augmenter la production d\'énergie. L\'intérieur des volcans devient ainsi un espace exploitable. Grâce à la recherche sur les batteries volcaniques, le procédé est constamment amélioré afin d\'augmenter encore son efficacité. Les paramètres tels que la pression et la température sont examinés et adaptés dans l\'antre du volcan et les parois rocheuses sont améliorées.',
            12202 => 'Les différentes couches de roches réfléchissent le son de différentes manières, et c\'est précisément cette propriété que les Roctas exploitent pour trouver des gisements de cristal. Ils émettent des vibrations acoustiques dans le sol en profondeur et analysent ensuite l\'écho de ces signaux pour découvrir ce qui se cache dans les profondeurs de la planète. De cette manière, ils parviennent à localiser efficacement des gisements de cristal difficiles à trouver. Ce processus est constamment améliorer dans le but d\'augmenter sa précision.',
            12203 => 'Grâce à leur expérience dans le traitement de roches extrêmement solides, les Roctas construisent leurs systèmes de pompage pour extraire le deutérium à partir de matériaux dont l\'humanité n\'a pas encore pu profiter ou dont le traitement nécessiterait tout simplement trop d\'énergie. Ainsi, la recherche sur les systèmes de pompage à haute énergie permet d\'atteindre des niveaux de charges impensables avec des pompes traditionnelles. Par ailleurs, les matériaux de construction utilisés sont constamment ajustés pour en améliorer la performance.',
            12204 => 'Grâce à des alliages spéciaux à la fois ultralégers et très résistants et à de nouvelles structures de paroi, les Roctas sont en mesure d\'augmenter la capacité de fret des vaisseaux civils sur la planète. Malheureusement, beaucoup de ces matériaux ne sont pas très résistants aux tirs ennemis et ont tendance à se liquéfier en cas d\'attaque. Cela limite leur application aux domaines civils. Ces extensions sont d\'une telle utilité que les Roctas travaillent constamment à leur amélioration.',
            12205 => 'Les Roctas sont la seule forme de vie qui sait renforcer ses bâtiments de production à travers du magma provenant du centre de la planète. Ainsi, les travaux d\'entretien chronophages ne sont plus nécessaires et la quantité extraite augmente. Ce processus peut être appliqué indifféremment à l\'extraction de métal, de cristal et de deutérium pour une efficacité accrue. Les Roctas travaillent constamment à l\'amélioration de ce procédé afin d\'obtenir des résultats encore plus impressionnants.',
            12206 => 'La chaleur provenant du centre de la planète peut être utilisée pour la production générale d\'énergie grâce à la recherche au sein des centrales géothermiques. Les Roctas sont la seule espèce qui sait revêtir ces centrales électriques d\'alliages spéciaux leur permettant de fonctionner même au coeur du magma à des milliers de degrés. D\'énormes sources d\'énergie jusqu\'ici inexploitées sont donc utilisées pour la production d\'électricité. Dans ce contexte, les Roctas travaillent en permanence à l\'optimisation de ses centrales géothermiques pour augmenter la quantité d\'énergie puisée.',
            12207 => 'Les Roctas utilisent les différentes propriétés de la réflexion acoustique pour découvrir la composition des matériaux de la planète. Cette amélioration permet aux détecteurs acousticosismiques de repérer et de classer des « échos » même très faibles. Il est ainsi possible de localiser très précisément des gisements de métal à des profondeurs extrêmes afin de les extraire. Les fréquences utilisées ainsi que la technique de détection sont constamment améliorées afin d\'augmenter la quantité de métal exploitable.',
            12208 => 'Les chasseurs lourds représentent un élément essentiel de toute flotte : mieux équipés et dotés d\'une puissance de feu supérieure à celle de leurs homologues légers, ils ont déjà fait trembler plus d\'un ennemi. Les Roctas utilisent des cristaux ionisés spéciaux pour renforcer les performances de ces vaisseaux. Les cristaux ioniques sont fabriqués à partir de diamants artificiels selon un procédé hautement compliqué et top secret. Grâce à leurs propriétés particulières, ils améliorent la transmission de l\'énergie des vaisseaux et sont utilisés en tant réservoirs d\'énergie très efficaces, mais ce n\'est pas tout ! Leur rayonnement qui n\'est pas dangereux pour les formes de vie minérales comme non minérales, est également utilisé pour renforcer les boucliers.',
            12209 => 'Les stellarators enclavent le plasma utilisé pour la fusion nucléaire dans un champ magnétique puissant. Grâce à des procédés de fabrication de haute précision, les Roctas ont pu atteindre la géométrie complexe du champ magnétique, sans symétrie de rotation, nécessaire au confinement complet des particules chargées avec bien plus de précision qu\'un Humain n\'aurait jamais pu le faire. Ils utilisent également un alliage spécial comme base pour le supraconducteur à basse température, ce qui lui permet de fonctionner efficacement même à des températures relativement élevées. Voilà un exemple impressionnant de l\'évolution de la technologie d\'origine humaine par une espèce extraterrestre très avancée.',
            12210 => 'Grâce à des procédés de fabrication spéciaux, les Roctas sont capables de concevoir des têtes de forage en diamant dont la forme et la nature dépassent de loin la résistance des équivalents utilisés par les Humains. Il est ainsi possible de traverser efficacement des couches de roches extrêmement résistantes pour atteindre les gisements de métaux plus profonds. Ces technologies font l\'objet de recherches constantes afin d\'en améliorer l\'efficacité.',
            12211 => 'Grâce à l\'étude des technologies de haute précision, les Roctas sont capables de faire éclater du cristal par vibrations sismiques ciblées, qui sont comme des tremblements de terre artificiels provoqués par acoustique et qui n\'affectent pas la statique des couches rocheuses environnantes. Cette méthode impressionnante permet d\'exploiter d\'énormes gisements de cristaux en très peu de temps et avec relativement peu d\'efforts. Les Roctas travaillent toujours au développement de fréquences encore plus efficaces.',
            12212 => 'L\'extraction du deutérium à grande profondeur nécessite des quantités d\'énergie considérables. Des pompes alimentées par du magma utilisent l\'énergie géothermique des profondeurs de la planète pour surcadencer des pompes classiques adaptées à cet effet. Grâce aux techniques utilisées par les Roctas pour la construction de leurs bâtiments, ces pompes résistent à cette utilisation haute performance sans engendrer un surplus de maintenance excessif.',
            12213 => 'Les cristaux ioniques des Roctas sont des diamants de synthèse fabriqués spécialement à cet effet. Ils sont ionisés sous haute température au cours d\'un procédé extrêmement complexe. Ils sont capables de stocker efficacement et de manière compacte de grandes quantités d\'énergie pour les utiliser à faibles pertes. Équipée de cette technologie fondamentale puissante, la foreuse permet d\'extraire les ressources de la planète avec encore plus d\'efficacité.',
            12214 => 'Les Roctas construisent souvent des bâtiments et des véhicules orientés sur la structure réticulaire de divers minéraux. Utilisée pour construire des silos de missiles, cette technique en renforce la solidité et minimise la maintenance nécessaire. Leurs connaissances étendues et leur expérience dans l\'utilisation de ces roches permettent d\'accélérer considérablement la construction des silos de missiles et d\'en diminuer le coût.',
            12215 => 'Les Roctas utilisent un émetteur d\'énergie à diamants pour améliorer leur technologie énergétique. L\'émetteur peut transmettre de l\'énergie à tous les récepteurs adaptés sur de grandes distances. Chaque émetteur est équipé de diamants pour accroître son efficacité. Malgré le coût élevé de l\'installation d\'un émetteur d\'énergie à diamants, il fait profiter aux Roctas d\'une réduction significative des coûts et de la durée de recherche des techniques énergétiques.',
            12216 => 'Beaucoup de Roctas se sentent liés au verre de glace volcanique millénaire. Ils l\'utilisent donc naturellement pour construire leurs systèmes de défense : l\'intensification du bouclier à l\'obsidienne augmente non seulement la résistance du bouclier, mais aussi le potentiel d\'attaque des installations de défense.',
            12217 => 'Un groupe de Roctas influents croit en une force rassemblant tout, cachée dans des roches millénaires. Elle irait au-delà des frontières naturelles de la géophysique et de la géochimie. Pour pouvoir prouver à leurs semblables son potentiel non exploité, les sages ont ordonné que les vaisseaux soient équipés de boucliers runiques. Cette résolution a fait de la flotte des Roctas l\'une des superpuissances les mieux défendues de l\'espace.',
            12218 => 'En raison de la relation profonde que les Roctas entretiennent avec les roches, la géologie n\'a pas de secrets pour eux. Leurs connaissances approfondies en la matière ont une influence positive sur l\'extraction des ressources. Le renfort du collecteur rocta combine les connaissances de cette espèce avec leurs technologies avancées qui leur a permis de construire leur empire sur une production de ressources extrêmement efficace.',
            // Mechas
            13201 => 'Pour augmenter leur production de deutérium sur toutes les planètes, les Mécas utilisent une technique de catalyse. Des molécules géantes catalysent le deutérium au cours de processus biochimiques et rendent ainsi l\'extraction beaucoup plus productive. Les Mécas doivent toutefois surveiller les réactions chimiques des catalyseurs en permanence afin d\'éviter toute fluctuation de la production.',
            13202 => 'Le moteur à plasma est l\'un des moteurs les plus puissants actuellement disponibles. Il s\'agit du développement d\'un moteur thermique à arc électrique : ce moteur génère du plasma chaud dans un champ magnétique extrêmement puissant et dans des conditions extrêmes, puis le libère de façon contrôlée. La force de poussée est due à une impulsion de haute énergie basée sur l\'interaction de champs magnétiques. Dans les modes de fonctionnement à faible impulsion, les cycles de charge sont tamponnés par des batteries sophistiquées, ce qui permet à la propulsion de fonctionner efficacement même lors de manœuvres complexes à faible vitesse.',
            13203 => 'Le module d\'optimisation réduit la consommation de carburant en recalculant constamment les données du module de télémétrie du vaisseaux. Par exemple, les courbes de route potentielles sont prises en compte, ce qui permet de faire des estimations très précises de la consommation future de carburant de l\'ensemble de la flotte.',
            13204 => 'L\'IA du dépôt gère tout ce qui concerne le dépôt pour ravitailler efficacement les flottes. Elle est reliée à tous les vaisseaux alliés par un réseau spécial de flotte et peut ainsi déterminer les besoins et aussi le moment exact où le dépôt doit y répondre. L\'approvisionnement en carburant des vaisseaux alliés s\'effectue en toute transparence : l\'IA prend toutes les décisions de manière autonome et les transmet aux vaisseaux concernés.',
            13205 => 'Les chasseurs légers mécas sont considérés comme l\'un des types de vaisseaux les plus maniables de la galaxie, mais leur nature les expose à des forces cinétiques élevées lors des combats. La révision complète améliorere leur intégrité structurelle afin que les chasseurs puissent aller jusqu\'à leur limite absolue de performance et surprendre leurs ennemis avec des manœuvres audacieuses.',
            13206 => 'Les calculs effectués par les ordinateurs décentralisés de la chaîne de production automatisée suivent le principe de la production adaptée à la demande. L\'extraction est donc réglée sur l\'efficacité absolue : aucun rebut n\'est produit au cours de l\'extraction des ressources. Tous les éléments extraits sur chaînes sont utilisés par les Mécas.',
            13207 => 'Les drones espions sont l\'outil le plus important de la stratégie de guerre des Mécas : les drones s\'infiltrent dans les systèmes sans être détectés et transmettent leurs découvertes directement sur une bande de fréquence cryptée du réseau neuronal artificiel. En améliorant l\'IA des drones par apprentissage automatique, ils parviennent à déterminer de nombreux paramètres de reconnaissance de manière autonome. Ils sont ainsi en mesure d\'annuler ou de compléter les ordres d\'intervention si la situation l\'exige.',
            13208 => 'La techniqu de recyclage expérimental est appliquée dans des recycleurs contrôlés par l\'IA qui cherchent des pièces de rechange dans des champs de débris. Tout au long de leur cycle de vie, les recycleurs explorent sans cesse de nouvelles approches de recyclage via l\'apprentissage automatique. Avec le temps, un recycleur devient beaucoup plus efficace et parvient à trouver une utilité aux débris inutilisables pour d\'autres espèces.',
            13209 => 'Les croiseurs mécas apparaissent toujours là où les ennemis s\'y attendent le moins. La révision complète optimise la propulsion par fusion et ajoute un nouveau blindage en alliage expérimental. Les croiseurs peuvent désormais s\'exposer plus longtemps aux tirs directs et se retirer plus rapidement si la situation l\'exige.',
            13210 => 'En utilisant le pilote automatique Slingshot, les Mécas peuvent améliorer les algorithmes qu\'ils utilisent dans le domaine du calcul des itinéraires de vol. Il permet de réaliser des manœuvres complexes d\'inversion de gravité avec une faible consommation de carburant sans qu\'une IA n\'ait à surveiller cette opération. Si une flotte est rappelée à temps, cette manœuvre permet d\'économiser beaucoup de carburant.',
            13211 => 'Les Mécas disposent de la technologie des supraconducteurs à haute température qui fournissent une énergie thermique ou magnétique élevée selon les besoins. Avec cette technologie, le plasma consommé et l\'hélium produit sont tous deux réutilisés. Ces supraconducteurs à haute température sont également installés en standard dans les réacteurs à fusion des Mécas, ce qui réduit les coûts des installations énergétiques.',
            13212 => 'Les vaisseaux de bataille mécas rendent leur flotte redoutable. Au cours de la révision complète, les vaisseaux de bataille obtiennent des systèmes d\'armement à haute performance et un nouveau blindage qui peut même être réparé pendant la bataille (dans une certaine mesure) par des unités mobiles envoyées par des nanorobots de réparation.',
            13213 => 'Toutes les unités des Mécas ont accès à une nouvelle intelligence artificielle colelctive qui représente le subconscient de l\'IA supérieure du réseau neuronal artificiel méca. Ce niveau de conscience collective supplémentaire permet aux unités d\'opérer de manière beaucoup plus autonome. Ainsi ils peuvent travailler dans des conditions inimaginables pour d\'autres formes de vie : par exemple, en profondeur sous la terre, dans de fortes radiations, sur des astéroïdes glacés et dans des atmosphères extrêmement denses.',
            13214 => 'Les traqueurs mécas affrontent toute flotte ennemie sans se soucier de leur propre intégrité. Au cours de la révision complète, les traqueurs sont mis à jour grâce à la toute dernière technologie des Mécas : toutes les unités de la flotte échangent des données à haute fréquence avec l\'ordinateur central du traqueur. Ainsi, les modules d\'IA de formations des Mécas sont capables d\'organiser des attaques surprenantes et dévastatrices.',
            13215 => 'Les redoutables bombardiers Mécas ont été améliorés et dotés de systèmes d\'armes optimisés et d\'un système de ciblage optimisé. Cela augmente la puissance de destruction de ces vaisseaux, chaque tir atteint sa cible pour l\'anéantir brutalement.',
            13216 => 'Les destructeurs mécas ont des boucliers presque impénétrables. La révision complète permet d\'améliorer les éléments suivants : l\'énergie d\'armes thermiques qui frappe les boucliers peut désormais être partiellement absorbée et utilisée comme énergie de blindage grâce à un convertisseur.',
            13217 => 'La technique d\'armement expérimentale repose sur le système de l\'apprentissage automatique : différents systèmes d\'armement et technologies sont combinés jusqu\'à ce que le résultat soit dévastateur. Grâce à la simulation de millions de combats virtuels, la technologie d\'armement est optimisée au point d\'être plusieurs fois supérieure à la technologie ennemie. En attendant que ces nouveaux systèmes d\'armement soient installés dans tous les vaisseaux des Mécas, ils sont testés au cours de petites attaques. Cela permet à l\'IA d\'évaluer très rapidement comment les ennemis s\'adaptent aux nouvelles armes et de les améliorer avant de les installer sur les flottes. Le processus d\'apprentissage automatique n\'est jamais à l\'arrêt : dès qu\'une version d\'armes est livrée, l\'IA peaufine déjà la suivante, afin que les Mécas aient toujours une longueur d\'avance sur l\'ennemi.',
            13218 => 'Le renforcement du général mécas augmente tous les avantages de la classe du général. L\'unité « général » sélectionnée pour un cycle de production est reliée à la flotte par plusieurs réseaux. Cela lui permet également d\'avoir accès aux décisions tactiques prises lors d\'innombrables batailles passées, de prendre des décisions stratégiques très efficaces et de mettre en place une structure de commandement très flexible.',
            // Kaelesh
            14201 => 'Le système de récupération de chaleur kaelesh utilise des réactions exothermiques : l\'énergie libérée est bien supérieure à l\'énergie d\'activation fournie. Ces systèmes sont intégrés dans des modules de récupération d\'énergie afin de réduire la consommation de carburant de tous les vaisseaux.',
            14202 => 'Le traitement au sulfure est utilisé sur toutes les planètes pour augmenter la production de deutérium. Dans l\'extraction du deutérium, la technique de traitement des sulfures engendre une réaction de réduction-oxydation. En combinaison avec l\'échange isotopique à deux températures, il est possible d\'obtenir et de traiter davantage de deutérium.',
            14203 => 'La communication cosmique passe par le réseau psionique. Les Kaeleshs qui surveillent les expéditions ont accès à ce réseau à tout moment pour avertir les vaisseaux à travers l\'espace en cas de danger prévisible. Les espèces qui sous-estiment les pouvoirs psi des Kaeleshs devraient regarder le taux élevé de retour des vaisseaux d\'exploration kaeleshs.',
            14204 => 'Le faisceau de traction télékinésique est un outil surnaturel des Kaeleshs : ils l\'utilisent de préférence sur les vaisseaux d\'exploration pour pouvoir immobiliser d\'autres vaisseaux, même sur des distances moyennes. Bien que le faisceau soit stabilisé par un émetteur, il ne peut être manipulé que par un pilote doté d\'un grand talent de télékinésie. Ces pilotes sont très utiles pour les Kaeleshs, car ils permettent à leurs vaisseaux d\'exploration d\'acquérir de nouveaux vaisseaux avec un taux de réussite élevé.',
            14205 => 'Les Kaeleshs utilisent une technologie de détection améliorée, qui intègre des détecteurs à semiconducteurs haute résolution pour mesurer la lumière. Cette technologie permet d\'étudier la quasi-totalité du spectre électromagnétique des ondes radio et de lumière. Les capteurs détectent une zone susceptible de contenir des ressources et la signalent immédiatement aux vaisseaux d\'exploration.',
            14206 => 'Le compresseur neuromodal est utilisé par l\'équipage des vaisseaux de transport. Il peut réduire les dimensions physiques d\'une cargaison pendant un certain temps sans avoir à augmenter réellement l\'espace fret. L\'utilisation du compresseur est dangereuse, car les calculs doivent être faits avec précision pour ne pas mettre l\'équipage en danger. C\'est pourquoi seuls des officiers de fret très bien formés voyagent à bord des transporteurs kaeleshs.',
            14207 => 'Les Kaeleshs ont désormais la possibilité de se connecter à une neuro-interface. Les chercheurs peuvent ainsi utiliser plus facilement leurs appareils via des motoneurones, mais aussi élaborer des projets de recherche entiers dans le réseau psi. Les projets n\'ont parfois même plus à être exécutés physiquement. Les scientifiques de Kaelesh garantissent une vitesse de recherche très élevée.',
            14208 => 'Le réseau d\'analyse superglobal est utilisé pour améliorer l\'efficacité des phalanges de capteurs. Il est possible de scanner et d\'évaluer les mouvements de flotte dans des systèmes entiers. Comme de nombreuses technologies kaeleshs, le réseau est relié à leurs pouvoirs psi. Cette combinaison de haute technologie et de capacités psychiques transforme les phalanges de capteurs en senseurs à la portée prodigieuse.',
            14209 => 'Les chasseurs lourds kaeleshs sont connus pour être extrêmement puissants, mais le surcadençage de leurs systèmes rend ces vaisseaux encore plus redoutables pour les flottes ennemies : cette amélioration augmente l\'intégrité structurelle, les boucliers psi, les canons phasiques, la capacité de fret et la vitesse de base des chasseurs lourds.',
            14210 => 'Les Kaeleshs ont trouvé le moyen de transférer leurs pouvoirs métaphysiques aux moteurs de certains de leurs vaisseaux. La vitesse de flotte peut être considérablement augmentée grâce à la télékinésie. Le système de propulsion télékinétique n\'est actuellement utilisé que dans les vaisseaux d\'exploration, car les pilotes ont besoin de porter toute leur attention sur le trajet.',
            14211 => 'La méditation transcendantale est une tradition séculaire des Kaeleshs. Les maîtres de cette forme de méditation aiguisent leur sixième sens de telle sorte qu\'ils n\'ont pas besoin d\'un accès direct au réseau psionique. Ils servent le Conseil de l\'unité en parcourant l\'immensité de l\'espace à la recherche de ressources précieuses et en transmettant les zones potentielles aux chefs d\'expédition.',
            14212 => 'Depuis la découverte de l\'harmonisateur psychique, les Kaeleshs peuvent utiliser leurs pouvoirs psi pour comprimer les minéraux. Ainsi, ils peuvent accroître l\'extraction et la production de métal, de cristal et de deutérium.',
            14213 => 'L\'intelligence collective optimisée est le pouvoir psi que les Kaeleshs utilisent pour faire avancer d\'importants projets de recherche. Ainsi, les connaissances acquises dans tous les autres domaines de la vie des Kaeleshs sont également utilisées en science. Chaque Kaelesh libère des ressources psi pour la recherche.',
            14214 => 'Les grands transporteurs kaeleshs sont connus pour leurs performances extrêmes, mais c\'est le surcadençage de leurs systèmes qui leur permet d\'atteindre l\'optimisation maximale : le surcadençage permet une mise à niveau de l\'intégrité structurelle, des boucliers psi, des canons phasiques, de la capacité de fret ainsi que de la vitesse de base des grands transporteurs.',
            14215 => 'Les nouveaux capteurs gravitationnels sondent l\'espace à la recherche de courbures spatiales. Ils perçoivent tout type de variation, y compris les effets de gravité quantique. Cela permet aux Kaeleshs de détecter des sources foisonnantes d\'antimatière. Les vaisseaux d\'exploration peuvent se rendre directement à l\'endroit où les ressources ont été repérées par les capteurs et les récupérer.',
            14216 => 'Les vaisseaux de bataille sont les grands vaisseaux de combat les plus lourdement armés et blindés dont disposent les Kaeleshs. Le surcadençage de leurs systèmes rend ces vaisseaux encore plus redoutables contre les flottes ennemies : cette amélioration augmente l\'intégrité structurelle, les boucliers psi, les canons phasiques, la capacité de fret et la vitesse de base des vaisseaux de bataille.',
            14217 => 'La matrice de protection psionique est sans doute le bouclier le plus puissant que la galaxie ait jamais connu : les Kaeleshs combinent leur technologie avancée avec leurs capacités surnaturelles. La matrice de protection alimente un bouclier de plasma stabilisé à haute énergie et les forces psi collectives de tous les Kaeleshs assurent une protection supplémentaire qui rend le bouclier presque impénétrable. Au cours d\'attaques de grande envergure, les Kaeleshs peuvent attribuer encore plus de focalisation psi à la matrice, de sorte que les ennemis n\'ont pratiquement aucune chance.',
            14218 => 'Les Kaeleshs explorent constamment l\'espace à la recherche de nouvelles découvertes : les ressources, les ennemis et les secrets cosmiques, ils les connaissent tous. Ils ont atteint un niveau de développement aussi élevé qu\'ils utilisent la technologie la plus performante dans ce domaine et leurs capacités métaphysiques sont quasi infinies. Les Kaeleshs dominent la galaxie grâce à leur esprit et à leur technologie d\'expédition.',
        ];

        $techLongDescriptions = [
            // Humans
            11201 => 'Des ambassadeurs intergalactiques sont envoyés dans l\'espace pour rechercher une vie extraterrestre dotée d\'intelligence. Ils suivent une formation approfondie pour faire face aux grands dangers et aux exigences de leur mission. En préparation de leurs longs voyages, ils étudient des matières telles que la technologie, la religion, la politique et l\'astrobiologie. Leur tâche la plus importante est la communication interespèce. Souvent cela détermine le résultat d\'un premier contact. Beaucoup de vaisseaux ont déjà disparu au cours de leur première tentative de communication.',
            11202 => 'Les extracteurs à haute performance permettent d\'augmenter la production de métal, de cristal et de deutérium d\'une planète. Le fonctionnement continu des extracteurs doit être supervisé par une équipe spécialement formée, car les extracteurs fonctionnent toujours à leur puissance maximale. Cet effort supplémentaire porte ces fruits.',
            11203 => 'Les moteurs à fusion sont la dernière génération de technologie de propulsion du secteur civil : les réactions de fusion nucléaire créent un plasma extrêmement chaud, qui utilise une tuyère magnétique pour assurer une propulsion très efficace. De plus, les propulseurs sont optimisés par une réaction proton-proton, de sorte que le gaz interstellaire soit aspiré par un collecteur utilisant des champs de force magnétiques. L\'avantage est que seule une certaine quantité de carburant est nécessaire pour le vol spatial.',
            11204 => 'En espionnage, le camouflage est l\'un des aspects les plus importants. Par conséquent, rien n\'est laissé au hasard dans la construction de générateurs de champ de camouflage. La fabrication est étroitement surveillée étape par étape. Un cristal rare est également utilisé pour fabriquer les générateurs, ce qui rend les objets presque invisibles aux capteurs ennemis. Cet effort s\'avère payant car les générateurs n\'ont pratiquement pas besoin d\'entretien et sont particulièrement rentables à long terme : les couts généraux et le temps de développement de la technologie d\'espionnage sont considérablement réduits par l\'achat d\'un générateur et la technologie en est améliorée. L\'utilisation civile du générateur de champ de camouflage est actuellement interdite et constitue une infraction.',
            11205 => 'Une planque orbitale permet d\'entreposer les ressources en stock qui pourraient attirer les convoitises. Équipée d\'une technologie de camouflage élaborée indétectable par les capteurs traditionnels, ce qui y est entreposé est à l\'abri des voleurs. Quant aux alliés, ils peuvent la localiser à l\'aide d\'algorithmes multidimensionnels qui n\'ont pas encore pu être déchiffrés. Une planque permet d\'augmenter la capacité de stockage d\'une planète. Les conventions actuelles stipulent que les vaisseaux des alliés qui tombent par hasard sur une planque orbitale sont tenus au silence quant à sa position.',
            11206 => 'Cette nouvelle IA de recherche utilise simultanément des réseaux neuronaux artificiels de différents systèmes super intelligents. Cette IA de type 3 a été conçue pour effectuer des calculs exclusivement pour la recherche humaine. Son réseau peut être étendu et amélioré, mais une technologie de cycles d\'auto apprentissage est exclue. Pour s\'en assurer, une IA de type 2 découplée contrôle l\'ensemble du processus de recherche et de développement.',
            11207 => 'Le terraformeur à haut rendement commence par une terraformation partielle pour permettre la croissance des plantes. Ce n\'est qu\'une fois ce processus terminé que le terraformeur lance la deuxième étape : la terraformation complète, à l\'issue de laquelle l\'homme n\'aura plus besoin de porter de masque à oxygène.',
            11208 => 'L\'efficacité de toutes les technologies connues pour l\'extraction de métaux précieux a été testée et réadaptée en fonction des dernières connaissances scientifiques. Chaque avancée augmente la production de métal, cristal et de deutérium sur la planète sans effets négatifs sur l\'homme et l\'environnement.',
            11209 => 'Les chasseurs légers sont la base d\'une formation de vaisseaux. Seule une flotte disposant des chasseurs les plus modernes écrasera son adversaire en combat direct. Chaque avancée du chasseur léger Mk II dans les hangars permet une amélioration technique sur les principales caractéristiques de ces vaisseaux. C\'est à dire la structure, la puissance du bouclier, la puissance de tir, la capacité de fret ainsi que la vitesse de base des chasseurs légers.',
            11210 => 'De par leur polyvalence, les croiseurs sont les vaisseaux les plus importants de la formation. Toute flotte en quête de victoire écrasante ne peut se passer de ce type de vaisseau. Chaque avancée du croiseur Mk II en cale sèche permet une amélioration technique sur les principales caractéristiques de ces vaisseaux. C\'est à dire la structure, la puissance du bouclier, la puissance de tir, la capacité de fret ainsi que la vitesse de base des croiseurs.',
            11211 => 'Les chercheurs bénéficiant de la technologie de laboratoire améliorée ont accès à un équipement de haute qualité et à une automatisation numérique complète et profitent de la miniaturisation de leurs bioréacteurs de laboratoire autonomes ainsi que d\'autres équipements. Une IA contrôle et accélère tous les cycles de développement et les processus de production. Ainsi, de multiples expériences peuvent être évaluées simultanément et les projets de recherche achevés plus rapidement.',
            11212 => 'Le terraformeur à plasma est entièrement conçu pour une terraformation complète à moindre coût. Grâce au plasma haute pression, le terraformeur peut fonctionner en surcadence. Cela permet non seulement d\'augmenter l\'efficacité de la terraformation, mais aussi de réduire les coûts d\'exploitation de l\'ensemble de l\'installation.',
            11213 => 'Les propulseurs à basse température sont utilisés pour les opérations secrètes. En raison de leur faible température, les vaisseaux qui en sont équipés peuvent voyager dans des secteurs ennemis sans être repérés. Cette technologie est basée sur les connaissances les plus récentes en matière de recherche sur les propulsions électromagnétiques. Ces propulseurs sont capables de concentrer le rayonnement térahertz sans que la température n\'augmente fortement. Ces propulseurs étant de nature expérimentale, ils ne sont pas officiellement homologués et ne sont utilisés que pour des missions d\'espionnage.',
            11214 => 'Les bombardiers sont les vaisseaux qu\'un stratège militaire envoie en mission contre des cibles individuelles à endommager ou à détruire. Seuls les bombardiers disposant de la technologie la plus récente atteindront leur objectif. Chaque avancée du bombardier Mk II dans les hangars permet une amélioration technique sur les principales caractéristiques de ces vaisseaux. C\'est à dire la structure, la puissance du bouclier, la puissance de tir, la capacité de fret ainsi que la vitesse de base des bombardiers.',
            11215 => 'Les destructeurs font partie des unités les plus importantes d\'une flotte puissante et dissuasive. Chaque avancée d\'étude du destructeur Mk II en cale sèche permet une amélioration technique sur les principales caractéristiques de ces vaisseaux. C\'est à dire la structure, la puissance du bouclier, la puissance de tir, la capacité de fret ainsi que la vitesse de base des destructeurs.',
            11216 => 'Les traqueurs sont de grands vaisseaux de combat impressionnants, dotés d\'une immense puissance de feu. Toute flotte de combat qui se respecte doit en posséder. Chaque avancée du traqueur Mk II en cale sèche permet une amélioration technique sur les principales caractéristiques de ces vaisseaux. C\'est à dire la structure, la puissance du bouclier, la puissance de tir, la capacité de fret ainsi que la vitesse de base des traqueurs.',
            11217 => 'Un institut de recherche numérique et entièrement automatisé ne serait rien sans ses assistants robotiques. Ils sont les yeux, les oreilles, les bras et les jambes de toute IA de recherche. Les assistants robotiques interviennent également partout où l\'homme ne peut pas intervenir. Ils apportent une contribution importante à la recherche et les qualifier d\'« assistants » est presque injurieux. Mais s\'ils étaient dotés d\'émotions, cette dénomination ne les dérangeraient pas, car ils sont bien trop occupés à leurs recherches.',
            11218 => 'En recherche astrophysique, le superordinateur fournit des résultats et des évaluations extrêmement rapides. Il est connecté à tous les ordinateurs de recherche et centres de calcul pertinents de la planète via un réseau d\'apprentissage automatique. En outre, il dispose d\'une puissance de calcul extraordinairement élevée, qui relègue les superordinateurs actuels à l\'ombre d\'une lune.',
            // Rock'tal
            12201 => 'Les Roctas exploitent la chaleur du magma planétaire pour affiner leur production énergétique. Grâce aux températures extrêmement élevées, il est possible de stocker temporairement de grandes quantités d\'énergie de manière en toute efficacité, ce qui permet d\'augmenter la production d\'énergie. L\'intérieur des volcans devient ainsi un espace exploitable. Grâce à la recherche sur les batteries volcaniques, le procédé est constamment amélioré afin d\'augmenter encore son efficacité. Les paramètres tels que la pression et la température sont examinés et adaptés dans l\'antre du volcan et les parois rocheuses sont améliorées.',
            12202 => 'Les différentes couches de roches réfléchissent le son de différentes manières, et c\'est précisément cette propriété que les Roctas exploitent pour trouver des gisements de cristal. Ils émettent des vibrations acoustiques dans le sol en profondeur et analysent ensuite l\'écho de ces signaux pour découvrir ce qui se cache dans les profondeurs de la planète. De cette manière, ils parviennent à localiser efficacement des gisements de cristal difficiles à trouver. Ce processus est constamment améliorer dans le but d\'augmenter sa précision.',
            12203 => 'Grâce à leur expérience dans le traitement de roches extrêmement solides, les Roctas construisent leurs systèmes de pompage pour extraire le deutérium à partir de matériaux dont l\'humanité n\'a pas encore pu profiter ou dont le traitement nécessiterait tout simplement trop d\'énergie. Ainsi, la recherche sur les systèmes de pompage à haute énergie permet d\'atteindre des niveaux de charges impensables avec des pompes traditionnelles. Par ailleurs, les matériaux de construction utilisés sont constamment ajustés pour en améliorer la performance.',
            12204 => 'Grâce à des alliages spéciaux à la fois ultralégers et très résistants et à de nouvelles structures de paroi, les Roctas sont en mesure d\'augmenter la capacité de fret des vaisseaux civils sur la planète. Malheureusement, beaucoup de ces matériaux ne sont pas très résistants aux tirs ennemis et ont tendance à se liquéfier en cas d\'attaque. Cela limite leur application aux domaines civils. Ces extensions sont d\'une telle utilité que les Roctas travaillent constamment à leur amélioration.',
            12205 => 'Les Roctas sont la seule forme de vie qui sait renforcer ses bâtiments de production à travers du magma provenant du centre de la planète. Ainsi, les travaux d\'entretien chronophages ne sont plus nécessaires et la quantité extraite augmente. Ce processus peut être appliqué indifféremment à l\'extraction de métal, de cristal et de deutérium pour une efficacité accrue. Les Roctas travaillent constamment à l\'amélioration de ce procédé afin d\'obtenir des résultats encore plus impressionnants.',
            12206 => 'La chaleur provenant du centre de la planète peut être utilisée pour la production générale d\'énergie grâce à la recherche au sein des centrales géothermiques. Les Roctas sont la seule espèce qui sait revêtir ces centrales électriques d\'alliages spéciaux leur permettant de fonctionner même au coeur du magma à des milliers de degrés. D\'énormes sources d\'énergie jusqu\'ici inexploitées sont donc utilisées pour la production d\'électricité. Dans ce contexte, les Roctas travaillent en permanence à l\'optimisation de ses centrales géothermiques pour augmenter la quantité d\'énergie puisée.',
            12207 => 'Les Roctas utilisent les différentes propriétés de la réflexion acoustique pour découvrir la composition des matériaux de la planète. Cette amélioration permet aux détecteurs acousticosismiques de repérer et de classer des « échos » même très faibles. Il est ainsi possible de localiser très précisément des gisements de métal à des profondeurs extrêmes afin de les extraire. Les fréquences utilisées ainsi que la technique de détection sont constamment améliorées afin d\'augmenter la quantité de métal exploitable.',
            12208 => 'Les chasseurs lourds représentent un élément essentiel de toute flotte : mieux équipés et dotés d\'une puissance de feu supérieure à celle de leurs homologues légers, ils ont déjà fait trembler plus d\'un ennemi. Les Roctas utilisent des cristaux ionisés spéciaux pour renforcer les performances de ces vaisseaux. Les cristaux ioniques sont fabriqués à partir de diamants artificiels selon un procédé hautement compliqué et top secret. Grâce à leurs propriétés particulières, ils améliorent la transmission de l\'énergie des vaisseaux et sont utilisés en tant réservoirs d\'énergie très efficaces, mais ce n\'est pas tout ! Leur rayonnement qui n\'est pas dangereux pour les formes de vie minérales comme non minérales, est également utilisé pour renforcer les boucliers.',
            12209 => 'Les stellarators enclavent le plasma utilisé pour la fusion nucléaire dans un champ magnétique puissant. Grâce à des procédés de fabrication de haute précision, les Roctas ont pu atteindre la géométrie complexe du champ magnétique, sans symétrie de rotation, nécessaire au confinement complet des particules chargées avec bien plus de précision qu\'un Humain n\'aurait jamais pu le faire. Ils utilisent également un alliage spécial comme base pour le supraconducteur à basse température, ce qui lui permet de fonctionner efficacement même à des températures relativement élevées. Voilà un exemple impressionnant de l\'évolution de la technologie d\'origine humaine par une espèce extraterrestre très avancée.',
            12210 => 'Grâce à des procédés de fabrication spéciaux, les Roctas sont capables de concevoir des têtes de forage en diamant dont la forme et la nature dépassent de loin la résistance des équivalents utilisés par les Humains. Il est ainsi possible de traverser efficacement des couches de roches extrêmement résistantes pour atteindre les gisements de métaux plus profonds. Ces technologies font l\'objet de recherches constantes afin d\'en améliorer l\'efficacité.',
            12211 => 'Grâce à l\'étude des technologies de haute précision, les Roctas sont capables de faire éclater du cristal par vibrations sismiques ciblées, qui sont comme des tremblements de terre artificiels provoqués par acoustique et qui n\'affectent pas la statique des couches rocheuses environnantes. Cette méthode impressionnante permet d\'exploiter d\'énormes gisements de cristaux en très peu de temps et avec relativement peu d\'efforts. Les Roctas travaillent toujours au développement de fréquences encore plus efficaces.',
            12212 => 'L\'extraction du deutérium à grande profondeur nécessite des quantités d\'énergie considérables. Des pompes alimentées par du magma utilisent l\'énergie géothermique des profondeurs de la planète pour surcadencer des pompes classiques adaptées à cet effet. Grâce aux techniques utilisées par les Roctas pour la construction de leurs bâtiments, ces pompes résistent à cette utilisation haute performance sans engendrer un surplus de maintenance excessif.',
            12213 => 'Les cristaux ioniques des Roctas sont des diamants de synthèse fabriqués spécialement à cet effet. Ils sont ionisés sous haute température au cours d\'un procédé extrêmement complexe. Ils sont capables de stocker efficacement et de manière compacte de grandes quantités d\'énergie pour les utiliser à faibles pertes. Équipée de cette technologie fondamentale puissante, la foreuse permet d\'extraire les ressources de la planète avec encore plus d\'efficacité.',
            12214 => 'Les Roctas construisent souvent des bâtiments et des véhicules orientés sur la structure réticulaire de divers minéraux. Utilisée pour construire des silos de missiles, cette technique en renforce la solidité et minimise la maintenance nécessaire. Leurs connaissances étendues et leur expérience dans l\'utilisation de ces roches permettent d\'accélérer considérablement la construction des silos de missiles et d\'en diminuer le coût.',
            12215 => 'Les Roctas utilisent un émetteur d\'énergie à diamants pour améliorer leur technologie énergétique. L\'émetteur peut transmettre de l\'énergie à tous les récepteurs adaptés sur de grandes distances. Chaque émetteur est équipé de diamants pour accroître son efficacité. Malgré le coût élevé de l\'installation d\'un émetteur d\'énergie à diamants, il fait profiter aux Roctas d\'une réduction significative des coûts et de la durée de recherche des techniques énergétiques.',
            12216 => 'Beaucoup de Roctas se sentent liés au verre de glace volcanique millénaire. Ils l\'utilisent donc naturellement pour construire leurs systèmes de défense : l\'intensification du bouclier à l\'obsidienne augmente non seulement la résistance du bouclier, mais aussi le potentiel d\'attaque des installations de défense.',
            12217 => 'Un groupe de Roctas influents croit en une force rassemblant tout, cachée dans des roches millénaires. Elle irait au-delà des frontières naturelles de la géophysique et de la géochimie. Pour pouvoir prouver à leurs semblables son potentiel non exploité, les sages ont ordonné que les vaisseaux soient équipés de boucliers runiques. Cette résolution a fait de la flotte des Roctas l\'une des superpuissances les mieux défendues de l\'espace.',
            12218 => 'En raison de la relation profonde que les Roctas entretiennent avec les roches, la géologie n\'a pas de secrets pour eux. Leurs connaissances approfondies en la matière ont une influence positive sur l\'extraction des ressources. Le renfort du collecteur rocta combine les connaissances de cette espèce avec leurs technologies avancées qui leur a permis de construire leur empire sur une production de ressources extrêmement efficace.',
            // Mechas
            13201 => 'Pour augmenter leur production de deutérium sur toutes les planètes, les Mécas utilisent une technique de catalyse. Des molécules géantes catalysent le deutérium au cours de processus biochimiques et rendent ainsi l\'extraction beaucoup plus productive. Les Mécas doivent toutefois surveiller les réactions chimiques des catalyseurs en permanence afin d\'éviter toute fluctuation de la production.',
            13202 => 'Le moteur à plasma est l\'un des moteurs les plus puissants actuellement disponibles. Il s\'agit du développement d\'un moteur thermique à arc électrique : ce moteur génère du plasma chaud dans un champ magnétique extrêmement puissant et dans des conditions extrêmes, puis le libère de façon contrôlée. La force de poussée est due à une impulsion de haute énergie basée sur l\'interaction de champs magnétiques. Dans les modes de fonctionnement à faible impulsion, les cycles de charge sont tamponnés par des batteries sophistiquées, ce qui permet à la propulsion de fonctionner efficacement même lors de manœuvres complexes à faible vitesse.',
            13203 => 'Le module d\'optimisation réduit la consommation de carburant en recalculant constamment les données du module de télémétrie du vaisseaux. Par exemple, les courbes de route potentielles sont prises en compte, ce qui permet de faire des estimations très précises de la consommation future de carburant de l\'ensemble de la flotte.',
            13204 => 'L\'IA du dépôt gère tout ce qui concerne le dépôt pour ravitailler efficacement les flottes. Elle est reliée à tous les vaisseaux alliés par un réseau spécial de flotte et peut ainsi déterminer les besoins et aussi le moment exact où le dépôt doit y répondre. L\'approvisionnement en carburant des vaisseaux alliés s\'effectue en toute transparence : l\'IA prend toutes les décisions de manière autonome et les transmet aux vaisseaux concernés.',
            13205 => 'Les chasseurs légers mécas sont considérés comme l\'un des types de vaisseaux les plus maniables de la galaxie, mais leur nature les expose à des forces cinétiques élevées lors des combats. La révision complète améliorere leur intégrité structurelle afin que les chasseurs puissent aller jusqu\'à leur limite absolue de performance et surprendre leurs ennemis avec des manœuvres audacieuses.',
            13206 => 'Les calculs effectués par les ordinateurs décentralisés de la chaîne de production automatisée suivent le principe de la production adaptée à la demande. L\'extraction est donc réglée sur l\'efficacité absolue : aucun rebut n\'est produit au cours de l\'extraction des ressources. Tous les éléments extraits sur chaînes sont utilisés par les Mécas.',
            13207 => 'Les drones espions sont l\'outil le plus important de la stratégie de guerre des Mécas : les drones s\'infiltrent dans les systèmes sans être détectés et transmettent leurs découvertes directement sur une bande de fréquence cryptée du réseau neuronal artificiel. En améliorant l\'IA des drones par apprentissage automatique, ils parviennent à déterminer de nombreux paramètres de reconnaissance de manière autonome. Ils sont ainsi en mesure d\'annuler ou de compléter les ordres d\'intervention si la situation l\'exige.',
            13208 => 'La techniqu de recyclage expérimental est appliquée dans des recycleurs contrôlés par l\'IA qui cherchent des pièces de rechange dans des champs de débris. Tout au long de leur cycle de vie, les recycleurs explorent sans cesse de nouvelles approches de recyclage via l\'apprentissage automatique. Avec le temps, un recycleur devient beaucoup plus efficace et parvient à trouver une utilité aux débris inutilisables pour d\'autres espèces.',
            13209 => 'Les croiseurs mécas apparaissent toujours là où les ennemis s\'y attendent le moins. La révision complète optimise la propulsion par fusion et ajoute un nouveau blindage en alliage expérimental. Les croiseurs peuvent désormais s\'exposer plus longtemps aux tirs directs et se retirer plus rapidement si la situation l\'exige.',
            13210 => 'En utilisant le pilote automatique Slingshot, les Mécas peuvent améliorer les algorithmes qu\'ils utilisent dans le domaine du calcul des itinéraires de vol. Il permet de réaliser des manœuvres complexes d\'inversion de gravité avec une faible consommation de carburant sans qu\'une IA n\'ait à surveiller cette opération. Si une flotte est rappelée à temps, cette manœuvre permet d\'économiser beaucoup de carburant.',
            13211 => 'Les Mécas disposent de la technologie des supraconducteurs à haute température qui fournissent une énergie thermique ou magnétique élevée selon les besoins. Avec cette technologie, le plasma consommé et l\'hélium produit sont tous deux réutilisés. Ces supraconducteurs à haute température sont également installés en standard dans les réacteurs à fusion des Mécas, ce qui réduit les coûts des installations énergétiques.',
            13212 => 'Les vaisseaux de bataille mécas rendent leur flotte redoutable. Au cours de la révision complète, les vaisseaux de bataille obtiennent des systèmes d\'armement à haute performance et un nouveau blindage qui peut même être réparé pendant la bataille (dans une certaine mesure) par des unités mobiles envoyées par des nanorobots de réparation.',
            13213 => 'Toutes les unités des Mécas ont accès à une nouvelle intelligence artificielle colelctive qui représente le subconscient de l\'IA supérieure du réseau neuronal artificiel méca. Ce niveau de conscience collective supplémentaire permet aux unités d\'opérer de manière beaucoup plus autonome. Ainsi ils peuvent travailler dans des conditions inimaginables pour d\'autres formes de vie : par exemple, en profondeur sous la terre, dans de fortes radiations, sur des astéroïdes glacés et dans des atmosphères extrêmement denses.',
            13214 => 'Les traqueurs mécas affrontent toute flotte ennemie sans se soucier de leur propre intégrité. Au cours de la révision complète, les traqueurs sont mis à jour grâce à la toute dernière technologie des Mécas : toutes les unités de la flotte échangent des données à haute fréquence avec l\'ordinateur central du traqueur. Ainsi, les modules d\'IA de formations des Mécas sont capables d\'organiser des attaques surprenantes et dévastatrices.',
            13215 => 'Les redoutables bombardiers Mécas ont été améliorés et dotés de systèmes d\'armes optimisés et d\'un système de ciblage optimisé. Cela augmente la puissance de destruction de ces vaisseaux, chaque tir atteint sa cible pour l\'anéantir brutalement.',
            13216 => 'Les destructeurs mécas ont des boucliers presque impénétrables. La révision complète permet d\'améliorer les éléments suivants : l\'énergie d\'armes thermiques qui frappe les boucliers peut désormais être partiellement absorbée et utilisée comme énergie de blindage grâce à un convertisseur.',
            13217 => 'La technique d\'armement expérimentale repose sur le système de l\'apprentissage automatique : différents systèmes d\'armement et technologies sont combinés jusqu\'à ce que le résultat soit dévastateur. Grâce à la simulation de millions de combats virtuels, la technologie d\'armement est optimisée au point d\'être plusieurs fois supérieure à la technologie ennemie. En attendant que ces nouveaux systèmes d\'armement soient installés dans tous les vaisseaux des Mécas, ils sont testés au cours de petites attaques. Cela permet à l\'IA d\'évaluer très rapidement comment les ennemis s\'adaptent aux nouvelles armes et de les améliorer avant de les installer sur les flottes. Le processus d\'apprentissage automatique n\'est jamais à l\'arrêt : dès qu\'une version d\'armes est livrée, l\'IA peaufine déjà la suivante, afin que les Mécas aient toujours une longueur d\'avance sur l\'ennemi.',
            13218 => 'Le renforcement du général mécas augmente tous les avantages de la classe du général. L\'unité « général » sélectionnée pour un cycle de production est reliée à la flotte par plusieurs réseaux. Cela lui permet également d\'avoir accès aux décisions tactiques prises lors d\'innombrables batailles passées, de prendre des décisions stratégiques très efficaces et de mettre en place une structure de commandement très flexible.',
            // Kaelesh
            14201 => 'Le système de récupération de chaleur kaelesh utilise des réactions exothermiques : l\'énergie libérée est bien supérieure à l\'énergie d\'activation fournie. Ces systèmes sont intégrés dans des modules de récupération d\'énergie afin de réduire la consommation de carburant de tous les vaisseaux.',
            14202 => 'Le traitement au sulfure est utilisé sur toutes les planètes pour augmenter la production de deutérium. Dans l\'extraction du deutérium, la technique de traitement des sulfures engendre une réaction de réduction-oxydation. En combinaison avec l\'échange isotopique à deux températures, il est possible d\'obtenir et de traiter davantage de deutérium.',
            14203 => 'La communication cosmique passe par le réseau psionique. Les Kaeleshs qui surveillent les expéditions ont accès à ce réseau à tout moment pour avertir les vaisseaux à travers l\'espace en cas de danger prévisible. Les espèces qui sous-estiment les pouvoirs psi des Kaeleshs devraient regarder le taux élevé de retour des vaisseaux d\'exploration kaeleshs.',
            14204 => 'Le faisceau de traction télékinésique est un outil surnaturel des Kaeleshs : ils l\'utilisent de préférence sur les vaisseaux d\'exploration pour pouvoir immobiliser d\'autres vaisseaux, même sur des distances moyennes. Bien que le faisceau soit stabilisé par un émetteur, il ne peut être manipulé que par un pilote doté d\'un grand talent de télékinésie. Ces pilotes sont très utiles pour les Kaeleshs, car ils permettent à leurs vaisseaux d\'exploration d\'acquérir de nouveaux vaisseaux avec un taux de réussite élevé.',
            14205 => 'Les Kaeleshs utilisent une technologie de détection améliorée, qui intègre des détecteurs à semiconducteurs haute résolution pour mesurer la lumière. Cette technologie permet d\'étudier la quasi-totalité du spectre électromagnétique des ondes radio et de lumière. Les capteurs détectent une zone susceptible de contenir des ressources et la signalent immédiatement aux vaisseaux d\'exploration.',
            14206 => 'Le compresseur neuromodal est utilisé par l\'équipage des vaisseaux de transport. Il peut réduire les dimensions physiques d\'une cargaison pendant un certain temps sans avoir à augmenter réellement l\'espace fret. L\'utilisation du compresseur est dangereuse, car les calculs doivent être faits avec précision pour ne pas mettre l\'équipage en danger. C\'est pourquoi seuls des officiers de fret très bien formés voyagent à bord des transporteurs kaeleshs.',
            14207 => 'Les Kaeleshs ont désormais la possibilité de se connecter à une neuro-interface. Les chercheurs peuvent ainsi utiliser plus facilement leurs appareils via des motoneurones, mais aussi élaborer des projets de recherche entiers dans le réseau psi. Les projets n\'ont parfois même plus à être exécutés physiquement. Les scientifiques de Kaelesh garantissent une vitesse de recherche très élevée.',
            14208 => 'Le réseau d\'analyse superglobal est utilisé pour améliorer l\'efficacité des phalanges de capteurs. Il est possible de scanner et d\'évaluer les mouvements de flotte dans des systèmes entiers. Comme de nombreuses technologies kaeleshs, le réseau est relié à leurs pouvoirs psi. Cette combinaison de haute technologie et de capacités psychiques transforme les phalanges de capteurs en senseurs à la portée prodigieuse.',
            14209 => 'Les chasseurs lourds kaeleshs sont connus pour être extrêmement puissants, mais le surcadençage de leurs systèmes rend ces vaisseaux encore plus redoutables pour les flottes ennemies : cette amélioration augmente l\'intégrité structurelle, les boucliers psi, les canons phasiques, la capacité de fret et la vitesse de base des chasseurs lourds.',
            14210 => 'Les Kaeleshs ont trouvé le moyen de transférer leurs pouvoirs métaphysiques aux moteurs de certains de leurs vaisseaux. La vitesse de flotte peut être considérablement augmentée grâce à la télékinésie. Le système de propulsion télékinétique n\'est actuellement utilisé que dans les vaisseaux d\'exploration, car les pilotes ont besoin de porter toute leur attention sur le trajet.',
            14211 => 'La méditation transcendantale est une tradition séculaire des Kaeleshs. Les maîtres de cette forme de méditation aiguisent leur sixième sens de telle sorte qu\'ils n\'ont pas besoin d\'un accès direct au réseau psionique. Ils servent le Conseil de l\'unité en parcourant l\'immensité de l\'espace à la recherche de ressources précieuses et en transmettant les zones potentielles aux chefs d\'expédition.',
            14212 => 'Depuis la découverte de l\'harmonisateur psychique, les Kaeleshs peuvent utiliser leurs pouvoirs psi pour comprimer les minéraux. Ainsi, ils peuvent accroître l\'extraction et la production de métal, de cristal et de deutérium.',
            14213 => 'L\'intelligence collective optimisée est le pouvoir psi que les Kaeleshs utilisent pour faire avancer d\'importants projets de recherche. Ainsi, les connaissances acquises dans tous les autres domaines de la vie des Kaeleshs sont également utilisées en science. Chaque Kaelesh libère des ressources psi pour la recherche.',
            14214 => 'Les grands transporteurs kaeleshs sont connus pour leurs performances extrêmes, mais c\'est le surcadençage de leurs systèmes qui leur permet d\'atteindre l\'optimisation maximale : le surcadençage permet une mise à niveau de l\'intégrité structurelle, des boucliers psi, des canons phasiques, de la capacité de fret ainsi que de la vitesse de base des grands transporteurs.',
            14215 => 'Les nouveaux capteurs gravitationnels sondent l\'espace à la recherche de courbures spatiales. Ils perçoivent tout type de variation, y compris les effets de gravité quantique. Cela permet aux Kaeleshs de détecter des sources foisonnantes d\'antimatière. Les vaisseaux d\'exploration peuvent se rendre directement à l\'endroit où les ressources ont été repérées par les capteurs et les récupérer.',
            14216 => 'Les vaisseaux de bataille sont les grands vaisseaux de combat les plus lourdement armés et blindés dont disposent les Kaeleshs. Le surcadençage de leurs systèmes rend ces vaisseaux encore plus redoutables contre les flottes ennemies : cette amélioration augmente l\'intégrité structurelle, les boucliers psi, les canons phasiques, la capacité de fret et la vitesse de base des vaisseaux de bataille.',
            14217 => 'La matrice de protection psionique est sans doute le bouclier le plus puissant que la galaxie ait jamais connu : les Kaeleshs combinent leur technologie avancée avec leurs capacités surnaturelles. La matrice de protection alimente un bouclier de plasma stabilisé à haute énergie et les forces psi collectives de tous les Kaeleshs assurent une protection supplémentaire qui rend le bouclier presque impénétrable. Au cours d\'attaques de grande envergure, les Kaeleshs peuvent attribuer encore plus de focalisation psi à la matrice, de sorte que les ennemis n\'ont pratiquement aucune chance.',
            14218 => 'Les Kaeleshs explorent constamment l\'espace à la recherche de nouvelles découvertes : les ressources, les ennemis et les secrets cosmiques, ils les connaissent tous. Ils ont atteint un niveau de développement aussi élevé qu\'ils utilisent la technologie la plus performante dans ce domaine et leurs capacités métaphysiques sont quasi infinies. Les Kaeleshs dominent la galaxie grâce à leur esprit et à leur technologie d\'expédition.',
        ];

        $titleKey = 't_lifeforms.research.' . $machineName . '.title';
        $descKey = 't_lifeforms.research.' . $machineName . '.description';
        $t->title = Lang::has($titleKey) ? (string) __($titleKey) : $title;
        $t->description = Lang::has($descKey) ? (string) __($descKey) : ($techDescriptions[$id] ?? "Technologie de forme de vie : {$title}.");
        $t->description_long = $techLongDescriptions[$id] ?? $t->description;
        $t->price = new GameObjectPrice($metal, $crystal, $deuterium, 0, $factor);
        $t->lifeform_type = $lifeformType;
        $t->tier = $tier;
        $t->slot_index = $slotIndex;
        $t->bonus_type = $bonusType;
        $t->bonus_per_level = $bonusPerLevel;
        $t->bonus_scope = $bonusScope;
        $t->duration_base = $durationBase;
        $t->duration_factor = $durationFactor;

        $t->assets = new GameObjectAssets();
        $t->assets->imgMicro = "lifeforms/techs/{$machineName}_micro.jpg";
        $t->assets->imgSmall = "lifeforms/techs/{$machineName}_small.jpg";

        return $t;
    }
}
