<?php

namespace App\Models;

use App\Enums\CurriculumStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A degree program, e.g. BSCpE (E2-S3-T2).
 *
 * @property int $id
 * @property int $department_id
 * @property string $code
 * @property string $name
 * @property int $years
 * @property int|null $chair_user_id
 * @property bool $is_active
 */
class Program extends Model
{
    protected $fillable = [
        'department_id',
        'code',
        'name',
        'years',
        'chair_user_id',
        'is_active',
    ];

    /**
     * Matches the column defaults, so a new model reads correctly before it is reloaded.
     */
    protected $attributes = [
        'years' => 4,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'years' => 'integer',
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
     * The program chair's user account; manages outcomes, mapping and first syllabus approval.
     *
     * @return BelongsTo<User, $this>
     */
    public function chair(): BelongsTo
    {
        return $this->belongsTo(User::class, 'chair_user_id');
    }

    /**
     * Every version of the plan of study, oldest first.
     *
     * @return HasMany<Curriculum, $this>
     */
    public function curricula(): HasMany
    {
        return $this->hasMany(Curriculum::class)->orderBy('effective_school_year');
    }

    /**
     * Only the curricula that generate offerings (a program can have several).
     *
     * @return HasMany<Curriculum, $this>
     */
    public function activeCurricula(): HasMany
    {
        return $this->curricula()->where('status', CurriculumStatus::Active);
    }

    /**
     * Sections of every term.
     *
     * @return HasMany<Section, $this>
     */
    public function sections(): HasMany
    {
        return $this->hasMany(Section::class);
    }

    /**
     * @return HasMany<Student, $this>
     */
    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
