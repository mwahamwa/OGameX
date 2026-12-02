<?php

namespace Modules\ProjectOrion\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use OGame\Models\User;

/**
 * @property int $id
 * @property int $user_id
 * @property float $lithium
 * @property float $total_lithium_earned
 * @property float $total_lithium_spent
 * @property Carbon|null $last_scan_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 */
#[Fillable([
    'user_id',
    'lithium',
    'total_lithium_earned',
    'total_lithium_spent',
    'last_scan_at',
])]
#[Table(name: 'orion_profiles')]
class OrionProfile extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'lithium' => 'float',
            'total_lithium_earned' => 'float',
            'total_lithium_spent' => 'float',
            'last_scan_at' => 'datetime',
        ];
    }
}
