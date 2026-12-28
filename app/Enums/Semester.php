<?php

namespace App\Enums;

/**
 * terms.semester and curriculum_courses.semester.
 * The values sort in calendar order (first < second < summer), so orderBy('semester') works.
 */
enum Semester: string
{
    case First = 'first';
    case Second = 'second';
    case Summer = 'summer';

    /** "First Semester", "Second Semester", "Summer" */
    public function label(): string
    {
        return match ($this) {
            self::First => 'First Semester',
            self::Second => 'Second Semester',
            self::Summer => 'Summer',
        };
    }
}
