<?php

namespace OGame\ViewModels;

use OGame\GameObjects\Models\Abstracts\GameObject;

abstract class QueueViewModel
{
    public GameObject $object;
    public int $current_level;
    public bool $requirements_met;
    public int $count;
    public bool $enough_resources;
    public int|null $time_until_resources_available = null;
    public string|null $time_until_resources_formatted = null;
    public bool $currently_building;
    public int $bonus_level = 0;
}
