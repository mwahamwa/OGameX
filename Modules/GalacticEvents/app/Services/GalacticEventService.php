<?php

namespace Modules\GalacticEvents\Services;

use Illuminate\Support\Facades\Date;
use OGame\Services\SettingsService;

class GalacticEventService
{
    public const EVENT_DEBRIS_BOOST = 'debris_field_boost';
    public const EVENT_EXPEDITION_DM = 'expedition_dark_matter_multiplier';
    public const EVENT_RESEARCH_BOOST = 'research_speed_boost';
    public const EVENT_MOONSHOT_BOOST = 'moonshot_boost';
    public const EVENT_MERCHANT_DISCOUNT = 'merchant_discount';

    /**
     * Map of event definitions.
     *
     * @var array<string, array{name: string, description: string, icon: string, bonus_text: string}>
     */
    public const EVENT_DEFINITIONS = [
        self::EVENT_DEBRIS_BOOST => [
            'name' => 'Événement Débris Galactiques',
            'description' => '70% des vaisseaux et défenses détruits sont transformés en champ de débris au lieu des 30% habituels.',
            'icon' => '🌌',
            'bonus_text' => 'CDR 70%',
        ],
        self::EVENT_EXPEDITION_DM => [
            'name' => 'Ruée vers la Matière Noire',
            'description' => 'Les découvertes de Matière Noire lors des expéditions sont multipliées par 9 !',
            'icon' => '✨',
            'bonus_text' => 'MN x9',
        ],
        self::EVENT_RESEARCH_BOOST => [
            'name' => 'Percée Scientifique',
            'description' => 'Toutes les recherches technologiques s\'effectuent 25% plus vite.',
            'icon' => '🔬',
            'bonus_text' => 'Recherche +25%',
        ],
        self::EVENT_MOONSHOT_BOOST => [
            'name' => 'Alignement Cosmique',
            'description' => 'La probabilité d\'apparition d\'une lune est augmentée de +20% (jusqu\'à 30% max).',
            'icon' => '🌕',
            'bonus_text' => 'Lune +20%',
        ],
        self::EVENT_MERCHANT_DISCOUNT => [
            'name' => 'Foire des Marchands Intergalactiques',
            'description' => 'Tous les services du marchand et de l\'import/export bénéficient d\'une réduction de 50% en Matière Noire.',
            'icon' => '🏪',
            'bonus_text' => 'Marchand -50%',
        ],
    ];

    public function __construct(private readonly SettingsService $settingsService)
    {
    }

    /**
     * Check if a specific event is active.
     */
    public function isEventActive(string $eventKey): bool
    {
        $active = (bool) $this->settingsService->get('event_' . $eventKey . '_active', 0);
        if (!$active) {
            return false;
        }

        $until = $this->settingsService->get('event_' . $eventKey . '_until', '');
        if (!empty($until)) {
            $untilDate = Date::parse($until);
            if ($untilDate->isPast()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get all currently active events.
     *
     * @return array<string, array{key: string, name: string, description: string, icon: string, bonus_text: string, until: string|null}>
     */
    public function getActiveEvents(): array
    {
        $activeEvents = [];
        foreach (self::EVENT_DEFINITIONS as $key => $def) {
            if ($this->isEventActive($key)) {
                $until = $this->settingsService->get('event_' . $key . '_until', '');
                $nameKey = 't_galacticevents.events.' . $key . '.name';
                $descKey = 't_galacticevents.events.' . $key . '.description';
                $bonusKey = 't_galacticevents.events.' . $key . '.bonus_text';

                $activeEvents[$key] = [
                    'key' => $key,
                    'name' => __($nameKey) !== $nameKey ? __($nameKey) : $def['name'],
                    'description' => __($descKey) !== $descKey ? __($descKey) : $def['description'],
                    'icon' => $def['icon'],
                    'bonus_text' => __($bonusKey) !== $bonusKey ? __($bonusKey) : $def['bonus_text'],
                    'until' => !empty($until) ? $until : null,
                ];
            }
        }

        return $activeEvents;
    }

    /**
     * Set event active state and duration.
     */
    public function setEvent(string $eventKey, bool $active, int $durationHours = 48): void
    {
        $this->settingsService->set('event_' . $eventKey . '_active', $active ? 1 : 0);
        if ($active) {
            $until = Date::now()->addHours($durationHours)->toIso8601String();
            $this->settingsService->set('event_' . $eventKey . '_until', $until);
        } else {
            $this->settingsService->set('event_' . $eventKey . '_until', '');
        }
    }

    /**
     * Toggle event state.
     */
    public function toggleEvent(string $eventKey): bool
    {
        $currentState = $this->isEventActive($eventKey);
        $newState = !$currentState;
        $this->setEvent($eventKey, $newState);
        return $newState;
    }

    /**
     * Debris field ratio (default 30%, 70% if event is active).
     */
    public function getDebrisFieldPercentage(): int
    {
        if ($this->isEventActive(self::EVENT_DEBRIS_BOOST)) {
            return 70;
        }

        return (int) $this->settingsService->get('debris_field_percentage', 30);
    }

    /**
     * Expedition dark matter multiplier (default 1, 9 if event is active).
     */
    public function getExpeditionDarkMatterMultiplier(): int
    {
        if ($this->isEventActive(self::EVENT_EXPEDITION_DM)) {
            return 9;
        }

        return 1;
    }

    /**
     * Research speed multiplier (default 1.0, 0.75 if event is active).
     */
    public function getResearchSpeedMultiplier(): float
    {
        if ($this->isEventActive(self::EVENT_RESEARCH_BOOST)) {
            return 0.75;
        }

        return 1.0;
    }

    /**
     * Moon creation chance bonus (default 0, +20 if event is active).
     */
    public function getMoonChanceBonus(): int
    {
        if ($this->isEventActive(self::EVENT_MOONSHOT_BOOST)) {
            return 20;
        }

        return 0;
    }

    /**
     * Merchant dark matter cost discount multiplier (default 1.0, 0.5 if event is active).
     */
    public function getMerchantDiscount(): float
    {
        if ($this->isEventActive(self::EVENT_MERCHANT_DISCOUNT)) {
            return 0.5;
        }

        return 1.0;
    }
}
