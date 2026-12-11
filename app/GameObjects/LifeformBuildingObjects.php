<?php

namespace OGame\GameObjects;

use Illuminate\Support\Facades\Lang;
use OGame\Enums\LifeformType;
use OGame\GameObjects\Models\Fields\GameObjectAssets;
use OGame\GameObjects\Models\Fields\GameObjectPrice;
use OGame\GameObjects\Models\Fields\GameObjectRequirement;
use OGame\GameObjects\Models\LifeformBuildingObject;
use OGame\Models\Enums\PlanetType;

class LifeformBuildingObjects
{
    /**
     * Returns all lifeform building objects.
     *
     * Source: lifeform/ogame_v13_definitive_100pct_master.json → lifeformsData.buildings
     * Cost formula:  floor(BaseCost * CostFactor^(TargetLevel-1) * TargetLevel)
     * Energy formula: floor(TargetLevel * EnergyBaseCost * CostFactor^TargetLevel)
     * Duration formula: floor(TargetLevel * DurationBase * DurationFactor^TargetLevel / UniverseSpeed)
     *
     * @return array<LifeformBuildingObject>
     */
    public static function get(): array
    {
        $buildings = [];

        // ==========================================
        // 1. HUMANS BUILDINGS (11101 - 11112)
        // ==========================================
        // [id => [machineName, title, metal, crystal, deuterium, energyBase, costFactor, durationBase, durationFactor, bonusType, slotIndex, requirements]]
        $humanDefs = [
            11101 => ['residential_sector', 'Secteur résidentiel', 7, 2, 0, 0, 1.20, 40, 1.21, 'population', 1, []],
            11102 => ['biosphere_farm', 'Ferme biosphérique', 5, 2, 0, 8, 1.23, 40, 1.25, 'food', 2, []],
            11103 => ['research_centre', 'Centre de recherche', 20000, 25000, 10000, 10, 1.30, 16000, 1.25, 'research_slot', 3, ['residential_sector' => 1]],
            11104 => ['academy_of_sciences', 'Académie des sciences', 5000, 3200, 1500, 15, 1.70, 16000, 1.60, 'tech_boost', 4, ['research_centre' => 1]],
            11105 => ['neuro_calibration_centre', 'Centre de neurocalibrage', 50000, 40000, 50000, 30, 1.70, 64000, 1.70, 'energy_boost', 5, ['research_centre' => 5, 'academy_of_sciences' => 1]],
            11106 => ['high_energy_smelting', 'Fusion à haute énergie', 9000, 6000, 3000, 40, 1.50, 2000, 1.30, 'metal_production', 6, ['research_centre' => 8]],
            11107 => ['food_silo', 'Réserve alimentaire', 25000, 13000, 7000, 0, 1.09, 12000, 1.17, 'food_storage', 7, ['biosphere_farm' => 5]],
            11108 => ['fusion_powered_production', 'Extraction par fusion', 50000, 25000, 15000, 80, 1.50, 28000, 1.20, 'deuterium_production', 8, ['high_energy_smelting' => 5]],
            11109 => ['skyscraper', 'Tour d\'habitation', 75000, 20000, 25000, 50, 1.09, 40000, 1.20, 'population', 9, ['residential_sector' => 21]],
            11110 => ['biotech_lab', 'Laboratoire de biotechnologie', 150000, 30000, 15000, 60, 1.12, 52000, 1.20, 'research_cost_reduction', 10, ['biosphere_farm' => 25]],
            11111 => ['metropolis', 'Métropolis', 80000, 35000, 60000, 90, 1.50, 90000, 1.30, 'population_and_food', 11, ['academy_of_sciences' => 15]],
            11112 => ['planetary_shield_generator', 'Bouclier planétaire', 250000, 125000, 125000, 100, 1.15, 95000, 1.20, 'planetary_shield', 12, ['research_centre' => 20]],
        ];

        foreach ($humanDefs as $id => $def) {
            $buildings[] = self::createBuilding(
                id: $id,
                machineName: $def[0],
                title: $def[1],
                metal: $def[2],
                crystal: $def[3],
                deuterium: $def[4],
                energyBase: $def[5],
                factor: $def[6],
                durationBase: $def[7],
                durationFactor: $def[8],
                bonusType: $def[9],
                slotIndex: $def[10],
                requirements: $def[11],
                lifeformType: LifeformType::HUMANS
            );
        }

        // ==========================================
        // 2. ROCK'TAL BUILDINGS (12101 - 12112)
        // ==========================================
        $rocktalDefs = [
            12101 => ['meditation_enclave', 'Enclave stoïque', 9, 3, 0, 0, 1.20, 40, 1.21, 'population', 1, []],
            12102 => ['crystal_farm', 'Culture du cristal', 7, 2, 0, 10, 1.20, 40, 1.21, 'food', 2, []],
            12103 => ['rune_technologium', 'Centre technologique runique', 40000, 10000, 15000, 15, 1.30, 16000, 1.25, 'research_slot', 3, ['meditation_enclave' => 1]],
            12104 => ['rune_forge', 'Forge runique', 5000, 3800, 1000, 20, 1.70, 16000, 1.60, 'metal_production', 4, ['rune_technologium' => 1]],
            12105 => ['oriktorium', 'Orictorium', 50000, 40000, 50000, 60, 1.65, 64000, 1.70, 'crystal_production', 5, ['rune_technologium' => 5, 'rune_forge' => 1]],
            12106 => ['magma_forge', 'Fusion magmatique', 10000, 8000, 1000, 40, 1.40, 2000, 1.30, 'energy_production', 6, ['rune_technologium' => 8]],
            12107 => ['disruption_chamber', 'Chambre de disruption', 20000, 15000, 10000, 0, 1.20, 16000, 1.25, 'defense_armor', 7, ['crystal_farm' => 5]],
            12108 => ['monumental_citadel', 'Monument rocheux', 50000, 35000, 15000, 80, 1.50, 40000, 1.40, 'storage_capacity', 8, ['magma_forge' => 5]],
            12109 => ['crystal_refinery', 'Raffinerie de cristaux', 85000, 44000, 25000, 90, 1.40, 40000, 1.20, 'crystal_production', 9, ['meditation_enclave' => 21]],
            12110 => ['deuterium_synthesizer_booster', 'Syntoniseur de deutérium', 120000, 50000, 20000, 90, 1.40, 52000, 1.20, 'deuterium_production', 10, ['crystal_farm' => 25]],
            12111 => ['mineral_research_centre', 'Centre de recherche sur les minéraux', 250000, 150000, 100000, 120, 1.80, 90000, 1.30, 'all_mine_production', 11, ['rune_forge' => 15]],
            12112 => ['advanced_megalith', 'Usine de traitement à haut rendement', 250000, 125000, 125000, 100, 1.50, 95000, 1.30, 'all_production', 12, ['rune_technologium' => 20]],
        ];

        foreach ($rocktalDefs as $id => $def) {
            $buildings[] = self::createBuilding(
                id: $id,
                machineName: $def[0],
                title: $def[1],
                metal: $def[2],
                crystal: $def[3],
                deuterium: $def[4],
                energyBase: $def[5],
                factor: $def[6],
                durationBase: $def[7],
                durationFactor: $def[8],
                bonusType: $def[9],
                slotIndex: $def[10],
                requirements: $def[11],
                lifeformType: LifeformType::ROCKTAL
            );
        }

        // ==========================================
        // 3. MECHAS BUILDINGS (13101 - 13112)
        // ==========================================
        $mechasDefs = [
            13101 => ['assembly_line', 'Chaîne de production', 6, 2, 0, 0, 1.21, 40, 1.22, 'population', 1, []],
            13102 => ['fusion_cell_factory', 'Usine de fusion de cellules', 5, 2, 0, 8, 1.18, 48, 1.20, 'food', 2, []],
            13103 => ['robotics_research_centre', 'Centre de recherche en robotique', 30000, 20000, 10000, 13, 1.30, 16000, 1.25, 'research_slot', 3, ['assembly_line' => 1]],
            13104 => ['update_network', 'Réseau d\'actualisation', 5000, 3800, 1000, 10, 1.80, 16000, 1.60, 'tech_boost', 4, ['robotics_research_centre' => 1]],
            13105 => ['quantum_computer_centre', 'Centre d\'informatique quantique', 50000, 40000, 50000, 40, 1.80, 64000, 1.70, 'energy_boost', 5, ['robotics_research_centre' => 5, 'update_network' => 1]],
            13106 => ['automated_assembly_line', 'Centre d\'assemblage automatisé', 7500, 7000, 1000, 0, 1.30, 2000, 1.30, 'shipyard_speed', 6, ['robotics_research_centre' => 8]],
            13107 => ['high_performance_transformer', 'Transformateur hyperpuissant', 35000, 15000, 10000, 40, 1.50, 16000, 1.40, 'shield_boost', 7, ['fusion_cell_factory' => 5]],
            13108 => ['microchip_assembly_line', 'Chaîne de production de micropuces', 50000, 20000, 30000, 40, 1.07, 12000, 1.17, 'fleet_speed', 8, ['automated_assembly_line' => 5]],
            13109 => ['production_assembly_hall', 'Atelier de montage', 100000, 10000, 3000, 80, 1.14, 40000, 1.30, 'shipyard_speed', 9, ['assembly_line' => 21]],
            13110 => ['high_performance_synthesiser', 'Synthétiseur à haut rendement', 100000, 40000, 20000, 60, 1.50, 52000, 1.20, 'deuterium_production', 10, ['fusion_cell_factory' => 25]],
            13111 => ['chip_mass_production', 'Production de masse de puces', 55000, 50000, 30000, 70, 1.50, 50000, 1.30, 'population_and_food', 11, ['update_network' => 15]],
            13112 => ['nano_repair_bots', 'Nanorobots réparateurs', 250000, 125000, 125000, 100, 1.40, 95000, 1.40, 'all_production', 12, ['robotics_research_centre' => 20]],
        ];

        foreach ($mechasDefs as $id => $def) {
            $buildings[] = self::createBuilding(
                id: $id,
                machineName: $def[0],
                title: $def[1],
                metal: $def[2],
                crystal: $def[3],
                deuterium: $def[4],
                energyBase: $def[5],
                factor: $def[6],
                durationBase: $def[7],
                durationFactor: $def[8],
                bonusType: $def[9],
                slotIndex: $def[10],
                requirements: $def[11],
                lifeformType: LifeformType::MECHAS
            );
        }

        // ==========================================
        // 4. KAELESH BUILDINGS (14101 - 14112)
        // ==========================================
        $kaeleshDefs = [
            14101 => ['sanctuary', 'Refugium', 4, 3, 0, 0, 1.21, 40, 1.22, 'population', 1, []],
            14102 => ['antimatter_condenser', 'Condensateur d\'antimatière', 6, 3, 0, 9, 1.20, 40, 1.22, 'food', 2, []],
            14103 => ['vortex_chamber', 'Salle à vortex', 20000, 15000, 15000, 10, 1.30, 16000, 1.25, 'research_slot', 3, ['sanctuary' => 1]],
            14104 => ['halls_of_realisation', 'Maison du savoir', 7500, 5000, 800, 15, 1.80, 16000, 1.70, 'tech_boost', 4, ['vortex_chamber' => 1]],
            14105 => ['forum_of_transcendence', 'Forum de la transcendance', 60000, 30000, 50000, 30, 1.80, 64000, 1.80, 'energy_boost', 5, ['vortex_chamber' => 5, 'halls_of_realisation' => 1]],
            14106 => ['antimatter_conveyor', 'Convecteur d\'antimatière', 8500, 5000, 3000, 0, 1.25, 2000, 1.35, 'energy_reduction', 6, ['vortex_chamber' => 8]],
            14107 => ['cloning_laboratory', 'Laboratoire de clonage', 15000, 15000, 5000, 0, 1.20, 12000, 1.20, 'spy_boost', 7, ['antimatter_condenser' => 5]],
            14108 => ['chrysalis_accelerator', 'Accélérateur par chrysalide', 75000, 25000, 30000, 30, 1.05, 16000, 1.18, 'expedition_boost', 8, ['antimatter_conveyor' => 5]],
            14109 => ['bio_modifier', 'Biomodificateur', 87500, 25000, 30000, 40, 1.20, 40000, 1.20, 'fuel_reduction', 9, ['sanctuary' => 21]],
            14110 => ['psionic_modulator', 'Modulateur psionique', 150000, 30000, 30000, 140, 1.40, 52000, 1.80, 'expedition_speed', 10, ['antimatter_condenser' => 25]],
            14111 => ['ship_manufacturing_hall', 'Hangar de construction de vaisseau', 75000, 50000, 55000, 90, 1.20, 90000, 1.30, 'population_and_food', 11, ['halls_of_realisation' => 15]],
            14112 => ['supra_refractor', 'Supraréfracteur', 500000, 250000, 250000, 100, 1.40, 95000, 1.30, 'all_production', 12, ['vortex_chamber' => 20]],
        ];

        foreach ($kaeleshDefs as $id => $def) {
            $buildings[] = self::createBuilding(
                id: $id,
                machineName: $def[0],
                title: $def[1],
                metal: $def[2],
                crystal: $def[3],
                deuterium: $def[4],
                energyBase: $def[5],
                factor: $def[6],
                durationBase: $def[7],
                durationFactor: $def[8],
                bonusType: $def[9],
                slotIndex: $def[10],
                requirements: $def[11],
                lifeformType: LifeformType::KAELESH
            );
        }

        return $buildings;
    }

    /**
     * Helper to instantiate a LifeformBuildingObject with accurate OGame v13 data.
     *
     * @param array<string, int> $requirements
     */
    private static function createBuilding(
        int $id,
        string $machineName,
        string $title,
        int $metal,
        int $crystal,
        int $deuterium,
        int $energyBase,
        float $factor,
        int $durationBase,
        float $durationFactor,
        string $bonusType,
        int $slotIndex,
        array $requirements,
        LifeformType $lifeformType
    ): LifeformBuildingObject {
        $b = new LifeformBuildingObject();
        $b->id = $id;
        $b->title = $title;
        $b->machine_name = $machineName;
        $b->class_name = 'lifeformTech' . $id;

        $reqObjects = [];
        foreach ($requirements as $reqMachineName => $reqLevel) {
            $reqObjects[] = new GameObjectRequirement($reqMachineName, $reqLevel);
        }
        $b->requirements = $reqObjects;

        $buildingDescriptions = [
            // Humans
            11101 => 'Le secteur résidentiel offre des logements aux Humains N1. Chaque avancée permet d\'augmenter la capacité d\'accueil et le taux de croissance sur la planète.',
            11102 => 'Chaque avancée de la ferme biosphérique augmente la capacité de stockage et quantité de nourriture produite par seconde.',
            11103 => 'Le centre de recherche permet de débloquer l\'arbre tech des Humains et réduit à chaque avancée le coût et la durée de recherche de nouvelles technologies.',
            11104 => 'À l\'académie, les Humains N1 sont formés pour devenir des Humains N2. Chaque avancée augmente le nombre d\'Humains formés.',
            11105 => 'Au centre de neurocalibrage, les Humains N2 sont formés pour devenir des Humains N3. Chaque avancée augmente le nombre d\'Humains formés.',
            11106 => 'Chaque avancée de fusion à haute énergie augmente la production de métal sur la planète.',
            11107 => 'La réserve alimentaire permet de distribuer de la nourriture de manière plus efficace. Chaque avancée augmente la quantité maximale de nourriture, réduit la consommation de nourriture des Humains N1 sur cette planète et augmente la vitesse à laquelle les Humains N1, N2 et N3 se reproduisent.',
            11108 => 'Chaque avancée d\'extraction par fusion augmente la production de cristal et de deutérium sur la planète.',
            11109 => 'La tour d\'habitation offre un logement à de nombreux Humains. À chaque avancée, la capacité maximum d\'Humains que la planète peut accueillir croit, ainsi que la vitesse d\'augmentation du nombre d\'Humains N1, N2 et N3.',
            11110 => 'Chaque avancée du laboratoire de biotechnologie augmente la production alimentaire de la planète.',
            11111 => 'Une métropolis améliore toutes les technologies sur la planète.',
            11112 => 'Le bouclier planétaire protège une partie des Humains de la planète en cas d\'attaque. Chaque avancée augmente le nombre d\'Humains protégés.',
            // Rock'tal
            12101 => 'Dans l\'enclave stoïque, certains Roctas trouvent refuge et la possibilité de se recueillir. Bien que ces êtres de pierre impassible n\'aient pas besoin de dormir, une méditation régulière, de préférence entourée de stalactites anciennes, renforce la force mystérieuse qui entretient leurs corps rocheux et purifie l\'esprit. Le nombre de places dans l\'enclave stoïque est limité, mais le bien-être des Roctas qui y sont hébergés est assuré.',
            12102 => 'Les Roctas consomment une multitude de minéraux spécifiques qu\'ils intègrent dans leur corps rocheux. Ils tirent parti des différentes propriétés des minerais et des cristaux pour modifier leur propre composition et les adapter à leurs besoins. Les Roctas ne tiennent pas seulement compte du poids et de la densité des matériaux qu\'ils consomment, mais aussi de leur ductilité, de leur structure atomique et de leur fréquence propre. En fonction de ces exigences, la culture du cristal produit des minéraux spécifiques, parfaitement adaptés aux besoins du Roctas.',
            12103 => 'Au centre technologique runique, les Roctas se réunissent pour découvrir de nouvelles technologies et révéler les secrets de l\'univers. Toutes les connaissances sont répertoriées sous forme de gravures dans des diamants synthétisés artificiellement, que les Roctas parviennent à lire par vibration sonore. L\'ensemble du bâtiment est conçu afin que la forme et la composition de chaque pièce soient parfaitement optimisées pour la transmission de tels signaux.',
            12104 => 'Dans la forge runique, des runes spéciales sont gravées sur le corps des Roctas selon un procédé secret, gardé depuis des temps immémoriaux. Cette opération totalement indolore leur permet de devenir nettement plus intelligents. Ce qui peut ressembler à de la magie pour des personnes non initiées s\'explique « simplement » : les Roctas communiquent principalement entre eux par le biais de différentes vibrations qui se propagent à travers leurs corps rocheux. Les gravures modifient subtilement ces signaux et augmentent le contenu de l\'information transmise.',
            12105 => 'Les Roctas communiquent uniquement à travers des vibrations transmises par la roche. Les secrets les mieux gardés de leur peuple sont ainsi transmis depuis la nuit des temps. Mais seuls les Roctas parvenant à percevoir cette fréquence spécifique ont accès à ce savoir. À l\'Orictorium, ils acquièrent cette capacité secrète en combinant des exercices de méditation spéciaux et des gravures runiques particulières.',
            12106 => 'Les Roctas sont parvenus à utiliser la chaleur du magma du centre de la planète dans leurs opérations industrielles. La fusion magmatique permet de fabriquer des alliages métalliques à des températures extrêmement élevées, ce qui serait impossible au cours d\'opérations de raffinage ordinaires à moindre chaleur. La quantité de magma utilisée est contrôlée avec précision afin d\'éliminer efficacement les impuretés du minerai métallique sans le chauffer à une température trop élevée.',
            12107 => 'Dans la chambre des disruptions, selon la tradition secrète des Roctas, des vibrations sont générées pour augmenter la conductivité des métaux en les poussant à une certaine fréquence. Il en résulte une sorte de supraconducteur acoustique dont l\'efficacité est bien supérieure à celle des conducteurs électriques ordinaires. Cette technologie permet de produire et de distribuer l\'électricité plus efficacement tout en réduisant le gaspillage d\'énergie. Les Roctas conservent si bien le secret de la chambre de disruption, qu\'aucun autre peuple ne connait la façon dont elle fonctionne.',
            12108 => 'On dirait que le monument rocheux ressemble à un bâtiment ordinaire, mais en réalité, il remplit la fonction d\'une caisse de résonance gigantesque. Les fréquences sur lesquelles les Roctas communiquent y sont concentrées et retransmises en toute efficacité. Cela permet une communication plus rapide et plus précise et réduit donc les malentendus au cours d\'un nouveau projet de construction. Avantages : moins de perte de matériel et temps de construction réduit.',
            12109 => 'Dans la raffinerie de cristaux, les cristaux extraits par les Roctas sont soumis à un processus spécial qui purifie les dégâts causés à la matière première. Les Roctas détectent les cristaux défectueux en raison de leurs propriétés de résonance modifiées et les affinent dans la raffinerie de cristaux, ce qui permet de réduire les rebuts d\'extraction. Sous l\'effet de la chaleur et de la pression, les cristaux qui auraient dû être rejetés en raison d\'irrégularités, de fissures ou d\'autres défauts, peuvent tout de même être utilisés pour le raffinement.',
            12110 => 'Le syntoniseur de deutérium utilise un procédé Roctas ancestral pour augmenter la production de deutérium. L\'utilisation de fréquences ciblées facilite l\'électrolyse de l\'eau, ce qui accélère considérablement la vitesse de réaction de la synthèse artificielle du deutérium grâce à l\'effet isotopique cinétique et entraîne en outre une réduction de la consommation d\'énergie par une catalyse jusqu\'ici inconnue des Humains. L\'efficacité en est donc augmentée.',
            12111 => 'Au centre de recherche sur les minéraux, les Roctas effectuent des sondages acoustiques et des expériences sur différents matériaux afin d\'optimiser leurs possibilités d\'application. L\'accent est mis sur les bâtiments spécialisés dans la production de ressources. Les connaissances ainsi acquises sont ensuite utilisées pour améliorer l\'aménagement de ces bâtiments. Cela permet trouver ou de fabriquer le matériau parfait pour chaque domaine d\'application.',
            12112 => 'Grâce à la scission des matériaux optimisée, les Roctas transforment des déchets en ressources précieuses dans l\'usine de recyclage des métaux. Les épaves des vaisseaux ennemis y sont analysées à l\'aide d\'un scanner spécial, puis leurs composants sont triés. Dans la chambre de traitement automatisée, les ressources sont préparées en vue de leur réutilisation.',
            // Mechas
            13101 => 'La chaîne de production emploie des méthodes de pointe qui permettent aux Mécas de se reproduire plus rapidement que toute autre forme de vie connue. Comme ils renoncent aux fonctions émotionnelles de leur IA, leur société bénéficie de nombreux autres avantages : ils peuvent vivre ensemble dans un espace très restreint, ils communiquent de manière extrêmement efficace et ont une marge de manœuvre dans les prises de décision de combat qui n\'est pas limitée par des considérations morales.',
            13102 => 'Les principaux composants des Mécas sont fabriqués dans l\'usine de cellules de fusion. En effet, leur « principale source d\'alimentation » sont ces cellules de fusion. La première génération de Mécas avait encore besoin de plusieurs cellules lors de son premier cycle mécanique. Désormais, les Mécas de ce cycle ne tirent leur énergie que d\'une seule cellule. Dans l\'usine de cellules de fusion, la fabrication des cellules est modifiée : les cellules sont désormais plus compactes et beaucoup plus efficaces sur le plan énergétique. Elles peuvent désormais être livrées en plus grands nombres.',
            13103 => 'La construction d\'un centre de recherche en robotique permet aux Mécas d\'accéder à des technologies supérieures. Grâce à ce centre, les Mécas peuvent non seulement tester leurs propriétés mécaniques améliorées, mais aussi mener des recherches dans les domaines de la transmission de données, de l\'optimisation des chaînes de commande, de la simulation numérique, de l\'efficacité énergétique et de l\'autoconfiguration. Dans le centre de recherche, aucune forme d\'éthique telle qu\'on la trouve chez les formes de vie organiques ne doit venir contaminer la base de données des Mécas.',
            13104 => 'Une fois le réseau d\'actualisation mis en route, tous les Mécas à portée de l\'émetteur réseau s\'y connecteront automatiquement. L\'interface gamma reçoit ainsi une mise à jour du firmware pour tous les composants principaux des Mécas. Ils seront immédiatement plus efficaces et plus rapides dans l\'exercice de leurs fonctions.',
            13105 => 'La création du centre informatique quantique fait passer l\'évolution des Mécas au niveau supérieur : en se connectant au réseau neuronal artificiel fourni par le centre informatique quantique, les Mécas ont accès à une puissance de calcul énorme. Dans le monde quantique, l\'existence des Mécas est redéfinie. Les IA des Mécas sont désormais capables de construire des états quantiques et de calculer des simulations multiples et très complexes.',
            13106 => 'Le centre d\'assemblage automatisé contrôle chaque étape du montage des vaisseaux et une fois suffisamment développé, il permet de fabriquer plusieurs vaisseaux en simultané. Le centre est relié à toutes les installations de production grâce au réseau neuronal artificiel des Mécas et il peut être régulièrement reconfiguré pour une optimisation continue de la fabrication des vaisseaux. Une fois sortis de la ligne de production, les vaisseaux rejoignent directement leurs lieux d\'affectation.',
            13107 => 'Les transformateurs hyperpuissants améliorent considérablement la production d\'énergie des Mécas. Ils augmentent principalement la sortie de divers circuits d\'alimentation énergétique. Les Mécas les utilisent également pour renforcer la transmission de signaux interstellaires. Grâce à leur construction innovatrice, cela n\'entrave pas la fourniture d\'énergie nécessaire à la production. De plus, les transformateurs hyperpuissants ne produisent pratiquement plus de chaleur. Ils ne doivent donc plus être refroidis, ce qui permet d\'économiser davantage d\'énergie.',
            13108 => 'Les puces fabriquées sur la nouvelle chaîne de production de micropuces améliorent la technologie des Mécas et leur production d\'énergie. En effet, les micropuces disposent désormais de transistors à atome unique capables de réaliser des connexions électroniques au niveau atomique : une très faible tension permet de déplacer un seul atome entre deux nanoplaquettes afin de générer un signal numérique. Grâce aux millions de connexions en parallèle, la technologie des Mécas connaît une amélioration considérable de ses performances.',
            13109 => 'Dans l\'atelier de montage, de nouveaux Mécas sont produits sans relâche. La création et le traitement du code sont désormais beaucoup plus rapides et la planification se fait également sans délai. Au cours de la fabrication, les Mécas sont activés et reçoivent immédiatement leurs instructions. Ils peuvent donc commencer à faire des calculs avant même de quitter l\'atelier de montage.',
            13110 => 'Les Mécas sont la seule forme de vie à avoir réussi à synthétiser du deutérium de manière aussi efficace jusqu\'à présent. Le synthétiseur à haut rendement, une installation très complexe, leur permet d\'augmenter la production de deutérium sur la planète. Les déchets chimiques qui en résultent sont hautement toxiques pour les formes de vie biologique, c\'est pourquoi seuls les Mécas peuvent bénéficier de ce procédé.',
            13111 => 'Leur système de production de masse de puces permet aux Mécas de fabriquer des puces en utilisant très peu de ressources. Ils y parviennent grâce à un système de contrôle entièrement automatisé, piloté par l\'IA et à des méthodes de production optimisées. Ce système permet aux Mécas de causer encore plus de dégâts dans la galaxie.',
            13112 => 'Les vaisseaux endommagés des Mécas peuvent être réparés à l\'aide de nanorobots réparateurs. Les nanorobots sont répartis entre différents collectifs et s\'organisent en toute autarcie. Ils disposent d\'une intelligence artificielle collective. Ils sont capables d\'identifier les dommages électriques, mécaniques et liés au logiciel, pour pouvoir ensuite les réparer efficacement. Les nanorobots surveillent leurs progrès de manière autonome et une fois les réparations terminées, ils le signalent immédiatement à la flotte. Cette technologie avancée permet aux Mécas d\'envoyer des vaisseaux sur le terrain alors que les dernières retouches y sont encore apportées.',
            // Kaelesh
            14101 => 'Dans le refugium, on ne trouve pas d\'endroit pour dormir comme c\'est le cas chez les autres espèces. En effet, les Kaeleshs pratiquent le sommeil polyphasique qui prévoit des phases de repos courtes réparties sur le jour et la nuit. Le refugium est donc utilisé pour réaliser d\'autres activités reposantes comme la méditation.',
            14102 => 'Se nourrissant à la base de résidus d\'antimatière, les Kaeleshs nécessitent sur leurs planètes une source de nourriture créée artificiellement. Dispositif simple vu les standards des Kaeleshs, le condensateur d\'antimatière permet d\'en fabriquer dans un petit accélérateur en utilisant les réactions de la création de paires. Le dispositif est stabilisé grâce à la compensation de phases, ce qui permet d\'assurer l\'alimentation constante des Kaeleshs.',
            14103 => 'La salle à vortex permet aux Kaeleshs de tester le potentiel des technologies futures. Pour y parvenir, quelques individus sont placés pendant un certain temps dans un état entre l\'éveil et le sommeil. Grâce à la précognition, les rêveurs peuvent combiner différents résultats de recherches technologiques sans avoir à les tester physiquement auparavant. La salle à vortex permet ainsi aux Kaeleshs d\'accéder à des technologies avancées avec un minimum d\'efforts.',
            14104 => 'Dès qu\'un Kaelesh a passé son examen cosmique, il est considéré comme un membre de la société à part entière et il est autorisé à entrer dans la maison du savoir. Il y aura accès aux connaissances infinies rassemblées par les générations précédentes. Un Kaelesh peut choisir seul la formation qu\'il souhaite poursuivre, mais le Conseil de l\'unité impose à tous l\'étude de la métaphysique et de la méditation.',
            14105 => 'Les Kaeleshs qui se rencontrent dans le forum de la transcendance possèdent un don pour la métaphysique. Dans différents groupes de travail, ils étudient de nouvelles techniques extrasensorielles pour le Conseil de l\'unité. Après avoir analysé minutieusement ces compétences, elles seront apprises à tous les Kaeleshs. La croissance des connaissances de toute la communauté s\'en voit grandement accrue.',
            14106 => 'Le convecteur d\'antimatière augmente l\'efficacité avec laquelle les Kaeleshs sont capables de produire les résidus d\'antimatière qui constituent leur alimentation. Pour que l\'appareil ne produise que les particules nécessaires, les ingénieurs kaeleshs utilisent des instruments piézoélectriques. De plus, le convecteur est capable de disperser les particules au cours d\'une réaction d\'annihilation afin que l\'énergie produite ne génère que la matière nécessaire à la production des résidus.',
            14107 => 'Une fois que les Kaeleshs disposent d\'un laboratoire de clonage, la reproduction cosmique classique devient superflue. Le laboratoire de clonage augmente la vitesse à laquelle de nouveaux Kaeleshs peuvent être créés. Contrairement aux autres espèces, les Kaeleshs considèrent le clonage comme une étape naturelle de l\'évolution mais aussi comme le meilleur moyen d\'atteindre la pureté de l\'esprit. De plus, chaque avancée renforce toutes les technologies de forme de vie des Kaeleshs sur cette planète.',
            14108 => 'Avec la découverte de l\'accélérateur par chrysalide, les Kaeleshs ont atteint le prochain stade de leur évolution. Les Kaeleshs qui y prennent place se soumettent à une transformation morphologique. L\'objectif, une fois la métamorphose opérée, est de disposer d\'un corps parfait et d\'une conscience plus performante. Ce processus cause de grandes douleurs somatiques, mais il est prescrit à chaque Kaelesh par le Conseil de l\'unité.',
            14109 => 'Le biomodificateur permet aux Kaeleshs de travailler plus efficacement avec n\'importe quel matériau biologique ou chimique. Il a ainsi un effet positif sur de nombreux processus de production, ce qui permet aux Kaeleshs de se répandre plus vite et mieux sur leur planète.',
            14110 => 'Le modulateur psionique entre en contact avec tous les scientifiques de la zone d\'influence kaelesh. Il renforce la perception extrasensorielle naturelle dont dispose cette espèce et décuple l\'efficacité de sa communication cosmique. Les informations et les expériences sont ainsi partagées plus rapidement, ce qui est très positif pour la recherche de nouvelles technologies.',
            14111 => 'Dans le hangar de construction de vaisseaux, des ingénieurs kaeleshs hautement qualifiés fabriquent des vaisseaux d\'un genre nouveau. La vitesse de construction des vaisseaux et de toute l\'infrastructure nécessaire est une priorité absolue. Leurs connaissances en communication cosmique sont également utilisées à cet effet, ce qui offre aux ingénieurs une liberté sans limites. Les Kaeleshs parviennent ainsi à réduire le temps de construction de leurs vaisseaux.',
            14112 => 'Le supraréfracteur utilise un capteur optique à haute résolution et un trajet de faisceau optimisé pour effectuer ses recherches l\'espace. Le réfracteur est monté sur un hexapode commandé par logiciel. La précision de ses recherches est extrêmement élevée. Par conséquent, le supraréfracteur est capable de détecter la formation de planétoïdes et de satellites très éloignés. Au plus haut niveau de leur évolution, les Kaeleshs sont capables de concentrer leurs pouvoirs métaphysiques via le supraréfracteur, accélérant ainsi la formation de nouvelles lunes.',
        ];

        $buildingLongDescriptions = [
            // Humans
            11101 => 'Le secteur résidentiel représente certes une possibilité de logement simple, mais les besoins essentiels de ses habitants sont pris en charge. Le concept de cet aménagement a été créé dans le but de cohabiter efficacement à partir des dernières connaissances en sociologie. Toutefois, le nombre de personnes pouvant y être hébergées est limité et les résidents doivent se contenter de petits logements. Il n\'y a pas de séparation par classes. Ce concept devrait avoir un impact positif sur la satisfaction et la productivité des résidents.',
            11102 => 'Dans la ferme biosphérique, l\'astrobiologie permet de générer des aliments variés dont les Humains ont besoin pour survivre. Une simulation raffinée d\'interaction entre les écosystèmes s\'opère : aucune des biocénoses ne fonctionne en système fermé. Grâce à sa connexion contrôlée, les rendements restent efficaces et faciles à planifier. La ferme a aussi une influence psychologique positive sur les Humains, car une partie du personnel y travaille périodiquement : par exemple, un mécanicien de réacteur peut devenir jardinier de la biosphère pendant une certaine période pour relâcher la pression.',
            11103 => 'À l\'origine de toute nouvelle technologie se cachent des scientifiques hautement qualifiés qui testent chaque nouvelle théorie dans la pratique au sein du centre de recherche. Le centre de recherche est spécialisé en recherche appliquée et dans l\'application pratique des théories. On y teste chaque technologie jusqu\'à qu\'elle soit prête à l\'emploi. La recherche fondamentale a également sa place dans le centre de recherche : de nombreuses connaissances issues de la physique expérimentale sont utilisées pour créer de nouvelles technologies. Mais seules les approches qui promettent un véritable progrès technologique à l\'humanité et à son habitat sont poursuivies et menées à terme par les scientifiques du centre de recherche.',
            11104 => 'L\'académie des sciences est la base de l\'éducation humaine de la planète. Une fois leur diplôme de l\'académie en poche, les étudiants peuvent choisir parmi une multitude de formations possibles. Certains diplômés espèrent être directement recrutés par l\'administration militaire territoriale pour rejoindre la flotte spatiale. D\'autres choisissent quant à eux de faire carrière dans la recherche. Quelle que soit la voie que ces jeunes Humains choisissent, leurs études à l\'académie des sciences constituent la base d\'une civilisation émergente et prospère.',
            11105 => 'La prochaine génération de génies scientifiques est formée dans le centre de neurocalibrage : une IA sélectionne le contenu d\'enseignement individuel et adapte parfaitement la durée de la formation et la vitesse à laquelle les connaissances sont transmises aux apprenants. Les apprenants peuvent également interagir avec le système et sélectionner leurs préférences. Des interfaces leur permettent d\'accéder au cyberespace, où ils peuvent se connecter à des réseaux de neurones artificiels. Tous les apprenants du centre de neurcalibrage bénéficient donc des avantages des apprentissages passifs et actifs.',
            11106 => 'La fusion à haute énergie assure une production de métal extrêmement rentable : un courant électrique accélère la vitesse des particules et elles libèrent une énergie thermique extrêmement élevée en raison de leur nature. Cette énergie est aussi utilisée dans l\'accélérateur dans le but d\'améliorer les procédés qui caractérisent cette fusion.',
            11107 => 'Chaque planète a besoin de réserves alimentaires pour subvenir aux besoins de sa population. La distribution et le stockage des aliments générés jouent un rôle majeur. Par ailleurs, les planètes dotées de réserves alimentaires sont mieux protégées en cas de situation d\'urgence où les pénuries alimentaires pourraient devenir problématiques.',
            11108 => 'L\'extraction par fusion exploite la forte pression et l\'énergie radioactive générée par ses petites centrales à fusion connectées. Cela permet d\'augmenter la production de cristal et de deutérium sur la planète et de gagner une forte valeur ajoutée.',
            11109 => 'La tour d\'habitation respecte les normes scientifiques posées par le consortium pour les résidences humaines : son atmosphère chaleureuse et son design conceptuel efficace donnent à ses habitants l\'envie de s\'y installer et d\'y rester. De plus, la décoration d\'intérieur est modulaire et peut être modifiée cycliquement pour simuler la succession naturelle des saisons.',
            11110 => 'Le laboratoire de biotechnologie approvisionne la population d\'une planète en aliments sains et durables. Une civilisation dotée de laboratoires de biotechnologie parviendra presque toujours à éviter les pénuries alimentaires. Grâce à la haute technologie du secteur alimentaire, le laboratoire de biotechnologie peut générer des cultures cellulaires de tous les aliments de consommation courante et plus encore.',
            11111 => 'Le complexe d\'habitation appelé « Métropolis » réunit toutes les infrastructures d\'une société à la pointe de la technologie. L\'aspect pratique est mis au tout premier plan, devant même le design conceptuel du bâtiment, ce qui permet à la métropolis d\'offrir un foyer à un grand nombre d\'Humains. À première vue, le complexe ne parait pas très accueillant, mais ceux qui ont déjà habité l\'un de ses appartements en connaissent les avantages : le cyberespace de divertissement ainsi que le centre zen minimaliste proposent deux façons d\'échapper au quotidien.',
            11112 => 'Le bouclier planétaire est une barrière orbitale hautement sophistiquée qui protège contre les dangers naturels et artificiels. Toutefois, il sert principalement de bouclier contre les attaques ennemies. Il est constitué d\'un plasma issu d\'un mélange de particules d\'ions, d\'électrons libres et d\'atomes neutres. Il est maintenu par un champ magnétique ultra puissant et peut protéger les Humains contre des attaques dévastatrices.',
            // Rock'tal
            12101 => 'Dans l\'enclave stoïque, certains Roctas trouvent refuge et la possibilité de se recueillir. Bien que ces êtres de pierre impassible n\'aient pas besoin de dormir, une méditation régulière, de préférence entourée de stalactites anciennes, renforce la force mystérieuse qui entretient leurs corps rocheux et purifie l\'esprit. Le nombre de places dans l\'enclave stoïque est limité, mais le bien-être des Roctas qui y sont hébergés est assuré.',
            12102 => 'Les Roctas consomment une multitude de minéraux spécifiques qu\'ils intègrent dans leur corps rocheux. Ils tirent parti des différentes propriétés des minerais et des cristaux pour modifier leur propre composition et les adapter à leurs besoins. Les Roctas ne tiennent pas seulement compte du poids et de la densité des matériaux qu\'ils consomment, mais aussi de leur ductilité, de leur structure atomique et de leur fréquence propre. En fonction de ces exigences, la culture du cristal produit des minéraux spécifiques, parfaitement adaptés aux besoins du Roctas.',
            12103 => 'Au centre technologique runique, les Roctas se réunissent pour découvrir de nouvelles technologies et révéler les secrets de l\'univers. Toutes les connaissances sont répertoriées sous forme de gravures dans des diamants synthétisés artificiellement, que les Roctas parviennent à lire par vibration sonore. L\'ensemble du bâtiment est conçu afin que la forme et la composition de chaque pièce soient parfaitement optimisées pour la transmission de tels signaux.',
            12104 => 'Dans la forge runique, des runes spéciales sont gravées sur le corps des Roctas selon un procédé secret, gardé depuis des temps immémoriaux. Cette opération totalement indolore leur permet de devenir nettement plus intelligents. Ce qui peut ressembler à de la magie pour des personnes non initiées s\'explique « simplement » : les Roctas communiquent principalement entre eux par le biais de différentes vibrations qui se propagent à travers leurs corps rocheux. Les gravures modifient subtilement ces signaux et augmentent le contenu de l\'information transmise.',
            12105 => 'Les Roctas communiquent uniquement à travers des vibrations transmises par la roche. Les secrets les mieux gardés de leur peuple sont ainsi transmis depuis la nuit des temps. Mais seuls les Roctas parvenant à percevoir cette fréquence spécifique ont accès à ce savoir. À l\'Orictorium, ils acquièrent cette capacité secrète en combinant des exercices de méditation spéciaux et des gravures runiques particulières.',
            12106 => 'Les Roctas sont parvenus à utiliser la chaleur du magma du centre de la planète dans leurs opérations industrielles. La fusion magmatique permet de fabriquer des alliages métalliques à des températures extrêmement élevées, ce qui serait impossible au cours d\'opérations de raffinage ordinaires à moindre chaleur. La quantité de magma utilisée est contrôlée avec précision afin d\'éliminer efficacement les impuretés du minerai métallique sans le chauffer à une température trop élevée.',
            12107 => 'Dans la chambre des disruptions, selon la tradition secrète des Roctas, des vibrations sont générées pour augmenter la conductivité des métaux en les poussant à une certaine fréquence. Il en résulte une sorte de supraconducteur acoustique dont l\'efficacité est bien supérieure à celle des conducteurs électriques ordinaires. Cette technologie permet de produire et de distribuer l\'électricité plus efficacement tout en réduisant le gaspillage d\'énergie. Les Roctas conservent si bien le secret de la chambre de disruption, qu\'aucun autre peuple ne connait la façon dont elle fonctionne.',
            12108 => 'On dirait que le monument rocheux ressemble à un bâtiment ordinaire, mais en réalité, il remplit la fonction d\'une caisse de résonance gigantesque. Les fréquences sur lesquelles les Roctas communiquent y sont concentrées et retransmises en toute efficacité. Cela permet une communication plus rapide et plus précise et réduit donc les malentendus au cours d\'un nouveau projet de construction. Avantages : moins de perte de matériel et temps de construction réduit.',
            12109 => 'Dans la raffinerie de cristaux, les cristaux extraits par les Roctas sont soumis à un processus spécial qui purifie les dégâts causés à la matière première. Les Roctas détectent les cristaux défectueux en raison de leurs propriétés de résonance modifiées et les affinent dans la raffinerie de cristaux, ce qui permet de réduire les rebuts d\'extraction. Sous l\'effet de la chaleur et de la pression, les cristaux qui auraient dû être rejetés en raison d\'irrégularités, de fissures ou d\'autres défauts, peuvent tout de même être utilisés pour le raffinement.',
            12110 => 'Le syntoniseur de deutérium utilise un procédé Roctas ancestral pour augmenter la production de deutérium. L\'utilisation de fréquences ciblées facilite l\'électrolyse de l\'eau, ce qui accélère considérablement la vitesse de réaction de la synthèse artificielle du deutérium grâce à l\'effet isotopique cinétique et entraîne en outre une réduction de la consommation d\'énergie par une catalyse jusqu\'ici inconnue des Humains. L\'efficacité en est donc augmentée.',
            12111 => 'Au centre de recherche sur les minéraux, les Roctas effectuent des sondages acoustiques et des expériences sur différents matériaux afin d\'optimiser leurs possibilités d\'application. L\'accent est mis sur les bâtiments spécialisés dans la production de ressources. Les connaissances ainsi acquises sont ensuite utilisées pour améliorer l\'aménagement de ces bâtiments. Cela permet trouver ou de fabriquer le matériau parfait pour chaque domaine d\'application.',
            12112 => 'Grâce à la scission des matériaux optimisée, les Roctas transforment des déchets en ressources précieuses dans l\'usine de recyclage des métaux. Les épaves des vaisseaux ennemis y sont analysées à l\'aide d\'un scanner spécial, puis leurs composants sont triés. Dans la chambre de traitement automatisée, les ressources sont préparées en vue de leur réutilisation.',
            // Mechas
            13101 => 'La chaîne de production emploie des méthodes de pointe qui permettent aux Mécas de se reproduire plus rapidement que toute autre forme de vie connue. Comme ils renoncent aux fonctions émotionnelles de leur IA, leur société bénéficie de nombreux autres avantages : ils peuvent vivre ensemble dans un espace très restreint, ils communiquent de manière extrêmement efficace et ont une marge de manœuvre dans les prises de décision de combat qui n\'est pas limitée par des considérations morales.',
            13102 => 'Les principaux composants des Mécas sont fabriqués dans l\'usine de cellules de fusion. En effet, leur « principale source d\'alimentation » sont ces cellules de fusion. La première génération de Mécas avait encore besoin de plusieurs cellules lors de son premier cycle mécanique. Désormais, les Mécas de ce cycle ne tirent leur énergie que d\'une seule cellule. Dans l\'usine de cellules de fusion, la fabrication des cellules est modifiée : les cellules sont désormais plus compactes et beaucoup plus efficaces sur le plan énergétique. Elles peuvent désormais être livrées en plus grands nombres.',
            13103 => 'La construction d\'un centre de recherche en robotique permet aux Mécas d\'accéder à des technologies supérieures. Grâce à ce centre, les Mécas peuvent non seulement tester leurs propriétés mécaniques améliorées, mais aussi mener des recherches dans les domaines de la transmission de données, de l\'optimisation des chaînes de commande, de la simulation numérique, de l\'efficacité énergétique et de l\'autoconfiguration. Dans le centre de recherche, aucune forme d\'éthique telle qu\'on la trouve chez les formes de vie organiques ne doit venir contaminer la base de données des Mécas.',
            13104 => 'Une fois le réseau d\'actualisation mis en route, tous les Mécas à portée de l\'émetteur réseau s\'y connecteront automatiquement. L\'interface gamma reçoit ainsi une mise à jour du firmware pour tous les composants principaux des Mécas. Ils seront immédiatement plus efficaces et plus rapides dans l\'exercice de leurs fonctions.',
            13105 => 'La création du centre informatique quantique fait passer l\'évolution des Mécas au niveau supérieur : en se connectant au réseau neuronal artificiel fourni par le centre informatique quantique, les Mécas ont accès à une puissance de calcul énorme. Dans le monde quantique, l\'existence des Mécas est redéfinie. Les IA des Mécas sont désormais capables de construire des états quantiques et de calculer des simulations multiples et très complexes.',
            13106 => 'Le centre d\'assemblage automatisé contrôle chaque étape du montage des vaisseaux et une fois suffisamment développé, il permet de fabriquer plusieurs vaisseaux en simultané. Le centre est relié à toutes les installations de production grâce au réseau neuronal artificiel des Mécas et il peut être régulièrement reconfiguré pour une optimisation continue de la fabrication des vaisseaux. Une fois sortis de la ligne de production, les vaisseaux rejoignent directement leurs lieux d\'affectation.',
            13107 => 'Les transformateurs hyperpuissants améliorent considérablement la production d\'énergie des Mécas. Ils augmentent principalement la sortie de divers circuits d\'alimentation énergétique. Les Mécas les utilisent également pour renforcer la transmission de signaux interstellaires. Grâce à leur construction innovatrice, cela n\'entrave pas la fourniture d\'énergie nécessaire à la production. De plus, les transformateurs hyperpuissants ne produisent pratiquement plus de chaleur. Ils ne doivent donc plus être refroidis, ce qui permet d\'économiser davantage d\'énergie.',
            13108 => 'Les puces fabriquées sur la nouvelle chaîne de production de micropuces améliorent la technologie des Mécas et leur production d\'énergie. En effet, les micropuces disposent désormais de transistors à atome unique capables de réaliser des connexions électroniques au niveau atomique : une très faible tension permet de déplacer un seul atome entre deux nanoplaquettes afin de générer un signal numérique. Grâce aux millions de connexions en parallèle, la technologie des Mécas connaît une amélioration considérable de ses performances.',
            13109 => 'Dans l\'atelier de montage, de nouveaux Mécas sont produits sans relâche. La création et le traitement du code sont désormais beaucoup plus rapides et la planification se fait également sans délai. Au cours de la fabrication, les Mécas sont activés et reçoivent immédiatement leurs instructions. Ils peuvent donc commencer à faire des calculs avant même de quitter l\'atelier de montage.',
            13110 => 'Les Mécas sont la seule forme de vie à avoir réussi à synthétiser du deutérium de manière aussi efficace jusqu\'à présent. Le synthétiseur à haut rendement, une installation très complexe, leur permet d\'augmenter la production de deutérium sur la planète. Les déchets chimiques qui en résultent sont hautement toxiques pour les formes de vie biologique, c\'est pourquoi seuls les Mécas peuvent bénéficier de ce procédé.',
            13111 => 'Leur système de production de masse de puces permet aux Mécas de fabriquer des puces en utilisant très peu de ressources. Ils y parviennent grâce à un système de contrôle entièrement automatisé, piloté par l\'IA et à des méthodes de production optimisées. Ce système permet aux Mécas de causer encore plus de dégâts dans la galaxie.',
            13112 => 'Les vaisseaux endommagés des Mécas peuvent être réparés à l\'aide de nanorobots réparateurs. Les nanorobots sont répartis entre différents collectifs et s\'organisent en toute autarcie. Ils disposent d\'une intelligence artificielle collective. Ils sont capables d\'identifier les dommages électriques, mécaniques et liés au logiciel, pour pouvoir ensuite les réparer efficacement. Les nanorobots surveillent leurs progrès de manière autonome et une fois les réparations terminées, ils le signalent immédiatement à la flotte. Cette technologie avancée permet aux Mécas d\'envoyer des vaisseaux sur le terrain alors que les dernières retouches y sont encore apportées.',
            // Kaelesh
            14101 => 'Dans le refugium, on ne trouve pas d\'endroit pour dormir comme c\'est le cas chez les autres espèces. En effet, les Kaeleshs pratiquent le sommeil polyphasique qui prévoit des phases de repos courtes réparties sur le jour et la nuit. Le refugium est donc utilisé pour réaliser d\'autres activités reposantes comme la méditation.',
            14102 => 'Se nourrissant à la base de résidus d\'antimatière, les Kaeleshs nécessitent sur leurs planètes une source de nourriture créée artificiellement. Dispositif simple vu les standards des Kaeleshs, le condensateur d\'antimatière permet d\'en fabriquer dans un petit accélérateur en utilisant les réactions de la création de paires. Le dispositif est stabilisé grâce à la compensation de phases, ce qui permet d\'assurer l\'alimentation constante des Kaeleshs.',
            14103 => 'La salle à vortex permet aux Kaeleshs de tester le potentiel des technologies futures. Pour y parvenir, quelques individus sont placés pendant un certain temps dans un état entre l\'éveil et le sommeil. Grâce à la précognition, les rêveurs peuvent combiner différents résultats de recherches technologiques sans avoir à les tester physiquement auparavant. La salle à vortex permet ainsi aux Kaeleshs d\'accéder à des technologies avancées avec un minimum d\'efforts.',
            14104 => 'Dès qu\'un Kaelesh a passé son examen cosmique, il est considéré comme un membre de la société à part entière et il est autorisé à entrer dans la maison du savoir. Il y aura accès aux connaissances infinies rassemblées par les générations précédentes. Un Kaelesh peut choisir seul la formation qu\'il souhaite poursuivre, mais le Conseil de l\'unité impose à tous l\'étude de la métaphysique et de la méditation.',
            14105 => 'Les Kaeleshs qui se rencontrent dans le forum de la transcendance possèdent un don pour la métaphysique. Dans différents groupes de travail, ils étudient de nouvelles techniques extrasensorielles pour le Conseil de l\'unité. Après avoir analysé minutieusement ces compétences, elles seront apprises à tous les Kaeleshs. La croissance des connaissances de toute la communauté s\'en voit grandement accrue.',
            14106 => 'Le convecteur d\'antimatière augmente l\'efficacité avec laquelle les Kaeleshs sont capables de produire les résidus d\'antimatière qui constituent leur alimentation. Pour que l\'appareil ne produise que les particules nécessaires, les ingénieurs kaeleshs utilisent des instruments piézoélectriques. De plus, le convecteur est capable de disperser les particules au cours d\'une réaction d\'annihilation afin que l\'énergie produite ne génère que la matière nécessaire à la production des résidus.',
            14107 => 'Une fois que les Kaeleshs disposent d\'un laboratoire de clonage, la reproduction cosmique classique devient superflue. Le laboratoire de clonage augmente la vitesse à laquelle de nouveaux Kaeleshs peuvent être créés. Contrairement aux autres espèces, les Kaeleshs considèrent le clonage comme une étape naturelle de l\'évolution mais aussi comme le meilleur moyen d\'atteindre la pureté de l\'esprit. De plus, chaque avancée renforce toutes les technologies de forme de vie des Kaeleshs sur cette planète.',
            14108 => 'Avec la découverte de l\'accélérateur par chrysalide, les Kaeleshs ont atteint le prochain stade de leur évolution. Les Kaeleshs qui y prennent place se soumettent à une transformation morphologique. L\'objectif, une fois la métamorphose opérée, est de disposer d\'un corps parfait et d\'une conscience plus performante. Ce processus cause de grandes douleurs somatiques, mais il est prescrit à chaque Kaelesh par le Conseil de l\'unité.',
            14109 => 'Le biomodificateur permet aux Kaeleshs de travailler plus efficacement avec n\'importe quel matériau biologique ou chimique. Il a ainsi un effet positif sur de nombreux processus de production, ce qui permet aux Kaeleshs de se répandre plus vite et mieux sur leur planète.',
            14110 => 'Le modulateur psionique entre en contact avec tous les scientifiques de la zone d\'influence kaelesh. Il renforce la perception extrasensorielle naturelle dont dispose cette espèce et décuple l\'efficacité de sa communication cosmique. Les informations et les expériences sont ainsi partagées plus rapidement, ce qui est très positif pour la recherche de nouvelles technologies.',
            14111 => 'Dans le hangar de construction de vaisseaux, des ingénieurs kaeleshs hautement qualifiés fabriquent des vaisseaux d\'un genre nouveau. La vitesse de construction des vaisseaux et de toute l\'infrastructure nécessaire est une priorité absolue. Leurs connaissances en communication cosmique sont également utilisées à cet effet, ce qui offre aux ingénieurs une liberté sans limites. Les Kaeleshs parviennent ainsi à réduire le temps de construction de leurs vaisseaux.',
            14112 => 'Le supraréfracteur utilise un capteur optique à haute résolution et un trajet de faisceau optimisé pour effectuer ses recherches l\'espace. Le réfracteur est monté sur un hexapode commandé par logiciel. La précision de ses recherches est extrêmement élevée. Par conséquent, le supraréfracteur est capable de détecter la formation de planétoïdes et de satellites très éloignés. Au plus haut niveau de leur évolution, les Kaeleshs sont capables de concentrer leurs pouvoirs métaphysiques via le supraréfracteur, accélérant ainsi la formation de nouvelles lunes.',
        ];

        $titleKey = 't_lifeforms.buildings.' . $machineName . '.title';
        $descKey = 't_lifeforms.buildings.' . $machineName . '.description';
        $b->title = Lang::has($titleKey) ? (string) __($titleKey) : $title;
        $b->description = Lang::has($descKey) ? (string) __($descKey) : ($buildingDescriptions[$id] ?? "Bâtiment de forme de vie avancé.");
        $b->description_long = $buildingLongDescriptions[$id] ?? $b->description;
        $b->price = new GameObjectPrice($metal, $crystal, $deuterium, 0, $factor);
        $b->valid_planet_types = [PlanetType::Planet];
        $b->lifeform_type = $lifeformType;
        $b->slot_index = $slotIndex;
        $b->bonus_type = $bonusType;
        $b->bonus_per_level = 0.01;
        $b->duration_base = $durationBase;
        $b->duration_factor = $durationFactor;
        $b->energy_base_cost = $energyBase;

        $b->assets = new GameObjectAssets();
        $b->assets->imgMicro = "lifeforms/buildings/{$machineName}_micro.jpg";
        $b->assets->imgSmall = "lifeforms/buildings/{$machineName}_small.jpg";

        return $b;
    }
}
