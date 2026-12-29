<?php

namespace App\Models;

use App\Enums\EmploymentType;
use App\Enums\FacultyTenure;
use App\Enums\InstitutionStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A teacher's profile on top of their user account (E2-S4-T1).
 *
 * @property int $id
 * @property int $user_id
 * @property string|null $employee_no
 * @property int $department_id
 * @property string|null $academic_rank
 * @property FacultyTenure $tenure
 * @property EmploymentType $employment_type
 * @property InstitutionStatus $institution_status
 * @property int $max_units
 * @property string $max_hours_per_week decimal, e.g. "24.00"
 * @property string|null $specialization
 * @property bool $is_active
 * @property-read string $full_name
 */
class Faculty extends Model
{
    /**
     * "faculty" is set by hand: Laravel would guess "faculties".
     */
    protected $table = 'faculty';

    protected $fillable = [
        'user_id',
        'employee_no',
        'department_id',
        'academic_rank',
        'tenure',
        'employment_type',
        'institution_status',
        'max_units',
        'max_hours_per_week',
        'specialization',
        'is_active',
    ];

    /**
     * Matches the column defaults, so a new model reads correctly before it is reloaded.
     */
    protected $attributes = [
        'employment_type' => 'full_time',
        'institution_status' => 'full_time',
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'tenure' => FacultyTenure::class,
            'employment_type' => EmploymentType::class,
            'institution_status' => InstitutionStatus::class,
            'max_units' => 'integer',
            'max_hours_per_week' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * The login: name, email and sign-in.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Home department.
     *
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * Courses this faculty member is qualified to teach (pivot faculty_courses, no timestamps).
     *
     * @return BelongsToMany<Course, $this>
     */
    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'faculty_courses');
    }

    /**
     * Weekly time windows, in day and time order.
     *
     * @return HasMany<FacultyAvailability, $this>
     */
    public function availability(): HasMany
    {
        return $this->hasMany(FacultyAvailability::class)
            ->orderBy('day_of_week')
            ->orderBy('start_time');
    }

    /**
     * Degrees, highest level first.
     *
     * @return HasMany<FacultyDegree, $this>
     */
    public function degrees(): HasMany
    {
        return $this->hasMany(FacultyDegree::class)
            ->orderByRaw("CASE level WHEN 'doctorate' THEN 1 WHEN 'master' THEN 2 ELSE 3 END")
            ->orderByDesc('year_completed');
    }

    /**
     * @return HasMany<FacultyLicense, $this>
     */
    public function licenses(): HasMany
    {
        return $this->hasMany(FacultyLicense::class);
    }

    /**
     * Non-teaching assignments in every term.
     *
     * @return HasMany<FacultyAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(FacultyAssignment::class);
    }

    /**
     * Seminars and trainings, latest first.
     *
     * @return HasMany<FacultyTraining, $this>
     */
    public function trainings(): HasMany
    {
        return $this->hasMany(FacultyTraining::class)->orderByDesc('start_date');
    }

    /**
     * Sections this faculty member advises.
     *
     * @return HasMany<Section, $this>
     */
    public function advisedSections(): HasMany
    {
        return $this->hasMany(Section::class, 'adviser_faculty_id');
    }

    /**
     * $faculty->full_name  →  the name on their user account
     */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn () => $this->user?->full_name ?? '');
    }

    /**
     * Can this faculty member teach the course? (They must be listed for it in faculty_courses.)
     */
    public function canTeach(Course $course): bool
    {
        return $this->courses()->whereKey($course->getKey())->exists();
    }

    /**
     * Contact hours left for teaching in a term: max_hours_per_week minus the load credit
     * of that term's non-teaching assignments. Never below 0.
     */
    public function teachingHoursFor(Term $term): float
    {
        $credits = (float) $this->assignments()->where('term_id', $term->getKey())->sum('load_credit_hours');

        return max(0.0, (float) $this->max_hours_per_week - $credits);
    }

    /**
     * Faculty::active()->get()  →  faculty shown in pickers
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
