<?php

namespace App\Models;

use App\Enums\CourseCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A subject in the catalogue, e.g. CpE 111 (E2-S3-T3).
 *
 * @property int $id
 * @property int|null $department_id
 * @property string $code
 * @property string $title
 * @property string|null $description
 * @property CourseCategory $category
 * @property int $lec_units
 * @property int $lab_units
 * @property bool $is_credit_bearing
 * @property string $lec_hours_per_week decimal, e.g. "3.00"
 * @property string $lab_hours_per_week decimal, e.g. "1.50"
 * @property string|null $required_lab_type
 * @property bool $is_active
 * @property-read int $total_units
 * @property-read int $credit_units
 * @property-read string $units_label
 */
class Course extends Model
{
    protected $fillable = [
        'department_id',
        'code',
        'title',
        'description',
        'category',
        'lec_units',
        'lab_units',
        'is_credit_bearing',
        'lec_hours_per_week',
        'lab_hours_per_week',
        'required_lab_type',
        'is_active',
    ];

    /**
     * Matches the column defaults, so a new model reads correctly before it is reloaded.
     */
    protected $attributes = [
        'lec_units' => 0,
        'lab_units' => 0,
        'is_credit_bearing' => true,
        'lec_hours_per_week' => '0.00',
        'lab_hours_per_week' => '0.00',
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'category' => CourseCategory::class,
            'lec_units' => 'integer',
            'lab_units' => 'integer',
            'is_credit_bearing' => 'boolean',
            'lec_hours_per_week' => 'decimal:2',
            'lab_hours_per_week' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * This course's own rules: required courses, year standing, conditions.
     *
     * @return HasMany<CoursePrerequisite, $this>
     */
    public function prerequisites(): HasMany
    {
        return $this->hasMany(CoursePrerequisite::class);
    }

    /**
     * Only the courses this course requires (pivot: type).
     *
     * @return BelongsToMany<Course, $this>
     */
    public function requiredCourses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'course_prerequisites', 'course_id', 'required_course_id')
            ->withPivot('type')
            ->withTimestamps();
    }

    /**
     * Rules of other courses that require this one.
     *
     * @return HasMany<CoursePrerequisite, $this>
     */
    public function requiredBy(): HasMany
    {
        return $this->hasMany(CoursePrerequisite::class, 'required_course_id');
    }

    /**
     * @return HasMany<CurriculumCourse, $this>
     */
    public function curriculumCourses(): HasMany
    {
        return $this->hasMany(CurriculumCourse::class);
    }

    /**
     * The curricula this course is in (pivot: year_level, semester, map_code, sort_order).
     *
     * @return BelongsToMany<Curriculum, $this>
     */
    public function curricula(): BelongsToMany
    {
        return $this->belongsToMany(Curriculum::class, 'curriculum_courses')
            ->using(CurriculumCourse::class)
            ->withPivot('id', 'year_level', 'semester', 'map_code', 'sort_order')
            ->withTimestamps();
    }

    /**
     * Faculty qualified to teach this course (pivot faculty_courses, no timestamps).
     *
     * @return BelongsToMany<Faculty, $this>
     */
    public function qualifiedFaculty(): BelongsToMany
    {
        return $this->belongsToMany(Faculty::class, 'faculty_courses');
    }

    /**
     * $course->total_units  →  lecture + lab units
     */
    protected function totalUnits(): Attribute
    {
        return Attribute::get(fn () => $this->lec_units + $this->lab_units);
    }

    /**
     * $course->credit_units  →  units counted in the credit total; 0 for NSTP and ReEd
     */
    protected function creditUnits(): Attribute
    {
        return Attribute::get(fn () => $this->is_credit_bearing ? $this->total_units : 0);
    }

    /**
     * $course->units_label  →  "3", or "(3)" for a non-credit course, as on the program of study
     */
    protected function unitsLabel(): Attribute
    {
        return Attribute::get(fn () => $this->is_credit_bearing
            ? (string) $this->total_units
            : "({$this->total_units})");
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
