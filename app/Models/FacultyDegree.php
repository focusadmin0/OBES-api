<?php

namespace App\Models;

use App\Enums\DegreeLevel;
use App\Enums\DegreeStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A degree a faculty member holds or is taking (E2-S4-T2).
 *
 * @property int $id
 * @property int $faculty_id
 * @property DegreeLevel $level
 * @property string $field e.g. "Master in Engineering-ECE"
 * @property string $school
 * @property DegreeStatus $status
 * @property int|null $year_completed empty unless completed
 */
class FacultyDegree extends Model
{
    protected $fillable = [
        'faculty_id',
        'level',
        'field',
        'school',
        'status',
        'year_completed',
    ];

    /**
     * Matches the column default.
     */
    protected $attributes = [
        'status' => 'completed',
    ];

    protected function casts(): array
    {
        return [
            'level' => DegreeLevel::class,
            'status' => DegreeStatus::class,
            'year_completed' => 'integer',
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
     * FacultyDegree::completed()  →  degrees that count toward the IQ-28 share of graduate degrees
     */
    public function scopeCompleted(Builder $query): void
    {
        $query->where('status', DegreeStatus::Completed);
    }
}
