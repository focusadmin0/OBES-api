<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A non-teaching role that takes time from teaching in one term, e.g. Program Head (E2-S4-T2).
 *
 * @property int $id
 * @property int $faculty_id
 * @property int $term_id
 * @property string $role
 * @property string $load_credit_hours decimal, e.g. "9.00"
 */
class FacultyAssignment extends Model
{
    protected $fillable = [
        'faculty_id',
        'term_id',
        'role',
        'load_credit_hours',
    ];

    /**
     * Matches the column default.
     */
    protected $attributes = [
        'load_credit_hours' => '0.00',
    ];

    protected function casts(): array
    {
        return [
            'load_credit_hours' => 'decimal:2',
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
     * @return BelongsTo<Term, $this>
     */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }
}
