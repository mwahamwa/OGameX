<?php

return [
    'welcome_message' => [
        'from' => 'OGameX',
        'subject' => 'Welkom bij OGameX!',
        'body' => 'Gegroet Keizer :player!

Gefeliciteerd met de start van je illustere carrière. Ik zal hier zijn om je door je eerste stappen te leiden.

Aan de linkerkant zie je het menu waarmee je je galactische rijk kunt overzien en besturen.

Je hebt het Overzicht al gezien. Met Grondstoffen en Faciliteiten kun je gebouwen bouwen om je rijk uit te breiden. Begin met het bouwen van een Zonne-energiecentrale om energie voor je mijnen te winnen.

Breid vervolgens je Metaalmijn en Kristalmijn uit om vitale grondstoffen te produceren. Kijk gerust zelf rond. Je zult je vast snel thuis voelen.

Je kunt hier meer hulp, tips en tactieken vinden:

Discord Chat: Discord Server
Forum: OGameX Forum
Ondersteuning: Spelondersteuning

Actuele aankondigingen en wijzigingen in het spel vind je alleen op de forums.

Nu ben je klaar voor de toekomst. Veel succes!

Dit bericht wordt over 7 dagen verwijderd.',
    ],
    'return_of_fleet_with_resources' => [
        'from' => 'Vlootcommando',
        'subject' => 'Terugkeer van een vloot',
        'body' => 'Je vloot keert terug van :from naar :to en heeft goederen afgeleverd:

Metaal: :metal
Kristal: :crystal
Deuterium: :deuterium',
    ],
    'return_of_fleet' => [
        'from' => 'Vlootcommando',
        'subject' => 'Terugkeer van een vloot',
        'body' => 'Je vloot keert terug van :from naar :to.

De vloot vervoert geen goederen.',
    ],
    'fleet_deployment_with_resources' => [
        'from' => 'Vlootcommando',
        'subject' => 'Vlootstationering',
        'body' => 'Een van je vloten van :from heeft :to bereikt en goederen afgeleverd:

Metaal: :metal
Kristal: :crystal
Deuterium: :deuterium',
    ],
    'fleet_deployment' => [
        'from' => 'Vlootcommando',
        'subject' => 'Vlootstationering',
        'body' => 'Een van je vloten van :from heeft :to bereikt. De vloot vervoert geen goederen.',
    ],
    'transport_arrived' => [
        'from' => 'Vlootcommando',
        'subject' => 'Aankomst op planeet',
        'body' => 'Je vloot van :from bereikt :to en levert goederen af:
Metaal: :metal Kristal: :crystal Deuterium: :deuterium',
    ],
    'transport_received' => [
        'from' => 'Vlootcommando',
        'subject' => 'Inkomende vloot',
        'body' => 'Een inkomende vloot van :from heeft je planeet :to bereikt en goederen afgeleverd:
Metaal: :metal Kristal: :crystal Deuterium: :deuterium',
    ],
    'acs_defend_arrival_host' => [
        'from' => 'Ruimtebewaking',
        'subject' => 'Vloot meert aan',
        'body' => 'Een vloot is aangekomen op :to.',
    ],
    'acs_defend_arrival_sender' => [
        'from' => 'Vlootcommando',
        'subject' => 'Vloot meert aan',
        'body' => 'Een vloot is aangekomen op :to.',
    ],
    'colony_established' => [
        'from' => 'Vlootcommando',
        'subject' => 'Kolonisatierapport',
        'body' => 'De vloot heeft de aangewezen coördinaten :coordinates bereikt, vond daar een nieuwe planeet en begon onmiddellijk met de ontwikkeling.',
    ],
    'colony_establish_fail_astrophysics' => [
        'from' => 'Kolonisten',
        'subject' => 'Kolonisatierapport',
        'body' => 'De vloot heeft de aangewezen coördinaten :coordinates bereikt en bevestigd dat de planeet geschikt is. Maar kort na aanvang realiseerden de kolonisten zich dat hun astrofysische kennis ontoereikend was.',
    ],
    'espionage_report' => [
        'from' => 'Vlootcommando',
        'subject' => 'Spionagerapport van :planet',
    ],
    'espionage_detected' => [
        'from' => 'Vlootcommando',
        'subject' => 'Spionagerapport van planeet :planet',
        'body' => 'Een buitenlandse vloot van planeet :planet (:attacker_name) is gesignaleerd nabij jouw planeet :target_planet (:target_player_name). Kans op contraspionage: :chance %',
    ],
    'battle_report' => [
        'from' => 'Vlootcommando',
        'subject' => 'Gevechtsrapport :coordinates',
    ],
    'fleet_lost_contact' => [
        'from' => 'Vlootcommando',
        'subject' => 'Het contact met de aanvallende vloot is verloren gegaan. :coordinates',
        'body' => '(Dit betekent dat deze in de eerste ronde is vernietigd.)',
    ],
    'debris_field_harvest' => [
        'from' => 'Vlootcommando',
        'subject' => 'Oogstrapport van puinveld op :coordinates',
        'body' => 'Je recyclers (:amount) hebben het puinveld op coördinaten :coordinates bereikt en de volgende grondstoffen verzameld:

Metaal: :metal
Kristal: :crystal
Deuterium: :deuterium',
    ],
    'expedition_resources_captured' => ':resource_type :resource_amount zijn buitgemaakt.',
    'expedition_dark_matter_captured' => '(:dark_matter_amount Donkere Materie)',
    'expedition_units_captured' => 'De volgende schepen maken nu deel uit van de vloot:',
    'expedition_unexplored_statement' => 'Logboek van de communicatieofficier: Het lijkt erop dat dit deel van het universum nog niet eerder is verkend.',
    'expedition_depletion' => [
        'logbook_level_0_1' => 'Notitie uit het logboek van de communicatieofficier: Het lijkt erop dat dit deel van het universum nog niet is verkend.',
        'logbook_level_0_2' => 'Notitie uit het logboek van de communicatieofficier: Het voelt geweldig om als eersten door een onverkende sector te reizen.',
        'logbook_level_1_1' => 'Notitie uit het logboek van de communicatieofficier: We hebben wrakstukken van oude ruimteschepen gevonden. We zijn hier niet de eersten.',
        'logbook_level_1_2' => 'Notitie uit het logboek van de communicatieofficier: Het lijkt erop dat er nog nooit mensen in dit deel van de melkweg zijn geweest.',
        'logbook_level_2_1' => 'Notitie uit het logboek van de communicatieofficier: We hebben vriendelijk radiocontact gelegd met andere expedities in deze sector.',
        'logbook_level_2_2' => 'Notitie uit het logboek van de communicatieofficier: We kwamen bijna in botsing met een andere expeditievloot. Ik dacht niet dat hier anderen zouden zijn.',
        'logbook_level_3_1' => 'Notitie uit het logboek van de communicatieofficier: We hebben bewijs gevonden dat er meerdere expeditievloten in het gebied zijn. We keren terug naar huis.',
    ],
    'expedition_failed' => [
        'from' => 'Vlootcommando',
        'subject' => 'Expeditieresultaat',
        'body' => [
            1 => 'Behalve wat kleine asteroïden was er niets interessants in deze sector.',
            2 => 'Je expeditie heeft niets bijzonders gevonden in deze onbekende sector.',
            3 => 'De sensoren van de vloot detecteerden geen noemenswaardige activiteit.',
            4 => 'De expeditie maakte prachtige foto\'s van een supernova, maar vond geen grondstoffen.',
            5 => 'Een doodse stilte heerst in dit kwadrant van de ruimte.',
            6 => 'De expeditie kwam niets anders tegen dan kosmisch stof en absolute leegte.',
            7 => 'Er viel niets te ontdekken op de verkende coördinaten.',
            8 => 'Sensorresultaten tonen aan dat deze sector volledig verlaten is.',
            9 => 'De expeditievloot keert met lege handen terug na een rustige reis.',
            10 => 'Er werd niets relevants gevonden tijdens de verkenning van dit gebied.',
            11 => 'De schepen voerden grondige scans uit zonder nuttige vondsten.',
            12 => 'De expeditie doorkruiste een sector zonder grondstoffen of levensvormen.',
            13 => 'Geen afwijkende signalen of grondstoffen gedetecteerd tijdens de missie.',
            14 => 'De bemanning voerde wetenschappelijke tests uit maar verzamelde geen materiaal.',
            15 => 'De expeditie keert terug naar de basis zonder noemenswaardige resultaten.',
        ],
    ],
    'expedition_gain_resources' => [
        'from' => 'Vlootcommando',
        'subject' => 'Expeditieresultaat',
        'body' => [
            1 => 'We hebben een enorm asteroïdenveld vol mineralen gevonden. Onze vrachtschepen zijn tot de nok toe gevuld!',
            2 => 'De expeditie ontdekte een verlaten handelskonvooi vol waardevolle grondstoffen.',
            3 => 'Sensoren detecteerden een mineraalgordel met een hoge dichtheid aan grondstoffen.',
            4 => 'De expeditie heeft grondstoffen geborgen uit een verlaten mijnbouwbasis.',
            5 => 'Een planeet met rijke oppervlakteafzettingen werd succesvol ontgonnen door onze drones.',
            6 => 'Grote hoeveelheden grondstoffen zijn gewonnen uit ronddrijvende asteroïden.',
            7 => 'Je expeditie stuitte op wrakken van een oude veldslag. Onderdelen werden gerecycled tot grondstoffen.',
            8 => 'We ontmoetten een klein konvooi dat hulp nodig had en ons beloonde met nuttige grondstoffen.',
            9 => 'De expeditie vond een radioactieve planetoïde vol winbare mineraalafzettingen.',
        ],
    ],
    'expedition_gain_dark_matter' => [
        'from' => 'Vlootcommando',
        'subject' => 'Expeditieresultaat',
        'body' => [
            1 => 'De expeditie volgde vreemde signalen naar een asteroïde met een hoeveelheid Donkere Materie.',
            2 => 'Je expeditie is erin geslaagd Donkere Materie op te vangen en op te slaan.',
            3 => 'We ontmoetten een vreemd wezen dat ons een container met Donkere Materie overhandigde.',
            4 => 'Tussen de wrakstukken van een buitenaards schip vonden we een container met Donkere Materie!',
            5 => 'Een wezen van pure energie bezocht de vloot en materialiseerde een container Donkere Materie.',
            6 => 'De expeditie heeft een spookschip geborgen dat een lading Donkere Materie vervoerde.',
            7 => 'De bemanning slaagde erin Donkere Materie te winnen uit een stervende ster.',
            8 => 'Een verlaten ruimtestation bevatte nog voorraden Donkere Materie in de reactoren.',
            9 => 'De expeditie meldt een spectaculaire ophoping van Donkere Materie in de scheepsschilden.',
            10 => 'Een spontane hyperruimtedeformatie stelde de expeditie in staat veel Donkere Materie te oogsten!',
        ],
    ],
    'expedition_gain_ships' => [
        'from' => 'Vlootcommando',
        'subject' => 'Expeditieresultaat',
        'body' => [
            1 => 'Onze expeditie vond een verlaten planeet met ronddrijvende schepen. Technici hebben er enkele geactiveerd.',
            2 => 'We ontdekten een verlaten piratenbasis met nog bruikbare schepen in de hangars.',
            3 => 'De expeditie stuitte op een eeuwenoude scheepswerf en heeft verschillende schepen gerepareerd.',
            4 => 'We vonden resten van een eerdere expeditie en technici herstelden enkele schepen.',
            5 => 'Een oude geautomatiseerde scheepswerf bevatte nog intacte schepen die konden worden meegenomen.',
            6 => 'De expeditie ontdekte een stuurloze vloot en integreerde de overlevende schepen.',
            7 => 'Op een intact ruimtestation werden vaartuigen gevonden die zich bij onze vloot voegden.',
            8 => 'We vonden een enorm scheepskerkhof en technici wisten meerdere schepen weer werkend te krijgen.',
        ],
    ],
    'expedition_gain_item' => [
        'from' => 'Vlootcommando',
        'subject' => 'Expeditieresultaat',
        'body' => [
            1 => 'Een vluchtende vloot liet een waardevol item achter dat veilig in je inventaris is geplaatst.',
        ],
    ],
    'expedition_failed_and_speedup' => [
        'from' => 'Vlootcommando',
        'subject' => 'Expeditieresultaat',
        'body' => [
            1 => 'De expeditie vond niets, maar zonnewind versnelde de terugreis. De vloot keert vervroegd terug.',
            2 => 'De commandant gebruikte een wormgat om de terugreis te verkorten. De vloot arriveert eerder.',
            3 => 'Een energieterugkoppeling in de motoren versnelde de terugreis aanzienlijk.',
        ],
    ],
    'expedition_failed_and_delay' => [
        'from' => 'Vlootcommando',
        'subject' => 'Expeditieresultaat',
        'body' => [
            1 => 'De vloot werd getroffen door een deeltjesstorm die de systemen overbelastte. De terugreis loopt forse vertraging op.',
            2 => 'Een navigatiefout zorgde voor een omweg. De terugkeer zal aanzienlijk langer duren.',
            3 => 'Zonnewind van een rode reus verstoorde de hypersprong. De vloot keert later terug.',
        ],
    ],
    'expedition_battle' => [
        'from' => 'Vlootcommando',
        'subject' => 'Expeditieresultaat',
        'body' => [
            1 => 'Vijandige inboorlingen op primitieve schepen openden het vuur op onze expeditie.',
            2 => 'De expeditie werd gedwongen een confrontatie aan te gaan met ruimtecorsairs.',
            3 => 'We onderschepten vijandige signalen en werden kort daarna aangevallen.',
            4 => 'Onze expeditievloot werd aangevallen door ongeïdentificeerde schepen!',
            5 => 'Wanhopige ruimtepiraten probeerden onze schepen te enteren.',
            6 => 'Onbekende oorlogsschepen vielen de expeditie zonder waarschuwing aan!',
            7 => 'De expeditie had een vijandig eerste contact met een oorlogszuchtig buitenaards ras.',
        ],
    ],
    'expedition_battle_pirates' => [
        'from' => 'Vlootcommando',
        'subject' => 'Expeditieresultaat',
        'body' => [
            1 => 'Ruimtepiraten vielen de expeditie aan met zwaarbewapende schepen!',
            2 => 'We moesten een aanval van een bende plunderaars afslaan.',
            3 => 'De expeditievloot liep in een hinderlaag van piraten!',
            4 => 'Piraten probeerden onze vrachtschepen te kapen!',
            5 => 'Er ontstond een vuurgevecht met zwaarbewapende plunderaars.',
            6 => 'Gewetenloze piraten hebben onze expeditie in de val gelokt!',
            7 => 'Een piratenvloot eiste onze overgave en het gevecht barstte los.',
        ],
    ],
    'expedition_battle_aliens' => [
        'from' => 'Vlootcommando',
        'subject' => 'Expeditieresultaat',
        'body' => [
            1 => 'Een buitenaardse patrouille onderschepte onze vloot en opende direct het vuur!',
            2 => 'Vijandige buitenaardse vaartuigen vielen onze expeditie aan.',
            3 => 'De expeditie had een dramatisch eerste contact met een oorlogszuchtig ras.',
            4 => 'Onbekende buitenaardse schepen vielen aan met vreemde energiewapens!',
            5 => 'Een buitenaardse vloot verscheen uit de hyperruimte en viel direct aan!',
            6 => 'Een geavanceerde buitenaardse soort weigerde elk vreedzaam contact en viel aan.',
            7 => 'Sensoren detecteerden vreemde energieladingen vlak voor de buitenaardse aanval!',
        ],
    ],
    'expedition_loss_of_fleet' => [
        'from' => 'Vlootcommando',
        'subject' => 'Expeditieresultaat',
        'body' => [
            1 => 'Een zwart gat heeft de hele expeditievloot opgezogen. Geen overlevenden.',
        ],
    ],
    'expedition_merchant_found' => [
        'from' => 'Vlootcommando',
        'subject' => 'Expeditieresultaat',
        'body' => [
            1 => 'De expeditie ontmoette een intergalactische handelaar die bereid is zaken te doen!',
            2 => 'Een eenzame handelaar stemde ermee in goederen te ruilen en staat nu tot je beschikking.',
            3 => 'We hebben handelscontact gelegd met een rondreizende ruimtehandelaar.',
        ],
    ],
    'buddy_request_received' => [
        'from' => 'Systeem',
        'subject' => 'Vriendschapsverzoek ontvangen',
        'body' => 'Speler :sender heeft je een vriendschapsverzoek gestuurd.',
    ],
    'buddy_request_accepted' => [
        'from' => 'Systeem',
        'subject' => 'Vriendschapsverzoek geaccepteerd',
        'body' => 'Speler :sender heeft je vriendschapsverzoek geaccepteerd!',
    ],
    'buddy_removed' => [
        'from' => 'Systeem',
        'subject' => 'Vriend verwijderd',
        'body' => 'Speler :sender staat niet langer in je vriendenlijst.',
    ],
    'missile_attack_report' => [
        'from' => 'Vlootcommando',
        'subject' => 'Raketaanval op :target',
        'body' => 'Je interplanetaire raketten hebben de doelplaneet :target getroffen!',
    ],
    'missile_defense_report' => [
        'from' => 'Vlootcommando',
        'subject' => 'Raketaanval ontvangen op :target',
        'body' => 'Je planeet :target is aangevallen door interplanetaire raketten!',
    ],
    'alliance_broadcast' => [
        'from' => ':sender_name',
        'subject' => 'Alliantiebericht [:alliance_tag]',
        'body' => ':message',
    ],
    'alliance_application_received' => [
        'from' => 'Alliantiesysteem',
        'subject' => 'Nieuwe alliantiesollicitatie',
        'body' => 'Speler :applicant heeft een sollicitatie ingediend om lid te worden van je alliantie.',
    ],
    'planet_relocation_success' => [
        'from' => 'Vlootcommando',
        'subject' => 'Planeetverplaatsing voltooid',
        'body' => 'Je planeet [:coordinates] is succesvol verplaatst naar de nieuwe coördinaten [:new_coordinates].',
    ],
    'fleet_union_invite' => [
        'from' => 'Vlootcommando',
        'subject' => 'Uitnodiging voor vlootaanval (ACS)',
        'body' => 'Je bent door speler :sender uitgenodigd om deel te nemen aan een gezamenlijke aanvalsunie (ACS) naar coördinaten :coordinates.',
    ],
    'Shipyard is being upgraded.' => 'Scheepswerf wordt geüpgraded.',
    'Nanite Factory is being upgraded.' => 'Nanotietenfabriek wordt geüpgraded.',
    'moon_destruction_success' => [
        'from' => 'Vlootcommando',
        'subject' => 'Maan :moon_name [:moon_coords] is vernietigd!',
        'body' => 'Met een vernietigingskans van :destruction_chance en een verlieskans van de Ster des Doods van :loss_chance heeft je vloot met succes de maan :moon_name op :moon_coords vernietigd.',
    ],
    'moon_destruction_failure' => [
        'from' => 'Vlootcommando',
        'subject' => 'Maanvernietiging op :moon_coords mislukt',
        'body' => 'Met een vernietigingskans van :destruction_chance en een verlieskans van de Ster des Doods van :loss_chance is het je vloot niet gelukt om de maan :moon_name op :moon_coords te vernietigen. De vloot keert terug.',
    ],
    'moon_destruction_catastrophic' => [
        'from' => 'Vlootcommando',
        'subject' => 'Catastrofaal verlies tijdens maanvernietiging op :moon_coords',
        'body' => 'Met een vernietigingskans van :destruction_chance en een verlieskans van de Ster des Doods van :loss_chance is het je vloot niet gelukt om de maan :moon_name op :moon_coords te vernietigen. Bovendien zijn alle Sterren des Doods verloren gegaan bij de poging. Er is geen puinveld.',
    ],
    'moon_destruction_both_destroyed' => [
        'from' => 'Vlootcommando',
        'subject' => 'Dubbele vernietiging: de maan :moon_name [:moon_coords] en je vloot zijn vernietigd!',
        'body' => 'De vloot heeft de maan van de planeet :moon_name [:moon_coords] bereikt. De Sterren des Doods vuren hun gravitonkanon af. De maan wordt vernietigd, maar de terugslag vernietigt ook je vloot!',
    ],
    'moon_destruction_mission_failed' => [
        'from' => 'Vlootcommando',
        'subject' => 'Maanvernietigingsmissie mislukt op :coordinates',
        'body' => 'Je vloot arriveerde op :coordinates maar er werd geen maan gevonden op de doellocatie. De vloot keert terug.',
    ],
    'moon_destruction_repelled' => [
        'from' => 'Ruimtebewaking',
        'subject' => 'Vernietigingspoging op maan :moon_name [:moon_coords] afgeslagen',
        'body' => ':attacker_name viel je maan :moon_name op :moon_coords aan met een vernietigingskans van :destruction_chance en een verlieskans van de Ster des Doods van :loss_chance. Je maan heeft de aanval overleefd!',
    ],
    'moon_destroyed' => [
        'from' => 'Ruimtebewaking',
        'subject' => 'Maan :moon_name [:moon_coords] is vernietigd!',
        'body' => 'Je maan :moon_name op :moon_coords is vernietigd door een Ster des Doods-vloot van :attacker_name!',
    ],
    'wreck_field_repair_completed' => [
        'from' => 'Ruimtedok',
        'subject' => 'Reparatie wrakkenveld voltooid',
        'body' => 'Alle scheepsreparaties in het Ruimtedok op :planet zijn succesvol afgerond.',
    ],
    'lifeform_discovery_artifacts' => [
        'from' => 'Vlootcommando',
        'subject' => 'Ontdekkingsrapport levensvormen [:coordinates]',
        'body' => [
            1 => 'Je verkenners doorzochten de doelplaneet en ontdekten oude ruïnes van een verdwenen beschaving. De teruggevonden artefacten zijn veiliggesteld en beschikbaar gesteld aan je rijk.',
        ],
    ],
    'lifeform_discovery_artifacts_found' => 'Je hebt :amount artefacten gevonden.',
    'lifeform_discovery_species_unlocked' => [
        'from' => 'Vlootcommando',
        'subject' => 'Eerste contact met levensvormen [:coordinates]',
        'body' => [
            1 => 'Je verkenners hebben contact gelegd met vertegenwoordigers van een onbekende soort. De verzamelde informatie stelt je rijk in staat diplomatieke betrekkingen aan te knopen en deze levensvorm op je planeten te vestigen.',
        ],
    ],
    'lifeform_discovery_species_unlocked_gain' => 'Ontdekte soort: :species.',
    'lifeform_discovery_xp_gain' => [
        'from' => 'Vlootcommando',
        'subject' => 'Kolonie van levensvorm ontmoet [:coordinates]',
        'body' => [
            1 => 'Je gezanten kwamen een kolonie van intelligente wezens tegen. Diepgaande culturele en technologische uitwisselingen stellen je specialisten in staat hun levenswijze beter te begrijpen.',
        ],
    ],
    'lifeform_discovery_xp_gain_amount' => '+:xp ervaringspunten verdiend voor :species.',
    'lifeform_discovery_nothing' => [
        'from' => 'Vlootcommando',
        'subject' => 'Ontdekkingsrapport levensvormen [:coordinates]',
        'body' => [
            1 => 'De sonde scande methodisch het oppervlak en de baan van de opgegeven coördinaten, maar kon geen spoor van intelligent leven of technologische relikwieën vinden in deze sector. De missie eindigde zonder resultaat.',
        ],
    ],
    'alliance_diplomacy' => [
        'no_alliance' => 'Je hebt geen alliantie.',
        'official_war_reason' => 'Officiële oorlogsverklaring.',
        'war_declared_success' => 'Oorlog succesvol verklaard!',
        'war_declared_error' => 'Kan geen oorlog verklaren.',
        'ceasefire_requested' => 'Verzoek tot staakt-het-vuren verzonden.',
        'invalid_operation' => 'Ongeldige bewerking.',
        'pact_proposed_success' => 'Pactvoorstel verzonden!',
        'pact_proposed_error' => 'Kan dit pact niet voorstellen.',
        'pact_accepted_success' => 'Pact geaccepteerd!',
        'beacon_deployed_success' => 'Alliantie sprongbaken ingezet!',
    ],
    'alliance_application_accepted' => [
        'from' => 'Alliantie',
        'subject' => 'Aanvraag geaccepteerd',
        'body' => 'Je aanvraag voor de alliantie [:alliance_tag] :alliance_name is geaccepteerd. Welkom bij de alliantie!',
    ],
    'alliance_application_rejected' => [
        'from' => 'Alliantie',
        'subject' => 'Aanvraag afgewezen',
        'body' => 'Je aanvraag voor de alliantie [:alliance_tag] :alliance_name is afgewezen.',
    ],
    'alliance_disbanded' => [
        'from' => 'Alliantie',
        'subject' => 'Alliantie ontbonden',
        'body' => 'De alliantie [:alliance_tag] :alliance_name is ontbonden door de oprichter.',
    ],
    'alliance_member_joined' => [
        'from' => 'Alliantie',
        'subject' => 'Nieuw alliantielid',
        'body' => ':member_name is lid geworden van de alliantie.',
    ],
    'alliance_member_kicked' => [
        'from' => 'Alliantie',
        'subject' => 'Verwijderd uit alliantie',
        'body' => 'Je bent verwijderd uit de alliantie [:alliance_tag] :alliance_name.',
    ],
    'alliance_member_left' => [
        'from' => 'Alliantie',
        'subject' => 'Lid heeft alliantie verlaten',
        'body' => ':member_name heeft de alliantie verlaten.',
    ],
    'alliance_rank_assigned' => [
        'from' => 'Alliantie',
        'subject' => 'Nieuwe rang toegewezen',
        'body' => 'Je hebt de rang gekregen: :rank_name.',
    ],
    'universe_broadcast' => [
        'from' => 'Administratie (:sender_name)',
        'subject' => ':subject',
        'body' => ':message',
    ],
];
