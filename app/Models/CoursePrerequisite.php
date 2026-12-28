<?php

namespace App\Models;

use App\Enums\PrerequisiteType;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One rule a course needs first (E2-S3-T3): exactly one of a required course,
 * a year standing or a written condition.
 *
 * @property int $id
 * @property int $course_id
 * @property int|null $required_course_id
 * @property int|null $required_year_level
 * @property string|null $condition
 * @property PrerequisiteType $type
 * @property-read string $description
 */
class CoursePrerequisite extends Model
{
    protected $fillable = [
        'course_id',
        'required_course_id',
        'required_year_level',
        'condition',
        'type',
    ];

    /**
     * Matches the column default, so a new rule reads as a prerequisite before it is saved.
     */
    protected $attributes = [
        'type' => 'prerequisite',
    ];

    protected function casts(): array
    {
        return [
            'required_year_level' => 'integer',
            'type' => PrerequisiteType::class,
        ];
    }

    /**
     * The course that has this rule.
     *
     * @return BelongsTo<Course, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * The course that must come first; null for a year standing or condition rule.
     *
     * @return BelongsTo<Course, $this>
     */
    public function requiredCourse(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'required_course_id');
    }

    /**
     * How the rule reads on the program of study:
     * "CpE 111", "CpE 111 (co-requisite)", "3rd Year Standing" or the condition text.
     * Eager-load requiredCourse when listing many rules.
     */
    protected function description(): Attribute
    {
        return Attribute::get(function () {
            if ($this->required_course_id !== null) {
                $code = $this->requiredCourse?->code ?? '';

                return $this->type === PrerequisiteType::Corequisite ? "{$code} (co-requisite)" : $code;
            }

            if ($this->required_year_level !== null) {
                return self::ordinal($this->required_year_level).' Year Standing';
            }

            return (string) $this->condition;
        });
    }

    /** 1 → "1st", 2 → "2nd", 3 → "3rd", 4 → "4th" ... */
    private static function ordinal(int $number): string
    {
        $suffix = match ($number % 10) {
            1 => 'st',
            2 => 'nd',
            3 => 'rd',
            default => 'th',
        };

        return $number.(in_array($number % 100, [11, 12, 13], true) ? 'th' : $suffix);
    }
}
