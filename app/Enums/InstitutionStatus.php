<?php

namespace App\Enums;

/**
 * faculty.institution_status: status in the institution (IQ-28).
 */
enum InstitutionStatus: string
{
    case FullTime = 'full_time';
    case PartTime = 'part_time';
    case Affiliate = 'affiliate';

    /** "Full-time", "Part-time", "Affiliate" */
    public function label(): string
    {
        return match ($this) {
            self::FullTime => 'Full-time',
            self::PartTime => 'Part-time',
            self::Affiliate => 'Affiliate',
        };
    }
}
