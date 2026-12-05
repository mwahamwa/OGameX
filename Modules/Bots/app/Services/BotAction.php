<?php

namespace Modules\Bots\Services;

/**
 * DTO: Represents a scored candidate action with its utility score.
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
