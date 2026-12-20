<?php

namespace Modules\Bots\Services;

use Exception;
use Illuminate\Support\Facades\Log;
use OGame\Enums\AllianceClass;
use OGame\Models\Alliance;
use OGame\Models\AllianceApplication;
use OGame\Models\AllianceMember;
use OGame\Models\AllianceRank;
use OGame\Models\User;
use OGame\Services\AllianceJumpBeaconService;
use OGame\Services\AllianceService;
use OGame\Services\AllianceWarService;
use OGame\Services\PlayerService;
use Throwable;

class BotAllianceService
{
    /**
     * Maximum members allowed per bot alliance to avoid monolithic clustering.
     */
    public const MAX_MEMBERS_PER_ALLIANCE = 6;

    /**
     * Templates for dynamically creating diverse, multi-profile bot alliances.
     *
     * @var array<int, array{tag: string, name: string, description: string}>
     */
    public const ALLIANCE_TEMPLATES = [
        ['tag' => 'NOVA', 'name' => 'Syndicat Stellaire Nova', 'description' => 'Corporation de logistique minière et de défense spatiale.'],
        ['tag' => 'TITAN', 'name' => 'Légion des Titans', 'description' => 'Force d\'assaut combinée et de sécurisation des routes commerciales.'],
        ['tag' => 'NEXUS', 'name' => 'Nexus Scientifique', 'description' => 'Avant-garde technologique, recherche et consortium industriel.'],
        ['tag' => 'APEX', 'name' => 'Coalition Apex', 'description' => 'Alliance polyvalente unissant mineurs, chercheurs et stratèges.'],
        ['tag' => 'ORION', 'name' => 'Fédération d\'Orion', 'description' => 'Pacte de protection mutuelle et d\'expansion économique.'],
        ['tag' => 'VORTEX', 'name' => 'Consortium Vortex', 'description' => 'Organisation de commerce lourd et d\'escadre rapide.'],
        ['tag' => 'AETHER', 'name' => 'Alliance Aether', 'description' => 'Pionniers de la recherche spatiale et de la colonisation.'],
        ['tag' => 'ECLIPSE', 'name' => 'Ordre de l\'Éclipse', 'description' => 'Flotte tactique avancée et gestionnaires de ressources.'],
    ];

    /**
     * Configuration des factions d'alliances par profil de bot.
     *
     * @var array<string, array{tag: string, name: string, description: string}>
     */
    public const FACTION_CONFIG = [
        'MINEUR' => [
            'tag' => 'MINE',
            'name' => 'Cartel Minier Galactique',
            'description' => 'Alliance pacifique des maîtres de l\'extraction et de la logistique minière.',
        ],
        'SCIENTIFIQUE' => [
            'tag' => 'SCI',
            'name' => 'Union Scientifique Stellaire',
            'description' => 'Fédération de recherche technologique et d\'exploration spatiale avancée.',
        ],
        'RAIDEUR' => [
            'tag' => 'RAID',
            'name' => 'Corsaires de l\'Ombre',
            'description' => 'Flotte de combat d\'élite et de frappes chirurgicales.',
        ],
        'EQUILIBRE' => [
            'tag' => 'FED',
            'name' => 'Fédération Spatiale Unie',
            'description' => 'Coalition des mondes unis pour la prospérité et la sécurité commune.',
        ],
    ];

    public function __construct(
        private AllianceService $allianceService,
        private AllianceWarService $allianceWarService,
        private AllianceJumpBeaconService $jumpBeaconService
    ) {
    }

    /**
     * Traite la gestion diplomatique et d'alliance d'un bot.
     *
     * @param PlayerService $player
     * @param string $profile
     * @param (callable(string): void)|null $logger
     * @return void
     */
    public function processBotAlliance(PlayerService $player, string $profile, callable|null $logger = null): void
    {
        try {
            $user = $player->getUser();
            if ($user->id === 0) {
                return;
            }

            // 1. If the bot has no alliance, join or create a balanced alliance
            if ($user->alliance_id === null) {
                $this->joinOrCreateFactionAlliance($player, $profile, $logger);
                return;
            }

            $alliance = Alliance::find((int) $user->alliance_id);
            if ($alliance === null) {
                return;
            }

            // 1b. Retroactively claim the free first alliance class for bot-founded alliances still at NONE
            if (
                $alliance->founder_user_id === $user->id
                && in_array($alliance->alliance_class, [null, AllianceClass::NONE, 0], true)
            ) {
                $chosenClass = self::resolveAllianceClass($alliance->alliance_tag, $profile);
                $alliance->alliance_class = $chosenClass;
                $alliance->save();
                if ($logger) {
                    $logger("   🏛️ [Alliance] Classe d'alliance gratuite choisie pour [{$alliance->alliance_tag}] : {$chosenClass->getName()}.");
                }
            }

            // 2. If the bot is a member or founder, review pending applications
            $this->manageAllianceApplications($player, $alliance, $logger);

            // 3. Handle wars and alliance diplomacy
            $this->manageWarsAndDiplomacy($player, $alliance, $profile, $logger);

            // 4. Deploy jump beacons on key moons/planets
            $this->manageJumpBeacons($player, $alliance, $logger);
        } catch (Throwable $e) {
            $this->logJson('BOT_ALLIANCE_ERROR', [
                'bot_id' => $player->getId(),
                'profile' => $profile,
            ], $e);
        }
    }

    /**
     * Finds a balanced alliance to join or creates a new one.
     * Bots form mixed-profile coalitions rather than grouping strictly by identical faction.
     *
     * @param PlayerService $player
     * @param string $profile
     * @param (callable(string): void)|null $logger
     * @return void
     */
    private function joinOrCreateFactionAlliance(PlayerService $player, string $profile, callable|null $logger = null): void
    {
        // Check if this player already has a pending application
        $hasAnyPending = AllianceApplication::where('user_id', $player->getId())
            ->where('status', AllianceApplication::STATUS_PENDING)
            ->exists();

        if ($hasAnyPending) {
            return;
        }

        $faction = self::FACTION_CONFIG[$profile] ?? self::FACTION_CONFIG['EQUILIBRE'];
        $factionAlliance = Alliance::where('alliance_tag', $faction['tag'])
            ->whereIn('founder_user_id', User::where('is_bot', true)->select('id'))
            ->with('members.user')
            ->first();

        // 1. If the reference alliance for this faction does not exist yet, create it
        if ($factionAlliance === null) {
            $this->createAllianceFromTemplate($player, $faction, $profile, $logger);
            return;
        }

        // 2. If the faction alliance has room and < 2 members with this profile, apply first
        $factionSameProfileCount = 0;
        foreach ($factionAlliance->members as $member) {
            if ($member->user && ($member->user->bot_profile ?? 'EQUILIBRE') === $profile) {
                $factionSameProfileCount++;
            }
        }

        if ($factionAlliance->is_open && $factionAlliance->members->count() < self::MAX_MEMBERS_PER_ALLIANCE && $factionSameProfileCount < 2) {
            try {
                $this->allianceService->applyToAlliance(
                    userId: $player->getId(),
                    allianceId: $factionAlliance->id,
                    message: "Candidature du bot {$player->getUsername()} (Spécialité : {$profile}) à l'alliance [{$factionAlliance->alliance_tag}]."
                );
                if ($logger) {
                    $logger("   🤝 [Alliance] Candidature déposée auprès de [{$factionAlliance->alliance_tag}] {$factionAlliance->alliance_name} (Membres : {$factionAlliance->members->count()}/" . self::MAX_MEMBERS_PER_ALLIANCE . ")");
                }
                return;
            } catch (Exception $e) {
                $this->logJson('BOT_ALLIANCE_APPLY_FAILED', ['alliance_tag' => $factionAlliance->alliance_tag], $e);
            }
        }

        // 3. Otherwise (faction alliance full or profile-capped), find an open bot-founded alliance
        $candidates = Alliance::where('is_open', true)
            ->whereIn('founder_user_id', User::where('is_bot', true)->select('id'))
            ->withCount('members')
            ->having('members_count', '<', self::MAX_MEMBERS_PER_ALLIANCE)
            ->with(['members.user'])
            ->get();

        // Filter and sort to encourage mixed rosters: max 2 members per profile per alliance
        $eligible = $candidates->filter(function (Alliance $alliance) use ($profile) {
            $sameProfileCount = 0;
            foreach ($alliance->members as $member) {
                if ($member->user && ($member->user->bot_profile ?? 'EQUILIBRE') === $profile) {
                    $sameProfileCount++;
                }
            }
            return $sameProfileCount < 2;
        });

        if ($eligible->isNotEmpty()) {
            $sorted = $eligible->sortBy(function (Alliance $alliance) use ($profile) {
                $sameProfileCount = 0;
                foreach ($alliance->members as $member) {
                    if ($member->user && ($member->user->bot_profile ?? 'EQUILIBRE') === $profile) {
                        $sameProfileCount++;
                    }
                }
                return ($sameProfileCount * 10) + $alliance->members_count;
            });

            /** @var Alliance $bestAlliance */
            $bestAlliance = $sorted->first();

            try {
                $this->allianceService->applyToAlliance(
                    userId: $player->getId(),
                    allianceId: $bestAlliance->id,
                    message: "Candidature du bot {$player->getUsername()} (Spécialité : {$profile}) à l'alliance [{$bestAlliance->alliance_tag}]."
                );
                if ($logger) {
                    $logger("   🤝 [Alliance] Candidature déposée auprès de [{$bestAlliance->alliance_tag}] {$bestAlliance->alliance_name} (Membres : {$bestAlliance->members_count}/" . self::MAX_MEMBERS_PER_ALLIANCE . ")");
                }
                return;
            } catch (Exception $e) {
                $this->logJson('BOT_ALLIANCE_APPLY_FAILED', ['alliance_tag' => $bestAlliance->alliance_tag], $e);
            }
        }

        // 4. If no open alliance has space or profile capacity, create a new alliance
        $chosenTemplate = null;
        foreach (self::ALLIANCE_TEMPLATES as $tpl) {
            if (!Alliance::where('alliance_tag', $tpl['tag'])->exists()) {
                $chosenTemplate = $tpl;
                break;
            }
        }

        if ($chosenTemplate === null) {
            $baseTpl = self::ALLIANCE_TEMPLATES[array_rand(self::ALLIANCE_TEMPLATES)];
            $suffix = Alliance::where('alliance_tag', 'LIKE', $baseTpl['tag'] . '%')->count() + 1;
            $chosenTemplate = [
                'tag' => $baseTpl['tag'] . $suffix,
                'name' => "{$baseTpl['name']} #{$suffix}",
                'description' => $baseTpl['description'],
            ];
        }

        $this->createAllianceFromTemplate($player, $chosenTemplate, $profile, $logger);
    }

    /**
     * Founds a new alliance from a preset template.
     *
     * @param PlayerService $player
     * @param array{tag: string, name: string, description: string} $template
     * @param string $profile
     * @param (callable(string): void)|null $logger
     * @return void
     */
    private function createAllianceFromTemplate(PlayerService $player, array $template, string $profile, callable|null $logger = null): void
    {
        try {
            $alliance = $this->allianceService->createAlliance(
                userId: $player->getId(),
                tag: $template['tag'],
                name: $template['name']
            );

            $alliance->external_text = $template['description'];
            $alliance->is_open = true;
            $chosenClass = self::resolveAllianceClass($template['tag'], $profile);
            $alliance->alliance_class = $chosenClass;
            $alliance->save();

            $player->getUser()->alliance_id = $alliance->id;

            if ($logger) {
                $logger("   👑 [Alliance] Fondation de [{$template['tag']}] {$template['name']} ({$chosenClass->getName()}) par {$player->getUsername()} (Spécialité : {$profile}) !");
            }
        } catch (Exception $e) {
            $this->logJson('BOT_ALLIANCE_CREATE_FAILED', ['alliance_tag' => $template['tag']], $e);
        }
    }

    /**
     * Evaluates and accepts incoming alliance applications.
     *
     * @param PlayerService $player
     * @param Alliance $alliance
     * @param (callable(string): void)|null $logger
     * @return void
     */
    private function manageAllianceApplications(PlayerService $player, Alliance $alliance, callable|null $logger = null): void
    {
        $allianceId = $alliance->id;
        $member = $this->allianceService->getAllianceMember($allianceId, $player->getId());
        if (!$member || !$member->hasPermission(AllianceRank::PERMISSION_EDIT_APPLICATIONS)) {
            return;
        }

        $pendingApplications = $this->allianceService->getPendingApplications($allianceId);
        $currentMemberCount = AllianceMember::where('alliance_id', $allianceId)->count();

        foreach ($pendingApplications as $application) {
            try {
                $applicant = User::find($application->user_id);
                if ($applicant === null || $applicant->alliance_id !== null) {
                    $this->allianceService->rejectApplication($application->id, $player->getId());
                    continue;
                }

                if ($currentMemberCount >= self::MAX_MEMBERS_PER_ALLIANCE) {
                    if ($alliance->is_open) {
                        $alliance->is_open = false;
                        $alliance->save();
                    }
                    $this->allianceService->rejectApplication($application->id, $player->getId());
                    continue;
                }

                $this->allianceService->acceptApplication($application->id, $player->getId());
                $currentMemberCount++;

                if ($currentMemberCount >= self::MAX_MEMBERS_PER_ALLIANCE) {
                    $alliance->is_open = false;
                    $alliance->save();
                }

                if ($logger) {
                    $logger("   ✅ [Alliance] Candidature de {$applicant->username} acceptée dans l'alliance ({$currentMemberCount}/" . self::MAX_MEMBERS_PER_ALLIANCE . ").");
                }
            } catch (Exception $e) {
                $this->logJson('BOT_APPLICATION_ACCEPT_FAILED', ['application_id' => $application->id], $e);
            }
        }
    }

    /**
     * Manages war declarations and ceasefire proposals for bots.
     */
    private function manageWarsAndDiplomacy(PlayerService $player, Alliance $alliance, string $profile, callable|null $logger = null): void
    {
        $allianceId = $alliance->id;
        $activeWars = $this->allianceWarService->getActiveWarsForAlliance($allianceId);

        // Request ceasefire if at war and suffering massive loss imbalance (> 5x)
        foreach ($activeWars as $war) {
            $isAttacker = $war->attacker_alliance_id === $allianceId;
            $myDamage = $isAttacker ? $war->attacker_damage_points : $war->defender_damage_points;
            $enemyDamage = $isAttacker ? $war->defender_damage_points : $war->attacker_damage_points;

            if ($war->status === 'active' && $enemyDamage > ($myDamage * 5 + 500000)) {
                $this->allianceWarService->requestCeasefire($war, $alliance);
                if ($logger) {
                    $logger("   🏳️ [Guerre] L'alliance [{$alliance->alliance_tag}] demande un cessez-le-feu (pertes élevées).");
                }
            } elseif (
                ($isAttacker && $war->status === 'ceasefire_requested_by_defender') ||
                (!$isAttacker && $war->status === 'ceasefire_requested_by_attacker')
            ) {
                $this->allianceWarService->requestCeasefire($war, $alliance);
                if ($logger) {
                    $logger("   🤝 [Guerre] L'alliance [{$alliance->alliance_tag}] accepte le traité de paix.");
                }
            }
        }

        // For raider alliances: declare war on a rival alliance if no war is currently active
        if ($profile === 'RAIDEUR' && $activeWars->isEmpty() && $alliance->founder_user_id === $player->getId()) {
            $rivalAlliance = Alliance::where('id', '!=', $allianceId)->inRandomOrder()->first();
            if ($rivalAlliance !== null) {
                $this->allianceWarService->declareWar($alliance, $rivalAlliance, 'Déclaration de raid stratégique et de domination galactique.');
                if ($logger) {
                    $logger("   ⚔️ [Guerre] L'alliance [{$alliance->alliance_tag}] a déclaré la guerre à [{$rivalAlliance->alliance_tag}] !");
                }
            }
        }
    }

    /**
     * Deploys and maintains alliance jump beacons on bot planets/moons.
     */
    private function manageJumpBeacons(PlayerService $player, Alliance $alliance, callable|null $logger = null): void
    {
        $planets = $player->planets->all();
        foreach ($planets as $planet) {
            if ($planet->getPlanetCoordinates()->system % 10 !== 0) {
                continue;
            }

            // Deploy a jump beacon if none exists on this planet
            $existingBeacon = $this->jumpBeaconService->getBeaconForPlanet($planet->getPlanetId());
            if ($existingBeacon === null) {
                $this->jumpBeaconService->deployBeacon($planet, $alliance, 1);
                if ($logger) {
                    $logger("   🛰️ [Balise] Balise de saut d'alliance déployée en [{$planet->getPlanetCoordinates()->asString()}].");
                }
            }
        }
    }

    /**
     * Resolve the default free alliance class for a bot-founded alliance by faction tag then founder profile.
     */
    public static function resolveAllianceClass(string $allianceTag, string $founderProfile): AllianceClass
    {
        return match (strtoupper($allianceTag)) {
            'RAID' => AllianceClass::WARRIOR,
            'MINE', 'FED' => AllianceClass::TRADER,
            'SCI' => AllianceClass::RESEARCHER,
            default => self::resolveAllianceClassForProfile($founderProfile),
        };
    }

    /**
     * Map a bot archetype profile to its matching OGame alliance class.
     */
    public static function resolveAllianceClassForProfile(string $profile): AllianceClass
    {
        return match (strtoupper($profile)) {
            BotTurnService::PROFILE_RAIDER => AllianceClass::WARRIOR,
            BotTurnService::PROFILE_MINER => AllianceClass::TRADER,
            BotTurnService::PROFILE_SCIENTIST => AllianceClass::RESEARCHER,
            default => AllianceClass::TRADER,
        };
    }

    /**
     * @param string $eventType
     * @param array<string, mixed> $data
     * @param Throwable|null $exception
     * @return void
     */
    private function logJson(string $eventType, array $data, Throwable|null $exception = null): void
    {
        $logEntry = array_merge([
            'timestamp' => now()->format('Y-m-d H:i:s'),
            'event' => $eventType,
        ], $data);

        if ($exception !== null) {
            $logEntry['exception'] = [
                'class' => get_class($exception),
                'message' => $exception->getMessage(),
            ];
        }

        $json = json_encode($logEntry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            Log::channel('bots')->info($json);
        }
    }
}
