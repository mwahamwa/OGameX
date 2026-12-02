<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $galaxy
 * @property int $system
 * @property int $visits_count
 * @property int $last_visit_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'galaxy',
    'system',
    'visits_count',
    'last_visit_at',
])]
class ExpeditionDepletion extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'galaxy' => 'integer',
            'system' => 'integer',
            'visits_count' => 'integer',
            'last_visit_at' => 'integer',
        ];
    }
}
