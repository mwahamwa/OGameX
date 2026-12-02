<?php

namespace OGame\GameMessages;

use OGame\GameMessages\Abstracts\ExpeditionGameMessage;

class LifeformDiscoveryXpGain extends ExpeditionGameMessage
{
    /**
     * The base key for the message.
     * @var string
     */
    protected static string $baseKey = 'lifeform_discovery_xp_gain';

    /**
     * @var int
     */
    protected static int $numberOfVariations = 1;

    /**
     * Appends XP gained amount to message body.
     *
     * @return string
     */
    public function getBody(): string
    {
        $params = parent::checkParams($this->message->params);
        $params = parent::formatReservedParams($params);

        $translatedBody = parent::getBody();

        if (!empty($params['xp_amount']) && !empty($params['species_name'])) {
            $translatedBody .= '<br /><br />' . __('t_messages.lifeform_discovery_xp_gain_amount', ['xp' => $params['xp_amount'], 'species' => $params['species_name']]);
        }

        return $translatedBody;
    }
}
