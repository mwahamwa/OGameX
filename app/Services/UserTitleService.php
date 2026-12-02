<?php

namespace OGame\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Lang;
use Modules\Tournaments\Models\TournamentSeason;
use OGame\Models\User;
use OGame\Models\UserTitle;

class UserTitleService
{
    /**
     * Map of available titles with default human names and descriptions.
     *
     * @var array<string, array<string, string>>
     */
    public const AVAILABLE_TITLES = [
        'scourge_of_the_void' => [
            'name' => 'Scourge of the Void',
            'desc' => 'Achieved 1st place in overall Tournament season score.',
            'icon' => '',
        ],
        'warlord' => [
            'name' => 'Warlord',
            'desc' => 'Inflicted supreme fleet destruction during the tournament season.',
            'icon' => '',
        ],
        'apex_raider' => [
            'name' => 'Apex Raider',
            'desc' => 'Plundered the greatest amount of resources across the galaxies.',
            'icon' => '',
        ],
        'grand_harvester' => [
            'name' => 'Grand Harvester',
            'desc' => 'Harvested vast cosmic debris fields during the season.',
            'icon' => '',
        ],
        'celestial_explorer' => [
            'name' => 'Celestial Explorer',
            'desc' => 'Pioneered deep space and uncovered galactic anomalies.',
            'icon' => '',
        ],
        'champion_of_the_stars' => [
            'name' => 'Champion of the Stars',
            'desc' => 'Earned a podium finish in the seasonal tournament.',
            'icon' => '',
        ],
        'grand_builder' => [
            'name' => 'Grand Builder',
            'desc' => 'Mastered industrial colonial architecture and maxed planetary mine facilities.',
            'icon' => '',
        ],
        'deathstar_overlord' => [
            'name' => 'Deathstar Overlord',
            'desc' => 'Commanded catastrophic graviton cannons and obliterated planetary moons.',
            'icon' => '',
        ],
    ];

    /**
     * Award a title to a user.
     */
    public function awardTitle(User $user, string $titleKey, TournamentSeason|null $season = null): UserTitle
    {
        $existing = UserTitle::where('user_id', $user->id)->where('title_key', $titleKey)->first();
        if ($existing !== null) {
            $existing->season_id = $season?->id;
            $existing->awarded_at = Date::now();
            $existing->save();
            return $existing;
        }

        $title = new UserTitle();
        $title->user_id = $user->id;
        $title->title_key = $titleKey;
        $title->season_id = $season?->id;
        $title->is_active = UserTitle::where('user_id', $user->id)->where('is_active', true)->doesntExist();
        $title->awarded_at = Date::now();
        $title->save();

        return $title;
    }

    /**
     * Set active title for a user.
     */
    public function setActiveTitle(User $user, string $titleKey): bool
    {
        $target = UserTitle::where('user_id', $user->id)->where('title_key', $titleKey)->first();
        if ($target === null) {
            return false;
        }

        UserTitle::where('user_id', $user->id)->where('id', '!=', $target->id)->update(['is_active' => false]);
        UserTitle::where('id', $target->id)->update(['is_active' => true]);

        return true;
    }

    /**
     * Get the active title for a user.
     */
    public function getActiveTitle(User $user): UserTitle|null
    {
        return UserTitle::where('user_id', $user->id)->where('is_active', true)->first();
    }

    /**
     * Get all unlocked titles for a user.
     *
     * @return Collection<int, UserTitle>
     */
    public function getUserTitles(User $user): Collection
    {
        return UserTitle::where('user_id', $user->id)->orderByDesc('awarded_at')->get();
    }

    /**
     * Get title display label.
     */
    public function getTitleLabel(string $titleKey): string
    {
        $transKey = 't_profile.titles.' . $titleKey . '.name';
        if (Lang::has($transKey)) {
            return (string) __($transKey);
        }

        return self::AVAILABLE_TITLES[$titleKey]['name'] ?? ucfirst(str_replace('_', ' ', $titleKey));
    }

    /**
     * Get title description.
     */
    public function getTitleDescription(string $titleKey): string
    {
        $transKey = 't_profile.titles.' . $titleKey . '.desc';
        if (Lang::has($transKey)) {
            return (string) __($transKey);
        }

        return self::AVAILABLE_TITLES[$titleKey]['desc'] ?? '';
    }

    /**
     * Get title icon.
     */
    public function getTitleIcon(string $titleKey): string
    {
        return self::AVAILABLE_TITLES[$titleKey]['icon'] ?? '';
    }
}
