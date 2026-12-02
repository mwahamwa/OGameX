<?php

namespace OGame\Factories;

use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Support\Facades\Log;
use OGame\GameMessages\Abstracts\GameMessage;
use OGame\GameMessages\AcsDefendArrivalHost;
use OGame\GameMessages\AcsDefendArrivalSender;
use OGame\GameMessages\AllianceApplicationAccepted;
use OGame\GameMessages\AllianceApplicationReceived;
use OGame\GameMessages\AllianceApplicationRejected;
use OGame\GameMessages\AllianceBroadcast;
use OGame\GameMessages\AllianceDisbanded;
use OGame\GameMessages\AllianceMemberJoined;
use OGame\GameMessages\AllianceMemberKicked;
use OGame\GameMessages\AllianceMemberLeft;
use OGame\GameMessages\AllianceRankAssigned;
use OGame\GameMessages\BattleReport;
use OGame\GameMessages\BuddyRemoved;
use OGame\GameMessages\BuddyRequestAccepted;
use OGame\GameMessages\BuddyRequestReceived;
use OGame\GameMessages\ColonyEstablished;
use OGame\GameMessages\ColonyEstablishFailAstrophysics;
use OGame\GameMessages\DebrisFieldHarvest;
use OGame\GameMessages\DefenderEspionageDetected;
use OGame\GameMessages\EspionageReport;
use OGame\GameMessages\ExpeditionBattle;
use OGame\GameMessages\ExpeditionBattleAliens;
use OGame\GameMessages\ExpeditionBattlePirates;
use OGame\GameMessages\ExpeditionFailed;
use OGame\GameMessages\ExpeditionFailedAndDelay;
use OGame\GameMessages\ExpeditionFailedAndSpeedup;
use OGame\GameMessages\ExpeditionGainDarkMatter;
use OGame\GameMessages\ExpeditionGainItem;
use OGame\GameMessages\ExpeditionGainResources;
use OGame\GameMessages\ExpeditionGainShips;
use OGame\GameMessages\ExpeditionLossOfFleet;
use OGame\GameMessages\ExpeditionMerchantFound;
use OGame\GameMessages\FleetDeployment;
use OGame\GameMessages\FleetDeploymentWithResources;
use OGame\GameMessages\FleetLostContact;
use OGame\GameMessages\FleetUnionInvite;
use OGame\GameMessages\LifeformDiscoveryArtifacts;
use OGame\GameMessages\LifeformDiscoveryNothing;
use OGame\GameMessages\LifeformDiscoverySpeciesUnlocked;
use OGame\GameMessages\LifeformDiscoveryXpGain;
use OGame\GameMessages\MissileAttackReport;
use OGame\GameMessages\MissileDefenseReport;
use OGame\GameMessages\MoonDestroyed;
use OGame\GameMessages\MoonDestructionBothDestroyed;
use OGame\GameMessages\MoonDestructionCatastrophic;
use OGame\GameMessages\MoonDestructionFailure;
use OGame\GameMessages\MoonDestructionMissionFailed;
use OGame\GameMessages\MoonDestructionRepelled;
use OGame\GameMessages\MoonDestructionSuccess;
use OGame\GameMessages\PlanetRelocationSuccess;
use OGame\GameMessages\ReturnOfFleet;
use OGame\GameMessages\ReturnOfFleetWithResources;
use OGame\GameMessages\TransportArrived;
use OGame\GameMessages\TransportReceived;
use OGame\GameMessages\UniverseBroadcast;
use OGame\GameMessages\WelcomeMessage;
use OGame\GameMessages\WreckFieldRepairCompleted;
use OGame\Models\Message;
use RuntimeException;

class GameMessageFactory
{
    /**
     * Array of all game message classes. The key is the message key, the value is the class name.
     * This is used to create a new instance of a game message based on a message model.
     *
     * When adding a new game message class, make sure to add it here.
     *
     * @var array<string, class-string<GameMessage>>
     */
    private static array $gameMessageClasses = [
        'welcome_message' => WelcomeMessage::class,
        'return_of_fleet_with_resources' => ReturnOfFleetWithResources::class,
        'return_of_fleet' => ReturnOfFleet::class,
        'transport_arrived' => TransportArrived::class,
        'transport_received' => TransportReceived::class,
        'colony_established' => ColonyEstablished::class,
        'colony_establish_fail_astrophysics' => ColonyEstablishFailAstrophysics::class,
        'fleet_deployment' => FleetDeployment::class,
        'fleet_deployment_with_resources' => FleetDeploymentWithResources::class,
        'acs_defend_arrival_sender' => AcsDefendArrivalSender::class,
        'acs_defend_arrival_host' => AcsDefendArrivalHost::class,
        'espionage_report' => EspionageReport::class,
        'espionage_detected' => DefenderEspionageDetected::class,
        'battle_report' => BattleReport::class,
        'fleet_lost_contact' => FleetLostContact::class,
        'debris_field_harvest' => DebrisFieldHarvest::class,

        'expedition_battle' => ExpeditionBattle::class,
        'expedition_battle_pirates' => ExpeditionBattlePirates::class,
        'expedition_battle_aliens' => ExpeditionBattleAliens::class,
        'expedition_gain_dark_matter' => ExpeditionGainDarkMatter::class,
        'expedition_failed' => ExpeditionFailed::class,
        'expedition_failed_and_delay' => ExpeditionFailedAndDelay::class,
        'expedition_loss_of_fleet' => ExpeditionLossOfFleet::class,
        'expedition_failed_and_speedup' => ExpeditionFailedAndSpeedup::class,
        'expedition_gain_item' => ExpeditionGainItem::class,
        'expedition_gain_resources' => ExpeditionGainResources::class,
        'expedition_gain_ships' => ExpeditionGainShips::class,
        'expedition_merchant_found' => ExpeditionMerchantFound::class,

        // Lifeform discovery messages
        'lifeform_discovery_artifacts' => LifeformDiscoveryArtifacts::class,
        'lifeform_discovery_species_unlocked' => LifeformDiscoverySpeciesUnlocked::class,
        'lifeform_discovery_xp_gain' => LifeformDiscoveryXpGain::class,
        'lifeform_discovery_nothing' => LifeformDiscoveryNothing::class,

        // Buddy system messages
        'buddy_request_received' => BuddyRequestReceived::class,
        'buddy_request_accepted' => BuddyRequestAccepted::class,
        'buddy_removed' => BuddyRemoved::class,

        // Missile attack messages
        'missile_attack_report' => MissileAttackReport::class,
        'missile_defense_report' => MissileDefenseReport::class,

        // Alliance messages
        'alliance_broadcast' => AllianceBroadcast::class,
        'alliance_application_received' => AllianceApplicationReceived::class,
        'alliance_application_accepted' => AllianceApplicationAccepted::class,
        'alliance_application_rejected' => AllianceApplicationRejected::class,
        'alliance_disbanded' => AllianceDisbanded::class,
        'alliance_member_joined' => AllianceMemberJoined::class,
        'alliance_member_kicked' => AllianceMemberKicked::class,
        'alliance_member_left' => AllianceMemberLeft::class,
        'alliance_rank_assigned' => AllianceRankAssigned::class,

        // Fleet union messages
        'fleet_union_invite' => FleetUnionInvite::class,

        // Planet relocation messages
        'planet_relocation_success' => PlanetRelocationSuccess::class,

        // Moon destruction messages
        'moon_destruction_success' => MoonDestructionSuccess::class,
        'moon_destruction_failure' => MoonDestructionFailure::class,
        'moon_destruction_catastrophic' => MoonDestructionCatastrophic::class,
        'moon_destruction_both_destroyed' => MoonDestructionBothDestroyed::class,
        'moon_destroyed' => MoonDestroyed::class,
        'moon_destruction_mission_failed' => MoonDestructionMissionFailed::class,
        'moon_destruction_repelled' => MoonDestructionRepelled::class,

        // Wreck field messages
        'wreck_field_repair_completed' => WreckFieldRepairCompleted::class,
        // Universe administration broadcasts
        'universe_broadcast' => UniverseBroadcast::class,
    ];

    /**
     * @return array<GameMessage>
     */
    public static function getAllGameMessages(): array
    {
        $gameMessages = [];
        foreach (self::$gameMessageClasses as $id => $class) {
            try {
                // Create a new instance of the game message class and pass a new (empty) Message object to it.
                $gameMessages[$id] = resolve($class, ['message' => new Message()]);
            } catch (BindingResolutionException $e) {
                throw new RuntimeException('Game message not found: ' . $class);
            }
        }
        return $gameMessages;
    }

    /**
     * Create a game message instance based on a message model.
     *
     * @param Message $message
     * @return GameMessage
     */
    public static function createGameMessage(Message $message): GameMessage
    {
        $class = self::$gameMessageClasses[$message->key] ?? null;
        if ($class === null) {
            Log::warning('Unregistered game message key encountered: ' . $message->key, ['message_id' => $message->id]);
            $class = WelcomeMessage::class;
        }

        try {
            return resolve($class, ['message' => $message]);
        } catch (BindingResolutionException $e) {
            throw new RuntimeException('Game message not found: ' . $message->key);
        }
    }

    /**
     * Cache of message keys grouped by tab and subtab.
     *
     * @var array<string, array<string, array<int, string>>>|null
     */
    private static array|null $tabKeysCache = null;

    /**
     * Get all class keys that have a certain tab and optionally subtab. This is for knowing which messages to display
     * in the game messages page in what tab/subtab.
     *
     * @param string $tab
     * @param string|null $subtab
     * @return array<int, string>
     */
    public static function GetGameMessageKeysByTab(string $tab, string|null $subtab = null): array
    {
        if (self::$tabKeysCache === null) {
            self::$tabKeysCache = [];
            foreach (self::$gameMessageClasses as $id => $className) {
                try {
                    $gameMessage = resolve($className);
                    $msgTab = $gameMessage->getTab();
                    $msgSubtab = $gameMessage->getSubtab();

                    self::$tabKeysCache[$msgTab]['__all__'][] = $id;
                    self::$tabKeysCache[$msgTab][$msgSubtab][] = $id;
                } catch (BindingResolutionException $e) {
                    throw new RuntimeException('Game message not found: ' . $className);
                }
            }
        }

        $subtabKey = $subtab ?? '__all__';

        return self::$tabKeysCache[$tab][$subtabKey] ?? [];
    }
}
