<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A college or department, e.g. CET (E2-S3-T2).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property int|null $dean_user_id
 * @property bool $is_active
 */
class Department extends Model
{
    protected $fillable = [
        'code',
        'name',
        'dean_user_id',
        'is_active',
    ];

    /**
     * Matches the column defaults, so a new model reads correctly before it is reloaded.
     */
    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * The dean's user account; approves schedules and syllabi for the department.
     *
     * @return BelongsTo<User, $this>
     */
    public function dean(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dean_user_id');
    }

    /**
     * @return HasMany<Program, $this>
     */
    public function programs(): HasMany
    {
        return $this->hasMany(Program::class);
    }

    /**
     * @return HasMany<Course, $this>
     */
    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);
    }

    /**
     * Faculty whose home department this is.
     *
     * @return HasMany<Faculty, $this>
     */
    public function faculty(): HasMany
    {
        return $this->hasMany(Faculty::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
