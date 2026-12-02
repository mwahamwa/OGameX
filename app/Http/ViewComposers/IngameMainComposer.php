<?php

namespace OGame\Http\ViewComposers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Facades\AppUtil;
use OGame\Services\BuddyService;
use OGame\Services\ChatService;
use OGame\Services\FleetMissionService;
use OGame\Services\HighscoreService;
use OGame\Services\LifeformService;
use OGame\Services\MessageService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;

/**
 * Class IngameMainComposer
 * @package OGame\Http\Composers
 *
 * Contains all preprocessor logic for parsing the ingame.layouts.main
 * blade theme file.
 */
class IngameMainComposer
{
    /**
     * IngameMainComposer constructor.
     *
     * Construct view composer and get all required data via dependency
     * injection.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param MessageService $messageService
     * @param SettingsService $settingsService
     * @param FleetMissionService $fleetMissionService
     * @param HighscoreService $highscoreService
     * @param BuddyService $buddyService
     * @param ChatService $chatService
     * @param LifeformService $lifeformService
     */
    public function __construct(private Request $request, private PlayerService $player, private MessageService $messageService, private SettingsService $settingsService, private FleetMissionService $fleetMissionService, private HighscoreService $highscoreService, private BuddyService $buddyService, private ChatService $chatService, private LifeformService $lifeformService)
    {
    }

    /**
     * Compose the view and pass any required variables.
     *
     * @param View $view
     */
    public function compose(View $view): void
    {
        $current_planet = $this->player->planets->current();
        $demographics = $this->lifeformService->getPlanetDemographics($current_planet->getPlanet());

        $economySpeed = max(1, $this->settingsService->economySpeed());
        $isPlanet = $current_planet->isPlanet();

        $resources = [
            'metal' => [
                'amount' => $current_planet->metal()->get(),
                'amount_formatted' => $current_planet->metal()->getFormattedLong(),
                'base_production' => $isPlanet ? 30 * $economySpeed : 0,
                'production_hour' => $current_planet->getMetalProductionPerHour(),
                'production_hour_formatted' => AppUtil::formatNumber($current_planet->getMetalProductionPerHour()),
                'production_second' => $current_planet->getMetalProductionPerSecond(),
                'storage' => $current_planet->metalStorage()->get(),
                'storage_formatted' => $current_planet->metalStorage()->getFormattedLong(),
                'storage_almost_full' => ($current_planet->metal()->get() >= ($current_planet->metalStorage()->get() * 0.9) && $current_planet->metal()->get() < $current_planet->metalStorage()->get()) ? true : false,
            ],
            'crystal' => [
                'amount' => $current_planet->crystal()->get(),
                'amount_formatted' => $current_planet->crystal()->getFormattedLong(),
                'base_production' => $isPlanet ? 15 * $economySpeed : 0,
                'production_hour' => $current_planet->getCrystalProductionPerHour(),
                'production_hour_formatted' => AppUtil::formatNumber($current_planet->getCrystalProductionPerHour()),
                'production_second' => $current_planet->getCrystalProductionPerSecond(),
                'storage' => $current_planet->crystalStorage()->get(),
                'storage_formatted' => $current_planet->crystalStorage()->getFormattedLong(),
                'storage_almost_full' => ($current_planet->crystal()->get() >= ($current_planet->crystalStorage()->get() * 0.9) && $current_planet->crystal()->get() < $current_planet->crystalStorage()->get()) ? true : false,
            ],
            'deuterium' => [
                'amount' => $current_planet->deuterium()->get(),
                'amount_formatted' => $current_planet->deuterium()->getFormattedLong(),
                'base_production' => 0,
                'production_hour' => $current_planet->getDeuteriumProductionPerHour(),
                'production_hour_formatted' => AppUtil::formatNumber($current_planet->getDeuteriumProductionPerHour()),
                'production_second' => $current_planet->getDeuteriumProductionPerSecond(),
                'storage' => $current_planet->deuteriumStorage()->get(),
                'storage_formatted' => $current_planet->deuteriumStorage()->getFormattedLong(),
                'storage_almost_full' => ($current_planet->deuterium()->get() >= ($current_planet->deuteriumStorage()->get() * 0.9) && $current_planet->deuterium()->get() < $current_planet->deuteriumStorage()->get()) ? true : false,
            ],
            'energy' => [
                'amount' => $current_planet->energy()->get(),
                'amount_formatted' => $current_planet->energy()->getFormattedLong(),
                'production' => $current_planet->energyProduction()->get(),
                'production_formatted' => $current_planet->energyProduction()->getFormattedLong(),
                'consumption' => $current_planet->energyConsumption()->get(),
                'consumption_formatted' => $current_planet->energyConsumption()->getFormattedLong(),
            ],
            'population' => [
                'amount' => $demographics['population'],
                'amount_formatted' => $demographics['population_formatted'],
                'living_space' => $demographics['living_space'],
                'living_space_formatted' => $demographics['living_space_formatted'],
                'sustainable_pop' => $demographics['sustainable_pop'],
                'sustainable_pop_formatted' => $demographics['sustainable_pop_formatted'],
                'capable_to_feed' => $demographics['sustainable_pop'],
                'satisfied' => $demographics['satisfied'],
                'satisfied_formatted' => $demographics['satisfied_formatted'],
                'hungry' => $demographics['hungry'],
                'hungry_formatted' => $demographics['hungry_formatted'],
                'growth' => $demographics['growth_hour'],
                'growth_formatted' => $demographics['growth_formatted'],
                'growth_second' => $demographics['growth_second'],
                'single_food_consumption' => $demographics['single_food_consumption'],
                'bunker' => $demographics['bunker_space'],
                'bunker_formatted' => $demographics['bunker_formatted'],
            ],
            'food' => [
                'amount' => $demographics['food_amount'],
                'amount_formatted' => $demographics['food_amount_formatted'],
                'storage' => $demographics['food_storage'],
                'storage_formatted' => $demographics['food_storage_formatted'],
                'capable_to_feed' => $demographics['sustainable_pop'],
                'production_hour' => $demographics['food_production_hour'],
                'production_hour_formatted' => $demographics['food_production_hour_formatted'],
                'production_second' => $demographics['food_production_second'],
                'consumption_hour' => $demographics['food_consumption_hour'],
                'consumption_hour_formatted' => $demographics['food_consumption_hour_formatted'],
                'consumption_second' => $demographics['food_consumption_second'],
                'balance_hour' => $demographics['food_balance_hour'],
                'time_left_formatted' => $demographics['time_left_formatted'],
                'time_left_seconds' => $demographics['time_left_seconds'],
            ],
            'darkmatter' => [
                'amount' => $this->player->getDarkMatter(),
                'amount_formatted' => AppUtil::formatNumber($this->player->getDarkMatter()),
            ],
        ];

        // Include body_id, which might have been set in the controller.
        $body_id = $this->request->attributes->get('body_id');

        // Get current locale
        $locale = App::getLocale();

        $currentPlayerIsAdmin = $this->player->isAdmin();
        $highscoreAdminVisible = $this->highscoreService->isAdminVisibleInHighscore();

        // Show "-" for admin rank if setting is disabled, otherwise show actual rank
        if ($currentPlayerIsAdmin && !$highscoreAdminVisible) {
            $highscoreRank = '-';
        } else {
            $highscoreRank = Cache::remember('player-highscore' . $this->player->getId(), now()->addMinutes(5), function () {
                return $this->highscoreService->getHighscorePlayerRank($this->player);
            });
        }

        $impersonateManager = app('impersonate');
        $isImpersonating = $impersonateManager->isImpersonating();
        $attackBlockUntil = $this->settingsService->attackBlockUntil();
        $attackBlockActive = $this->settingsService->attackBlockActive();

        $view->with([
            'underAttack' => $this->fleetMissionService->currentPlayerUnderAttack(),
            'unreadMessagesCount' => $this->messageService->getUnreadMessagesCount(),
            'buddyRequestCount' => $this->buddyService->getUnreadRequestsCount((int) auth()->id()),
            'onlineBuddiesCount' => $this->getOnlineContactsCount(),
            'unreadChatCount' => $this->chatService->getTotalUnreadMessageCount((int) auth()->id()),
            'resources' => $resources,
            'currentPlayer' => $this->player,
            'currentPlanet' => $this->player->planets->current(),
            'planets' => $this->player->planets,
            'highscoreRank' => $highscoreRank,
            'settings' => $this->settingsService,
            'body_id' => $body_id,
            'locale' => $locale,
            'isImpersonating' => $isImpersonating,
            'impersonateLeaveUrl' => $isImpersonating ? route('impersonate.leave') : null,
            'attackBlockActive' => $attackBlockActive,
            'attackBlockUntil' => $attackBlockUntil,
            'currentLifeform' => $this->lifeformService->getLifeform($current_planet->getPlanet()),
            'attackBlockTooltip' => $attackBlockActive
                ? __('The attack block is active till :until. In that time only friendly fleets can be started.', [
                    'until' => Date::createFromTimestamp($attackBlockUntil)->format('d.m.Y H:i:s'),
                ])
                : '',
        ]);
    }

    /**
     * Request-scoped cache for online contacts count.
     */
    private int|null $cachedOnlineContactsCount = null;

    /**
     * Get the total number of online contacts (buddies + alliance members).
     */
    private function getOnlineContactsCount(): int
    {
        if ($this->cachedOnlineContactsCount !== null) {
            return $this->cachedOnlineContactsCount;
        }

        $userId = (int) auth()->id();
        if ($userId === 0) {
            return 0;
        }

        // Count online buddies using optimized count query
        $onlineBuddies = $this->buddyService->getOnlineBuddiesCount($userId);

        // Count online alliance members (excluding self and buddies) via single fast SQL query
        $onlineAllianceMembers = 0;
        $user = $this->player->getUser();
        if ($user->alliance_id) {
            $buddyUserIds = $this->buddyService->getBuddyUserIds($userId);

            $cutoff = time() - 900;
            $query = DB::table('alliance_members')
                ->join('users', 'alliance_members.user_id', '=', 'users.id')
                ->where('alliance_members.alliance_id', $user->alliance_id)
                ->where('alliance_members.user_id', '!=', $userId)
                ->where('users.time', '>=', $cutoff);

            if (!empty($buddyUserIds)) {
                $query->whereNotIn('alliance_members.user_id', $buddyUserIds);
            }

            $onlineAllianceMembers = $query->count();
        }

        $this->cachedOnlineContactsCount = $onlineBuddies + $onlineAllianceMembers;

        return $this->cachedOnlineContactsCount;
    }
}
