<?php

namespace App\Enums;

/**
 * faculty.employment_type: status in the department; load rules differ by type (IQ-27).
 */
enum EmploymentType: string
{
    case FullTime = 'full_time';
    case PartTime = 'part_time';
    case Adjunct = 'adjunct';

    /** "Full-time", "Part-time", "Adjunct" */
    public function label(): string
    {
        return match ($this) {
            self::FullTime => 'Full-time',
            self::PartTime => 'Part-time',
            self::Adjunct => 'Adjunct',
        };
    }
}
