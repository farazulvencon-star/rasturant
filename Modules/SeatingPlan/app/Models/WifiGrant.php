<?php

namespace Modules\SeatingPlan\Models;

use Carbon\Carbon;
use Modules\Support\Eloquent\Model;

/**
 * Permission for one device to use the guest network for a limited time.
 *
 * @property int $id
 * @property string $mac_address
 * @property string $username
 * @property string $password
 * @property int $minutes
 * @property Carbon|null $delivered_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $removed_at
 * @property Carbon|null $created_at
 */
class WifiGrant extends Model
{
    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'mac_address',
        'username',
        'password',
        'minutes',
        'delivered_at',
        'expires_at',
        'removed_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'minutes' => 'integer',
            'delivered_at' => 'datetime',
            'expires_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }
}
