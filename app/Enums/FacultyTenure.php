<?php

namespace App\Enums;

/**
 * faculty.tenure: P / NP on the faculty profile (IQ-28).
 */
enum FacultyTenure: string
{
    case Permanent = 'permanent';
    case NonPermanent = 'non_permanent';

    /** "P" or "NP", as on the faculty profile */
    public function shortLabel(): string
    {
        return match ($this) {
            self::Permanent => 'P',
            self::NonPermanent => 'NP',
        };
    }
}
