<?php

namespace App\Models;

use App\Enums\CurriculumStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A versioned plan of study for a program, e.g. BSCpE-2023 (E2-S3-T4).
 *
 * @property int $id
 * @property int $program_id
 * @property string $code
 * @property string $name
 * @property string $effective_school_year
 * @property CurriculumStatus $status
 */
class Curriculum extends Model
{
    /**
     * "curricula" is set by hand so the table name never depends on how Laravel plurals "curriculum".
     */
    protected $table = 'curricula';

    protected $fillable = [
        'program_id',
        'code',
        'name',
        'effective_school_year',
        'status',
    ];

    /**
     * Matches the column default, so a new curriculum reads as a draft before it is saved.
     */
    protected $attributes = [
        'status' => 'draft',
    ];

    protected function casts(): array
    {
        return [
            'status' => CurriculumStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Program, $this>
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /**
     * The course list in plan-of-study order: year, semester, then sort_order.
     *
     * @return HasMany<CurriculumCourse, $this>
     */
    public function curriculumCourses(): HasMany
    {
        return $this->hasMany(CurriculumCourse::class)
            ->orderBy('year_level')
            ->orderBy('semester')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * The courses themselves (pivot: id, year_level, semester, map_code, sort_order).
     *
     * @return BelongsToMany<Course, $this>
     */
    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'curriculum_courses')
            ->using(CurriculumCourse::class)
            ->withPivot('id', 'year_level', 'semester', 'map_code', 'sort_order')
            ->withTimestamps();
    }

    /**
     * Sections that follow this curriculum.
     *
     * @return HasMany<Section, $this>
     */
    public function sections(): HasMany
    {
        return $this->hasMany(Section::class);
    }

    /**
     * Students who follow this curriculum.
     *
     * @return HasMany<Student, $this>
     */
    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    public function isActive(): bool
    {
        return $this->status === CurriculumStatus::Active;
    }

    /**
     * Curriculum::active()->get()  →  the curricula that generate offerings
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', CurriculumStatus::Active);
    }
}
