<?php

namespace Modules\Bots\Services;

/**
 * DTO : Représente une action calculée avec un score d'utilité.
 */
class BotAction
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        public string $type,
        public string $target,
        public int $targetLevel,
        public float $score,
        public array $payload = []
    ) {
    }
}
