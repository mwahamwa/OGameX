<?php

namespace OGame\GameMessages;

use OGame\GameMessages\Abstracts\ExpeditionGameMessage;

class LifeformDiscoverySpeciesUnlocked extends ExpeditionGameMessage
{
    /**
     * The base key for the message.
     * @var string
     */
    protected static string $baseKey = 'lifeform_discovery_species_unlocked';

    /**
     * @var int
     */
    protected static int $numberOfVariations = 1;

    /**
     * Appends unlocked species name to message body.
     *
     * @return string
     */
    public function getBody(): string
    {
        $params = parent::checkParams($this->message->params);
        $params = parent::formatReservedParams($params);

        $translatedBody = parent::getBody();

        if (!empty($params['species_name'])) {
            $translatedBody .= '<br /><br />' . __('t_messages.lifeform_discovery_species_unlocked_gain', ['species' => $params['species_name']]);
        }

        return $translatedBody;
    }
}
