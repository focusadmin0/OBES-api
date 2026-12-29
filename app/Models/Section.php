<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A block of students who take classes together in one term, e.g. BSCpE 1-A (E2-S4-T4).
 *
 * @property int $id
 * @property int $term_id
 * @property int $program_id
 * @property int $curriculum_id
 * @property int $year_level
 * @property string $name
 * @property int $max_students
 * @property int|null $adviser_faculty_id
 */
class Section extends Model
{
    protected $fillable = [
        'term_id',
        'program_id',
        'curriculum_id',
        'year_level',
        'name',
        'max_students',
        'adviser_faculty_id',
    ];

    /**
     * Matches the column default.
     */
    protected $attributes = [
        'max_students' => 40,
    ];

    protected function casts(): array
    {
        return [
            'year_level' => 'integer',
            'max_students' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Term, $this>
     */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    /**
     * @return BelongsTo<Program, $this>
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /**
     * The curriculum it follows; always one of its program's curricula (the database checks it).
     *
     * @return BelongsTo<Curriculum, $this>
     */
    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class);
    }

    /**
     * The class adviser (optional).
     *
     * @return BelongsTo<Faculty, $this>
     */
    public function adviser(): BelongsTo
    {
        return $this->belongsTo(Faculty::class, 'adviser_faculty_id');
    }

    /**
     * Students whose current section this is.
     *
     * @return HasMany<Student, $this>
     */
    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    /**
     * Section::inTerm($term)->get()  →  that term's sections, by program, year and name
     */
    public function scopeInTerm(Builder $query, Term $term): void
    {
        $query->where('term_id', $term->getKey())
            ->orderBy('program_id')
            ->orderBy('year_level')
            ->orderBy('name');
    }
}
