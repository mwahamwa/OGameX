<?php

namespace OGame\GameMessages;

use OGame\GameMessages\Abstracts\ExpeditionGameMessage;

class LifeformDiscoveryNothing extends ExpeditionGameMessage
{
    /**
     * The base key for the message.
     * @var string
     */
    protected static string $baseKey = 'lifeform_discovery_nothing';

    /**
     * @var int
     */
    protected static int $numberOfVariations = 1;
}
