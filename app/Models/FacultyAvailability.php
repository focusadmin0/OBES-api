<?php

namespace App\Models;

use App\Enums\Availability;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One weekly time window when a faculty member can, prefers to, or can't teach (E2-S4-T1).
 *
 * A window with no term applies to every term. Where an every-term window and a window
 * for one term overlap, the term's window wins.
 *
 * @property int $id
 * @property int $faculty_id
 * @property int|null $term_id
 * @property int $day_of_week 1 = Monday ... 7 = Sunday
 * @property string $start_time "HH:MM:SS"
 * @property string $end_time "HH:MM:SS"
 * @property Availability $availability
 */
class FacultyAvailability extends Model
{
    /**
     * "faculty_availability" is set by hand: Laravel would guess "faculty_availabilities".
     */
    protected $table = 'faculty_availability';

    protected $fillable = [
        'faculty_id',
        'term_id',
        'day_of_week',
        'start_time',
        'end_time',
        'availability',
    ];

    protected function casts(): array
    {
        return [
            'day_of_week' => 'integer',
            'availability' => Availability::class,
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
     * The term it applies to; null = every term.
     *
     * @return BelongsTo<Term, $this>
     */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function appliesToEveryTerm(): bool
    {
        return $this->term_id === null;
    }

    /**
     * FacultyAvailability::forTerm($term)  →  that term's windows plus the every-term ones,
     * the term's own windows first (they win where both overlap)
     */
    public function scopeForTerm(Builder $query, Term $term): void
    {
        $query->where(fn (Builder $q) => $q->where('term_id', $term->getKey())->orWhereNull('term_id'))
            ->orderByRaw('term_id IS NULL');
    }
}
