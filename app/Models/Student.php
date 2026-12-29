<?php

namespace App\Models;

use App\Enums\AcademicStanding;
use App\Enums\EntryType;
use App\Enums\StudentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student's profile on top of their user account (E2-S4-T4).
 *
 * @property int $id
 * @property int $user_id
 * @property string $student_no
 * @property int $program_id
 * @property int $curriculum_id
 * @property int|null $section_id
 * @property int $year_level
 * @property EntryType $entry_type
 * @property AcademicStanding $academic_standing
 * @property StudentStatus $status
 * @property int|null $graduation_term_id
 * @property int|null $batch_year
 * @property-read string $full_name
 */
class Student extends Model
{
    protected $fillable = [
        'user_id',
        'student_no',
        'program_id',
        'curriculum_id',
        'section_id',
        'year_level',
        'entry_type',
        'academic_standing',
        'status',
        'graduation_term_id',
        'batch_year',
    ];

    /**
     * Matches the column defaults, so a new model reads correctly before it is reloaded.
     */
    protected $attributes = [
        'year_level' => 1,
        'entry_type' => 'freshman',
        'academic_standing' => 'regular',
        'status' => 'enrolled',
    ];

    protected function casts(): array
    {
        return [
            'year_level' => 'integer',
            'entry_type' => EntryType::class,
            'academic_standing' => AcademicStanding::class,
            'status' => StudentStatus::class,
            'batch_year' => 'integer',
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
     * @return BelongsTo<Program, $this>
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /**
     * The curriculum they follow; always one of their program's curricula.
     *
     * @return BelongsTo<Curriculum, $this>
     */
    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class);
    }

    /**
     * Current section (null when not placed yet); always in their program.
     *
     * @return BelongsTo<Section, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /**
     * The term they graduated in (null until then).
     *
     * @return BelongsTo<Term, $this>
     */
    public function graduationTerm(): BelongsTo
    {
        return $this->belongsTo(Term::class, 'graduation_term_id');
    }

    /**
     * $student->full_name  →  the name on their user account
     */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn () => $this->user?->full_name ?? '');
    }

    public function isGraduated(): bool
    {
        return $this->status === StudentStatus::Graduated;
    }

    /**
     * Student::enrolled()->get()  →  students who get a schedule
     */
    public function scopeEnrolled(Builder $query): void
    {
        $query->where('status', StudentStatus::Enrolled);
    }

    /**
     * Student::graduatingBatch($program, $term)  →  the batch for the PO and Course Analyses
     */
    public function scopeGraduatingBatch(Builder $query, Program $program, Term $term): void
    {
        $query->where('status', StudentStatus::Graduated)
            ->where('program_id', $program->getKey())
            ->where('graduation_term_id', $term->getKey());
    }
}
