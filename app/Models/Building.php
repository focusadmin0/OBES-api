<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A campus building, e.g. MH (E2-S4-T3).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 */
class Building extends Model
{
    protected $fillable = [
        'code',
        'name',
    ];

    /**
     * Rooms in code order.
     *
     * @return HasMany<Room, $this>
     */
    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class)->orderBy('code');
    }
}
