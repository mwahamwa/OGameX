<?php

namespace OGame\Services;

use Exception;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use OGame\Enums\AllianceClass;
use OGame\GameObjects\Models\Calculations\CalculationType;
use OGame\GameObjects\Models\Enums\GameObjectType;
use OGame\Models\Alliance;
use OGame\Models\BuildingQueue;
use OGame\Models\FleetMission;
use OGame\Models\Highscore;
use OGame\Models\Message;
use OGame\Models\Planet;
use OGame\Models\ResearchQueue;
use OGame\Models\Resources;
use OGame\Models\UnitQueue;
use OGame\Models\User;
use OGame\Models\UserTech;
use RuntimeException;
use Throwable;

/**
 * Class PlayerService.
 *
 * Player object.
 *
 * @package OGame\Services
 */
class PlayerService
{
    /**
     * The planet list object for this player.
     *
     * @var PlanetListService
     */
    public PlanetListService $planets;

    /**
     * The user object from the model of this player.
     *
     * @var User
     */
    private User $user;

    /**
     * The user tech object from the model of this player.
     *
     * @var UserTech
     */
    private UserTech $user_tech;

    /** @var array<int, int> */
    private static array $fleetSlotsInUseCache = [];

    /** @var array<int, int> */
    private static array $expeditionSlotsInUseCache = [];

    public static function clearFleetSlotCache(int|null $userId = null): void
    {
        if ($userId === null) {
            self::$fleetSlotsInUseCache = [];
            self::$expeditionSlotsInUseCache = [];
            return;
        }
        unset(self::$fleetSlotsInUseCache[$userId], self::$expeditionSlotsInUseCache[$userId]);
    }

    /**
     * Private local cached general score for this player.
     *
     * @var int|null
     */
    private int|null $cachedGeneralScore = null;

    /**
     * Player constructor.
     *
     * @param int $player_id
     */
    public function __construct(int $player_id = 0)
    {
        // Load the player object if a positive player ID is given.
        if ($player_id !== 0) {
            $this->load($player_id);
        } else {
            // If no player ID is given then an actual player context will not be available.
            // This is expected for unittests, that's why we create a dummy user object here.
            $this->user = new User();
            $this->user->id = 0;
            $this->planets = resolve(PlanetListService::class, ['player' => $this]);
        }
    }

    /**
     * Checks if this object is equal to another object.
     *
     * @param PlayerService|null $other
     * @return bool
     */
    public function equals(PlayerService|null $other): bool
    {
        return $other !== null && $this->getId() === $other->getId();
    }

    /**
     * Load player object by user ID.
     *
     * @param int $id
     */
    public function load(int $id): void
    {
        // Fetch user from model
        $user = User::with('highscore')->where('id', $id)->first();
        if ($user === null) {
            throw new RuntimeException('User not found.');
        }

        $this->user = $user;

        // Fetch user tech from model
        /** @var UserTech $tech */
        $tech = $this->user->tech()->first();
        if (!$tech) {
            $tech = new UserTech();
            $tech->user_id = $user->id;
            $tech->save();
        }
        $this->setUserTech($tech);

        // Fetch all planets of user
        $planet_list_service = resolve(PlanetListService::class, ['player' => $this]);
        $this->planets = $planet_list_service;
    }

    /**
     * Checks is the supplied password is valid for this user. This method is used as
     * a security measure for critical operations like abandoning a planet.
     *
     * @param string $password
     * @return bool
     */
    public function isPasswordValid(string $password): bool
    {
        return Auth::attempt(['email' => $this->getEmail(), 'password' => $password]);
    }

    /**
     * Set user tech object.
     *
     * @param UserTech $userTech
     * @return void
     */
    public function setUserTech(UserTech $userTech): void
    {
        $this->user_tech = $userTech;
    }

    /**
     * Get current player ID.
     */
    public function getId(): int
    {
        return $this->user->id;
    }

    /**
     * Get the user model instance.
     *
     * @return User
     */
    public function getUser(): User
    {
        return $this->user;
    }

    /**
     * Saves current player object to DB.
     */
    public function save(): void
    {
        $this->user->save();
    }

    /**
     * Checks if the player is an admin.
     *
     * @return bool
     */
    public function isAdmin(): bool
    {
        return $this->user->hasRole('admin');
    }

    /**
     * Checks if the player is currently banned.
     *
     * @return bool
     */
    public function isBanned(): bool
    {
        return $this->user->isBanned();
    }

    /**
     * Checks if the player is inactive.
     *
     * @return bool
     */
    public function isInactive(): bool
    {
        $lastActivity = Date::createFromTimestamp((int)$this->user->time);

        // If the player has not logged in in the last 7 days, then they are considered inactive.
        if ($lastActivity->diffInDays(now()) >= 7) {
            return true;
        }

        return false;
    }

    /**
     * Checks if the player is long inactive.
     *
     * @return bool
     */
    public function isLongInactive(): bool
    {
        $lastActivity = Date::createFromTimestamp((int)$this->user->time);

        // If the player has not logged in in the last 28 days, then they are considered long inactive.
        if ($lastActivity->diffInDays(now()) >= 28) {
            return true;
        }

        return false;
    }

    /**
     * Checks if the player is a newbie compared to another player.
     *
     * Modern OGame newbie protection rules:
     * - Protection is only active if the player has less than 500,000 general points.
     * - Ratio is 1:5 (0-50k points) or 1:10 (50k-500k points).
     * - Protection is lifted if the player is inactive or has outlaw / bandit status.
     *
     * @param PlayerService $comparedTo
     * @return bool
     */
    public function isNewbie(PlayerService $comparedTo): bool
    {
        if ($this->getId() === $comparedTo->getId()) {
            return false;
        }

        $settings = resolve(SettingsService::class);
        if (!$settings->noobProtectionEnabled()) {
            return false;
        }

        // Inactive players cannot enjoy newbie protection.
        if ($this->isInactive()) {
            return false;
        }

        // Outlaws and bandits lose newbie protection.
        if ($this->isOutlaw()) {
            return false;
        }

        $currentPlayerPoints = $this->getCachedGeneralScore();
        $comparedToPoints = $comparedTo->getCachedGeneralScore();

        // Newbie protection completely ceases at or above 500k points (or configured cutoff).
        $cutoff = $settings->noobProtectionPoints();
        if ($currentPlayerPoints >= $cutoff) {
            return false;
        }

        // Player cannot be a newbie to someone with less or equal points.
        if ($comparedToPoints <= $currentPlayerPoints) {
            return false;
        }

        // Determine protection factor: 1:5 under 50k, 1:10 between 50k and 500k.
        $factor = $currentPlayerPoints < 50000
            ? $settings->noobProtectionFactorLow()
            : $settings->noobProtectionFactorHigh();

        if ($factor <= 0) {
            return false;
        }

        return $currentPlayerPoints < ($comparedToPoints / $factor);
    }

    /**
     * Checks if this player is considered strong relative to another player.
     * (i.e. the other player enjoys newbie protection against this player).
     *
     * @param PlayerService $comparedTo
     * @return bool
     */
    public function isStrong(PlayerService $comparedTo): bool
    {
        return $comparedTo->isNewbie($this);
    }

    /**
     * Retrieve the player's highscore row, reusing an eager-loaded relation on User if available.
     */
    private function getHighscoreRecord(): Highscore|null
    {
        if (!$this->user->relationLoaded('highscore')) {
            $this->user->setRelation('highscore', Highscore::where('player_id', $this->getId())->first());
        }

        /** @var Highscore|null $highscore */
        $highscore = $this->user->getRelation('highscore');

        return $highscore;
    }

    /**
     * Get the player's military score from highscore table.
     */
    public function getMilitaryScore(): int
    {
        return $this->getHighscoreRecord()->military ?? 0;
    }

    /**
     * Get the player's military rank from highscore table.
     */
    public function getMilitaryRank(): int
    {
        return $this->getHighscoreRecord()->military_rank ?? 0;
    }

    /**
     * Get the player's honor points.
     */
    public function getHonorPoints(): int
    {
        return $this->user->getHonorPoints();
    }

    /**
     * Add or deduct honor points for this player.
     */
    public function addHonorPoints(int $points): void
    {
        if ($points === 0) {
            return;
        }

        retry(3, function () use ($points): void {
            if ($points > 0) {
                User::where('id', $this->getId())->increment('honor_points', $points);
            } else {
                User::where('id', $this->getId())->decrement('honor_points', abs($points));
            }
        }, 50);

        $this->user->honor_points = $this->getHonorPoints() + $points;
    }

    /**
     * Check if this player is an outlaw / bandit.
     */
    public function isOutlaw(): bool
    {
        return $this->user->isOutlaw();
    }

    /**
     * Check if this player is an honorable target compared to another player (attacker).
     */
    public function isHonorableTarget(PlayerService $comparedTo): bool
    {
        return app(HonorPointsService::class)->isHonorableCombat($comparedTo, $this);
    }

    /**
     * Get the honor rank ID for this player.
     */
    public function getHonorRankId(): string|null
    {
        $highscore = $this->getHighscoreRecord();
        $honorRank = $highscore?->honor_rank;

        return app(HonorPointsService::class)->getHonorRankId($this->getHonorPoints(), $honorRank);
    }

    /**
     * Get the CSS class for displaying honor rank icon/badge in Galaxy view.
     */
    public function getHonorRankCssClass(): string|null
    {
        return app(HonorPointsService::class)->getHonorRankCssClass($this->getHonorRankId());
    }

    /**
     * Get the translated title for this player's honor rank.
     */
    public function getHonorRankTitle(): string|null
    {
        return app(HonorPointsService::class)->getHonorRankTitle($this->getHonorRankId());
    }

    /**
     * Set username property.
     *
     * @param string $username
     */
    public function setUsername(string $username): void
    {
        $this->user->username = $username;
        $this->user->username_updated_at = now();
    }

    /**
     * Validates a username.
     *
     * @param string $username
     * @return false|int
     */
    public function validateUsername(string $username): false|int
    {
        if (strlen($username) < 3) {
            return false;
        }

        return preg_match('/^[A-Za-z][A-Za-z0-9\s]*(?:_[A-Za-z0-9\s]+)*$/', $username);
    }

    /**
     * Validates if a username is already taken.
     *
     * @param string $username
     * @return bool
     */
    public function isUsernameAlreadyTaken(string $username): bool
    {
        return User::where('username', $username)->exists();
    }

    /**
     * Validates a username.
     *
     * @param string $username
     * @return array<string, mixed>
     */
    public function isUsernameValid(string $username): array
    {
        if (!$this->validateUsername($username)) {
            return [
                'valid' => false,
                'error' => __('Nickname :username contains invalid characters or your nickname has an invalid length!', ['username' => $username])
            ];
        }

        if ($this->isUsernameAlreadyTaken($username)) {
            return [
                'valid' => false,
                'error' => __('Player name already in use or invalid.')
            ];
        }

        return [
            'valid' => true,
            'error' => null
        ];
    }

    /**
     * Get the user's username.
     *
     * @param bool $formatted
     * @return string
     */
    public function getUsername(bool $formatted = true): string
    {
        if ($formatted && $this->isAdmin()) {
            return '<span class="status_abbr_admin">' . $this->user->username . '</span>';
        }
        return $this->user->username;
    }

    /**
     * Get the timestamp of the latest username change.
     *
     * @return Carbon|null
     */
    public function getLastUsernameChange(): Carbon|null
    {
        return $this->user->username_updated_at ? Date::parse($this->user->username_updated_at) : null;
    }

    /**
     * Set email address.
     *
     * @param string $email
     */
    public function setEmail(string $email): void
    {
        $this->user->email = $email;
    }

    /**
     * Validates whether input matches current users password.
     *
     * @param string $password
     * @return bool
     */
    public function validatePassword(string $password): bool
    {
        if (Auth::attempt(['email' => $this->getEmail(), 'password' => $password])) {
            return true;
        }

        return false;
    }

    /**
     * Get email address.
     *
     * @return string
     */
    public function getEmail(): string
    {
        return $this->user->email;
    }

    /**
     * Get espionage probes amount preference.
     *
     * @return int|null
     */
    public function getEspionageProbesAmount(): int|null
    {
        return $this->user->espionage_probes_amount;
    }

    /**
     * Set espionage probes amount preference.
     *
     * @param int|null $amount
     */
    public function setEspionageProbesAmount(int|null $amount): void
    {
        $this->user->espionage_probes_amount = $amount;
    }

    /**
     * Get discovery warning preference (true if disabled, false if enabled).
     *
     * @return bool
     */
    public function getDisableDiscoveryWarning(): bool
    {
        return (bool) ($this->user->disable_discovery_warning ?? false);
    }

    /**
     * Set discovery warning preference.
     *
     * @param bool $disable
     */
    public function setDisableDiscoveryWarning(bool $disable): void
    {
        $this->user->disable_discovery_warning = $disable;
    }

    /**
     * Get planet sorting method preference.
     * 0 = emergence, 1 = coordinates, 2 = alphabet, 3 = size, 4 = used fields
     */
    public function getPlanetSort(): int
    {
        return (int) ($this->user->planet_sort ?? 0);
    }

    /**
     * Set planet sorting method preference.
     */
    public function setPlanetSort(int $sort): void
    {
        $this->user->planet_sort = $sort;
    }

    /**
     * Get planet sort order preference.
     * 0 = ascending, 1 = descending
     */
    public function getPlanetSortOrder(): int
    {
        return (int) ($this->user->planet_sort_order ?? 0);
    }

    /**
     * Set planet sort order preference.
     */
    public function setPlanetSortOrder(int $order): void
    {
        $this->user->planet_sort_order = $order;
    }

    /**
     * Gets the level of a research technology for this player.
     *
     * @param string $machine_name
     * @return int
     */
    public function getResearchLevel(string $machine_name): int
    {
        $research = ObjectService::getResearchObjectByMachineName($machine_name);

        $research_level = $this->user_tech->{$research->machine_name} ?? 0;
        if ($research_level) {
            return $research_level;
        } else {
            return 0;
        }
    }

    /**
     * Set the level of a research technology for this player.
     *
     * @param string $machine_name
     * @param int $level
     * @param bool $save_to_db
     * @return void
     */
    public function setResearchLevel(string $machine_name, int $level, bool $save_to_db = true): void
    {
        $research = ObjectService::getResearchObjectByMachineName($machine_name);
        $this->user_tech->{$research->machine_name} = $level;

        if ($save_to_db) {
            $this->user_tech->save();
        }
    }

    /**
     * Calculate the maximum range for interplanetary missiles based on Impulse Drive research level.
     *
     * Formula: (impulse_drive_level × 5) - 1
     *
     * Examples:
     *   - Level 0: 0 systems (no Impulse Drive = no missiles)
     *   - Level 1: 4 systems
     *   - Level 2: 9 systems
     *   - Level 5: 24 systems
     *   - Level 10: 49 systems
     *
     * @return int Maximum range in systems within same galaxy
     */
    public function getMissileRange(): int
    {
        $impulseDriveLevel = $this->getResearchLevel('impulse_drive');

        // If no Impulse Drive research, missiles cannot be launched
        if ($impulseDriveLevel === 0) {
            return 0;
        }

        // Calculate range: (level × 5) - 1
        return ($impulseDriveLevel * 5) - 1;
    }

    /**
     * Get planet ID that player has currently selected / is looking at.
     *
     * @return int
     */
    public function getCurrentPlanetId(): int
    {
        if (!$this->user->planet_current) {
            // If no current planet is set, return the first planet of the player.
            $firstPlanet = $this->planets->first();
            if ($firstPlanet === null) {
                throw new RuntimeException('Player has no planets.');
            }

            return $firstPlanet->getPlanetId();
        }

        return $this->user->planet_current;
    }

    /**
     * Set current planet ID (update).
     *
     * @param int $planet_id
     */
    public function setCurrentPlanetId(int $planet_id): void
    {
        // Check if user owns this planet ID.
        // Planet ID 0 is always valid as that will be updated to the first planet of the player.
        if ($planet_id == 0) {
            $this->user->planet_current = null;
            $this->user->save();
            return;
        } elseif ($this->planets->planetExistsAndOwnedByPlayer($planet_id)) {
            $this->user->planet_current = $planet_id;
            $this->user->save();
        }
    }

    /**
     * Get the alliance the player belongs to.
     */
    public function getAlliance(): Alliance|null
    {
        if (!$this->user->alliance_id) {
            return null;
        }

        if ($this->user->relationLoaded('alliance')) {
            $loaded = $this->user->getRelation('alliance');
            if ($loaded instanceof Alliance && $loaded->id === $this->user->alliance_id) {
                return $loaded;
            }
            $this->user->unsetRelation('alliance');
        }

        $alliance = $this->user->alliance;

        return $alliance instanceof Alliance ? $alliance : null;
    }

    /**
     * Get the amount of fleet slots that the player is currently using.
     *
     * This corresponds to the amount of fleet missions that are currently active for this player.
     *
     * @return int
     */
    public function getFleetSlotsInUse(): int
    {
        // Exclude missile attacks (type 10) as they don't use fleet slots.
        // Canceled missions are automatically excluded because they have processed = 1.
        $userId = $this->getId();
        if (!isset(self::$fleetSlotsInUseCache[$userId])) {
            self::$fleetSlotsInUseCache[$userId] = FleetMission::where('user_id', $userId)
                ->where('processed', 0)
                ->where('mission_type', '!=', 10)
                ->count();
        }

        return self::$fleetSlotsInUseCache[$userId];
    }

    /**
     * Get the (maximum) amount of fleet slots that the player has available.
     *
     * This is calculated based on the player's research level and optional bonuses that may apply.
     *
     * @return int
     */
    public function getFleetSlotsMax(): int
    {
        // Calculate max fleet slots based on the user's computer research level.
        $object = ObjectService::getResearchObjectByMachineName('computer_technology');
        $fleet_slots_from_research = $object->performCalculation(CalculationType::MAX_FLEET_SLOTS, $this->getResearchLevel('computer_technology'));

        // Add General class bonus (+2 fleet slots)
        $characterClassService = app(CharacterClassService::class);
        $user = $this->getUser();
        $fleet_slots_bonus = $characterClassService->getAdditionalFleetSlots($user);

        return $fleet_slots_from_research + $fleet_slots_bonus + $user->getFleetSlotsBonus();
    }

    /**
     * Get the amount of expedition slots that the player is currently using.
     *
     * This corresponds to the amount of expedition missions that are currently active for this player.
     *
     * @return int
     */
    public function getExpeditionSlotsInUse(): int
    {
        // Count only missions that are of type 15 (expedition).
        $userId = $this->getId();
        if (!isset(self::$expeditionSlotsInUseCache[$userId])) {
            self::$expeditionSlotsInUseCache[$userId] = FleetMission::where('user_id', $userId)
                ->where('processed', 0)
                ->where('mission_type', 15)
                ->count();
        }

        return self::$expeditionSlotsInUseCache[$userId];
    }

    /**
     * Get the (maximum) amount of expedition slots that the player has available.
     *
     * This is calculated based on the player's research level and optional bonuses that may apply.
     *
     * @return int
     */
    public function getExpeditionSlotsMax(): int
    {
        // Calculate max expedition slots based on the user's astrophysics research level.
        $object = ObjectService::getResearchObjectByMachineName('astrophysics');
        $expedition_slots_from_research = $object->performCalculation(CalculationType::MAX_EXPEDITION_SLOTS, $this->getResearchLevel('astrophysics'));

        // Add bonus expedition slots from settings
        $settingsService = app(SettingsService::class);
        $bonus_slots = $settingsService->bonusExpeditionSlots();

        // Add Discoverer class bonus (+2 expedition slots)
        $characterClassService = app(CharacterClassService::class);
        $user = $this->getUser();
        $expedition_slots_bonus = $characterClassService->getExpeditionSlotsBonus($user);

        return $expedition_slots_from_research + $bonus_slots + $expedition_slots_bonus + $user->getExpeditionSlotsBonus();
    }

    /**
     * Get the active alliance class for this player, or AllianceClass::NONE if not in an alliance or unselected.
     *
     * @return AllianceClass
     */
    public function getAllianceClass(): AllianceClass
    {
        $allianceId = $this->getUser()->alliance_id;
        if (!$allianceId) {
            return AllianceClass::NONE;
        }

        $alliance = $this->getUser()->alliance;
        if (!$alliance || !$alliance->alliance_class) {
            return AllianceClass::NONE;
        }

        return $alliance->alliance_class instanceof AllianceClass
            ? $alliance->alliance_class
            : (AllianceClass::tryFrom((int)$alliance->alliance_class) ?? AllianceClass::NONE);
    }

    /**
     * Check if the player's alliance has a specific alliance class.
     *
     * @param AllianceClass $class
     * @return bool
     */
    public function hasAllianceClass(AllianceClass $class): bool
    {
        return $this->getAllianceClass() === $class;
    }

    /**
     * Update the player entity.
     *
     * This method is called every time the player logs in.
     * It updates the player's last IP and time properties.
     * It also updates the research queue.
     *
     * @return void
     * @throws Throwable
     */
    public function update(): void
    {
        $queue = resolve(ResearchQueueService::class);
        $finishedResearch = $queue->retrieveFinishedForUser($this);

        // 1. If research is finished, we must lock and process it
        if ($finishedResearch->isNotEmpty()) {
            DB::transaction(function () {
                $playerLock = User::where('id', $this->getId())
                    ->lockForUpdate()
                    ->first();

                if ($playerLock) {
                    $this->updateResearchQueue(false);
                    $this->user->time = (string)Date::now()->timestamp;
                    $this->user->last_ip = request()->ip();
                    $this->user->save();
                } else {
                    throw new Exception('Could not acquire player update lock.');
                }
            });
            return;
        }

        // 2. Throttled update of last_ip and time (only if >= 30s elapsed or IP changed)
        $now = (int) Date::now()->timestamp;
        $lastTime = (int) $this->user->time;
        $currentIp = request()->ip();

        if (($now - $lastTime >= 30) || ($this->user->last_ip !== $currentIp)) {
            $this->user->time = (string) $now;
            $this->user->last_ip = $currentIp;

            User::where('id', $this->getId())->update([
                'time' => (string) $now,
                'last_ip' => $currentIp,
            ]);
        }
    }

    /**
     * Update the research queue for this player.
     *
     * @param bool $save_user
     *   Optional flag whether to save the user in this method. This defaults to TRUE
     *   but can be set to FALSE when update happens in bulk and the caller method calls
     *   the save user itself to prevent on unnecessary multiple updates.
     *
     * @return void
     * @throws Exception
     */
    public function updateResearchQueue(bool $save_user = true): void
    {
        // Skip research queue processing if player is in vacation mode
        if ($this->isInVacationMode()) {
            return;
        }

        $queue = resolve(ResearchQueueService::class);
        $research_queue = $queue->retrieveFinishedForUser($this);

        if ($research_queue->isNotEmpty()) {
            DB::transaction(function () use ($research_queue, $queue, $save_user): void {
                foreach ($research_queue as $item) {
                    // Get object information of research object.
                    $object = ObjectService::getResearchObjectById($item->object_id);

                    // Update planet and update level of the building that has been processed.
                    $this->setResearchLevel($object->machine_name, $item->object_level_target);

                    // Update build queue record
                    $item->processed = 1;
                    $item->save();

                    // Build the next item in queue (if there is any)
                    $queue->start($this, $item->time_end);
                }

                if ($save_user) {
                    $this->user->save();
                }
            });
        } elseif ($save_user) {
            $this->user->save();
        }
    }

    /**
     * @throws Throwable
     */
    public function updateFleetMissions(): void
    {
        $planetIds = $this->planets->allIds();

        try {
            $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this]);
            $missions = $fleetMissionService->getArrivedMissionsByPlanetIds($planetIds);

            $handledDestinations = [];
            foreach ($missions as $mission) {
                $destinationKey = $fleetMissionService->getMissionDestinationLockKey($mission);
                if (isset($handledDestinations[$destinationKey])) {
                    continue;
                }

                $handledDestinations[$destinationKey] = true;
                try {
                    $fleetMissionService->processDueMissionEventsForMission($mission, 0);
                } catch (LockTimeoutException) {
                    // A queue worker, scheduler fallback, or another request is currently processing this destination.
                    // Skip it for this web request; the queue worker or next tick will process it.
                    Log::warning('Fleet destination lock busy during player update, skipping', [
                        'lock_key' => $destinationKey,
                        'mission_id' => $mission->id,
                        'user_id' => $this->getId(),
                    ]);
                } catch (Throwable $e) {
                    // Log warning and continue to let background workers or next requests handle destinations.
                    Log::warning('Fleet mission processing skipped during player update: ' . $e->getMessage(), [
                        'lock_key' => $destinationKey,
                        'mission_id' => $mission->id,
                        'user_id' => $this->getId(),
                    ]);
                }
            }

            if (!empty($handledDestinations)) {
                // Update the current player object and all child planets to make sure any changes
                // to the fleet missions are reflected in the player/planet objects.
                $this->load($this->getId());
            }
        } catch (Throwable $e) {
            Log::error('Fleet mission service update error: ' . $e->getMessage(), [
                'user_id' => $this->getId(),
                'exception' => $e,
            ]);
        }
    }

    /**
     * Get the cached general score for this player from the database.
     *
     * @return int
     */
    public function getCachedGeneralScore(): int
    {
        if ($this->cachedGeneralScore === null) {
            $highscore = Highscore::where('player_id', $this->getId())->first();
            $this->cachedGeneralScore = $highscore !== null ? ($highscore->general ?? 0) : 0;
        }
        return $this->cachedGeneralScore;
    }

    /**
     * Clear cached general score.
     */
    public function clearScoreCache(): void
    {
        $this->cachedGeneralScore = null;
        $this->user->unsetRelation('highscore');
    }

    /**
     * Calculate and return planet score based on levels of buildings and amount of units.
     *
     * @return int
     */
    public function getResearchScore(): int
    {
        // For every research in the game, calculate the score based on how much resources it costs to build it.
        // For research it is the sum of resources needed for all levels up to the current level.
        // The score is the sum of all these values.
        $resources_spent = new Resources(0, 0, 0, 0);

        // Create object array
        $research_objects = ObjectService::getResearchObjects();
        foreach ($research_objects as $object) {
            $level = $this->getResearchLevel($object->machine_name);
            if ($level > 0) {
                $cumulative_cost = ObjectService::getObjectCumulativeCost($object->machine_name, $level);
                $resources_spent->add($cumulative_cost);
            }
        }

        // Divide the score by (1000 * economy_speed) to get normalized points. Floor the result.
        $resources_sum = $resources_spent->metal->get() + $resources_spent->crystal->get() + $resources_spent->deuterium->get();
        $settingsService = app(SettingsService::class);
        $divisor = 1000 * max(1, $settingsService->economySpeed());
        $score = floor($resources_sum / $divisor);

        // Cap at PHP_INT_MAX to prevent overflow on PHP 8.5+
        if ($score > PHP_INT_MAX) {
            return PHP_INT_MAX;
        }

        return (int)$score;
    }

    /**
     * Get array with all research objects that this player has.
     *
     * @return array<string, int>
     */
    public function getResearchArray(): array
    {
        $array = [];
        $objects = ObjectService::getResearchObjects();
        foreach ($objects as $object) {
            if ($this->user_tech->{$object->machine_name} > 0) {
                $array[$object->machine_name] = $this->user_tech->{$object->machine_name};
            }
        }

        return $array;
    }

    /**
     * Get is the player researching any tech or not
     *
     * @return bool
     */
    public function isResearching(): bool
    {
        $research_queue = resolve(ResearchQueueService::class);
        return (bool) $research_queue->activeResearchQueueItemCount($this);
    }

    public function isBuildingShipsOrDefense(): bool
    {
        $unit_queue = resolve(UnitQueueService::class);

        return $unit_queue->isBuildingShipsOrDefense($this->getCurrentPlanetId());
    }

    /**
     * Get is the player researching the tech or not
     *
     * @param string $machine_name
     * @param int $level
     * @return bool
     */
    public function isResearchingTech(string $machine_name, int $level): bool
    {
        $research_queue = resolve(ResearchQueueService::class);
        return $research_queue->objectInResearchQueue($this, $machine_name, $level);
    }

    /**
     * Get the maximum amount of planets that this player can have based on research levels.
     *
     * @return int
     */
    public function getMaxPlanetAmount(): int
    {
        $astrophyicsLevel = $this->getResearchLevel('astrophysics');
        $astrophysicsObject = ObjectService::getResearchObjectByMachineName('astrophysics');

        // +1 to max_colonies to get max_planets because the main planet is not included in the calculation above.
        return 1 + $astrophysicsObject->performCalculation(CalculationType::MAX_COLONIES, $astrophyicsLevel);
    }

    /**
     * Check if the player can colonize a specific planet position based on Astrophysics research level.
     *
     * @param int $position The planet position (1-15)
     * @return bool
     */
    public function canColonizePosition(int $position): bool
    {
        $astrophysicsLevel = $this->getResearchLevel('astrophysics');

        // Positions 1 and 15 require Astrophysics level 8
        if (($position === 1 || $position === 15) && $astrophysicsLevel < 8) {
            return false;
        }

        // Positions 2 and 14 require Astrophysics level 6
        if (($position === 2 || $position === 14) && $astrophysicsLevel < 6) {
            return false;
        }

        // Positions 3 and 13 require Astrophysics level 4
        if (($position === 3 || $position === 13) && $astrophysicsLevel < 4) {
            return false;
        }

        // Positions 4-12 have no special requirements
        return true;
    }

    /**
     * Delete the player and all associated records from the database.
     *
     * Wrapped in a transaction so a partial failure cannot leave the account half-deleted.
     * Careful: this action is irreversible!
     *
     * @param bool $abandonPlanets When true, each planet is removed through the abandonment flow
     * (PlanetService::abandonPlanet()) so galaxy slots are freed and incoming missions from other
     * players are handled gracefully; the abandonment guards (last remaining planet / active fleet
     * missions) are bypassed because the whole account is being removed. When false (default),
     * planets and their per-planet records are hard-deleted directly.
     *
     * @return void
     */
    public function delete(bool $abandonPlanets = false): void
    {
        DB::transaction(function () use ($abandonPlanets) {
            // Clear the current planet reference first so planet rows can be removed without
            // violating the users.planet_current foreign key.
            $this->user->planet_current = null;
            $this->user->save();

            if ($abandonPlanets) {
                $this->deleteOwnFleetMissions();

                // Permanently delete every planet; each call cascades to its moon. Force bypasses the user-facing
                // guards which do not apply during full account deletion. Abandoning/deleting frees the galaxy
                // slot and nulls out any remaining incoming missions from other players.
                foreach ($this->planets->allPlanets() as $planet) {
                    $planet->permanentlyDeletePlanet();
                }
            } else {
                $this->rawDeletePlanets();
            }

            // Delete remaining user-scoped records that no database cascade covers.
            Message::where('user_id', $this->getId())->delete();
            UserTech::where('user_id', $this->getId())->delete();

            // Remove any lingering login sessions for this user (the sessions table has no foreign key).
            DB::table('sessions')->where('user_id', $this->getId())->delete();

            // Note: highscores and battle/espionage reports are intentionally not deleted here. The
            // highscores foreign key cascades on user deletion, and the report foreign keys are
            // ON DELETE SET NULL so those reports are preserved for the other party involved.

            // Delete the user. Cascade deletes handle highscores, notes, buddies, alliance membership,
            // chat messages, dark matter transactions, bans, etc.
            $this->user->delete();
        });
    }

    /**
     * Hard-delete all of the player's planets and their per-planet records (queues and fleet
     * missions referencing each planet). Used by delete() when planets are not abandoned.
     *
     * @return void
     */
    private function rawDeletePlanets(): void
    {
        // Include destroyed planets still awaiting purge so related rows are cleaned up.
        $planetIds = Planet::where('user_id', $this->getId())->pluck('id');
        if ($planetIds->isNotEmpty()) {
            $planetIdArray = $planetIds->all();
            ResearchQueue::whereIn('planet_id', $planetIdArray)->delete();
            BuildingQueue::whereIn('planet_id', $planetIdArray)->delete();
            UnitQueue::whereIn('planet_id', $planetIdArray)->delete();
            foreach ($planetIdArray as $planetId) {
                BuildingQueueService::clearCache((int) $planetId);
                UnitQueueService::clearCache((int) $planetId);
            }

            // Bulk delete all fleet missions referencing these planets (child return missions first to satisfy parent_id FK).
            $missionIds = FleetMission::whereIn('planet_id_from', $planetIdArray)
                ->orWhereIn('planet_id_to', $planetIdArray)
                ->pluck('id');
            if ($missionIds->isNotEmpty()) {
                FleetMission::whereIn('parent_id', $missionIds->all())->delete();
                FleetMission::whereIn('id', $missionIds->all())->delete();
            }
        }

        ResearchQueueService::clearCache($this->getId());
        self::clearFleetSlotCache($this->getId());

        // Delete all planets.
        Planet::where('user_id', $this->getId())->delete();
    }

    /**
     * Delete the player's own fleet missions. Child (return) missions reference their parent via
     * parent_id, so those are removed first to satisfy the self-referencing foreign key. Used by
     * delete() when planets are abandoned (abandonPlanet() nulls other players' incoming missions).
     *
     * @return void
     */
    private function deleteOwnFleetMissions(): void
    {
        $missionIds = FleetMission::where('user_id', $this->getId())->pluck('id');
        if ($missionIds->isNotEmpty()) {
            FleetMission::whereIn('parent_id', $missionIds->all())->delete();
            FleetMission::whereIn('id', $missionIds->all())->delete();
        }
        self::clearFleetSlotCache($this->getId());
    }

    /**
     * Get is the player building the object or not
     *
     * @return bool
     */
    public function isBuildingObject(string $machine_name): bool
    {
        $object = ObjectService::getObjectByMachineName($machine_name);
        if ($object->type !== GameObjectType::Building && $object->type !== GameObjectType::Station) {
            return false;
        }

        $planetIds = $this->planets->allIds();
        if (empty($planetIds)) {
            return false;
        }

        return BuildingQueue::whereIn('planet_id', $planetIds)
            ->where('processed', 0)
            ->where('canceled', 0)
            ->where('object_id', $object->id)
            ->exists();
    }

    public function hasOfficer(string $type): bool
    {
        return $this->user->hasOfficer($type);
    }

    public function hasCommander(): bool
    {
        return $this->user->hasCommander();
    }

    public function hasAdmiral(): bool
    {
        return $this->user->hasAdmiral();
    }

    public function hasEngineer(): bool
    {
        return $this->user->hasEngineer();
    }

    public function hasGeologist(): bool
    {
        return $this->user->hasGeologist();
    }

    public function hasTechnocrat(): bool
    {
        return $this->user->hasTechnocrat();
    }

    public function hasCommandStaff(): bool
    {
        return $this->user->hasCommandStaff();
    }

    public function hasCommandingStaff(): bool
    {
        return $this->user->hasCommandingStaff();
    }

    public function getDarkMatter(): int
    {
        return $this->user->dark_matter ?? 0;
    }

    /**
     * Checks if the player is in vacation mode.
     *
     * @return bool
     */
    public function isInVacationMode(): bool
    {
        return (bool)$this->user->vacation_mode;
    }

    /**
     * Checks if the player can activate vacation mode.
     * Vacation mode can only be activated if no fleets are in transit.
     *
     * @return bool
     */
    public function canActivateVacationMode(): bool
    {
        // Check if player has any active fleet missions sent by themselves
        return !FleetMission::where('user_id', $this->getId())
            ->where('processed', 0)
            ->exists();
    }

    /**
     * Checks if the player can deactivate vacation mode.
     * Vacation mode can only be deactivated after the minimum duration (48 hours).
     *
     * @return bool
     */
    public function canDeactivateVacationMode(): bool
    {
        if (!$this->isInVacationMode()) {
            return false;
        }

        if ($this->user->vacation_mode_until === null) {
            return false;
        }

        return now()->greaterThanOrEqualTo($this->user->vacation_mode_until);
    }

    /**
     * Get the date when vacation mode can be deactivated.
     *
     * @return Carbon|null
     */
    public function getVacationModeUntil(): Carbon|null
    {
        return $this->user->vacation_mode_until;
    }

    /**
     * Activates vacation mode for the player.
     * Sets all mine production percentages to 0 across all planets.
     *
     * @return void
     */
    public function activateVacationMode(): void
    {
        $this->user->vacation_mode = true;
        $this->user->vacation_mode_activated_at = now();
        // Minimum duration: 48 hours
        $this->user->vacation_mode_until = now()->addHours(48);
        $this->save();

        // Set all production percentages to 0 for all player's planets
        $productionBuildings = ['metal_mine', 'crystal_mine', 'deuterium_synthesizer', 'solar_plant', 'fusion_plant', 'solar_satellite'];
        foreach ($this->planets->allPlanets() as $planet) {
            foreach ($productionBuildings as $buildingName) {
                $building = ObjectService::getObjectByMachineName($buildingName);
                $planet->setBuildingPercent($building->id, 0, false);
            }
            $planet->updateResourceProductionStats(true);
        }
    }

    /**
     * Deactivates vacation mode for the player.
     * Production percentages remain at 0 and must be manually reset by the player.
     *
     * @return void
     */
    public function deactivateVacationMode(): void
    {
        $this->user->vacation_mode = false;
        $this->user->vacation_mode_activated_at = null;
        $this->user->vacation_mode_until = null;
        $this->save();

        // Note: Production percentages are intentionally left at 0.
        // Players must manually reset mine production to 100% after vacation mode ends.
    }

    /**
     * Get effective espionage level including technocrat and commanding staff bonuses.
     *
     * @return int
     */
    public function getEspionageLevel(): int
    {
        $warriorBonus = $this->hasAllianceClass(AllianceClass::WARRIOR) ? 1 : 0;

        return $this->getResearchLevel('espionage_technology') + $this->getUser()->getEspionageLevelBonus() + $warriorBonus;
    }

    /**
     * Check if the player has two-factor authentication enabled and confirmed.
     *
     * @return bool
     */
    public function hasTwoFactorAuthenticationEnabled(): bool
    {
        return !empty($this->user->two_factor_secret) && !empty($this->user->two_factor_confirmed_at);
    }
}
