<?php

namespace OGame\GameMessages;

use OGame\GameMessages\Abstracts\ExpeditionGameMessage;

class LifeformDiscoveryArtifacts extends ExpeditionGameMessage
{
    /**
     * The base key for the message.
     * @var string
     */
    protected static string $baseKey = 'lifeform_discovery_artifacts';

    /**
     * @var int
     */
    protected static int $numberOfVariations = 1;

    /**
     * Appends found artifact amount to message body.
     *
     * @return string
     */
    public function getBody(): string
    {
        $params = parent::checkParams($this->message->params);
        $params = parent::formatReservedParams($params);

        $translatedBody = parent::getBody();

        if (!empty($params['artifacts_amount'])) {
            $translatedBody .= '<br /><br />' . __('t_messages.lifeform_discovery_artifacts_found', ['amount' => $params['artifacts_amount']]);
        }

        return $translatedBody;
    }
}
