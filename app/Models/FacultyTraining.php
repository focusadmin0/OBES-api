<?php

namespace App\Models;

use App\Enums\TrainingKind;
use App\Enums\TrainingLevel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A seminar or training a faculty member attended; feeds the faculty development report (E2-S4-T2, IQ-31).
 *
 * @property int $id
 * @property int $faculty_id
 * @property string $title
 * @property TrainingKind $kind
 * @property TrainingLevel $level
 * @property Carbon $start_date
 * @property Carbon $end_date
 * @property string|null $venue
 * @property string|null $sponsor
 */
class FacultyTraining extends Model
{
    protected $fillable = [
        'faculty_id',
        'title',
        'kind',
        'level',
        'start_date',
        'end_date',
        'venue',
        'sponsor',
    ];

    protected function casts(): array
    {
        return [
            'kind' => TrainingKind::class,
            'level' => TrainingLevel::class,
            'start_date' => 'date',
            'end_date' => 'date',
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
     * FacultyTraining::between('2027-06-01', '2028-05-31')  →  trainings that started in that
     * period, e.g. one school year for the IQ-31 report
     */
    public function scopeBetween(Builder $query, string $from, string $to): void
    {
        $query->whereDate('start_date', '>=', $from)
            ->whereDate('start_date', '<=', $to)
            ->orderBy('start_date');
    }
}
