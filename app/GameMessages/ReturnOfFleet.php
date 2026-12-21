<?php

namespace OGame\GameMessages;

use OGame\GameMessages\Abstracts\GameMessage;

class ReturnOfFleet extends GameMessage
{
    protected function initialize(): void
    {
        $this->key = 'return_of_fleet';
        $this->params = ['from', 'to'];
        $this->tab = 'fleets';
        $this->subtab = 'other';
    }

    /**
     * Localize leading "planet " prefix saved by queue workers running in English.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    protected function formatReservedParams(array $params): array
    {
        $params = parent::formatReservedParams($params);
        $planetLabel = (string) __('planet');
        foreach (['from', 'to'] as $endpoint) {
            if (isset($params[$endpoint]) && is_string($params[$endpoint]) && str_starts_with($params[$endpoint], 'planet ')) {
                $params[$endpoint] = $planetLabel . substr($params[$endpoint], 6);
            }
        }

        return $params;
    }
}
