<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A professional license (PRC) a faculty member holds (E2-S4-T2).
 *
 * @property int $id
 * @property int $faculty_id
 * @property string $license_type e.g. "Electronics Engineer"
 * @property string $license_no
 * @property Carbon|null $valid_until empty = not recorded
 */
class FacultyLicense extends Model
{
    protected $fillable = [
        'faculty_id',
        'license_type',
        'license_no',
        'valid_until',
    ];

    protected function casts(): array
    {
        return [
            'valid_until' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Faculty, $this>
     */
    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    /**
     * Lapsed before today. A license with no recorded expiry never counts as expired.
     */
    public function isExpired(): bool
    {
        return $this->valid_until !== null && $this->valid_until->lt(today());
    }

    /**
     * FacultyLicense::expiringWithin(60)  →  still valid today but lapsing in the next 60 days
     */
    public function scopeExpiringWithin(Builder $query, int $days): void
    {
        $query->whereNotNull('valid_until')
            ->whereDate('valid_until', '>=', today())
            ->whereDate('valid_until', '<=', today()->addDays($days))
            ->orderBy('valid_until');
    }
}
