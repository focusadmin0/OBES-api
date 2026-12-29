<?php

namespace App\Enums;

/**
 * faculty_degrees.status: a completed degree has a year; candidate and ongoing ones don't.
 */
enum DegreeStatus: string
{
    case Completed = 'completed';
    case Candidate = 'candidate';
    case Ongoing = 'ongoing';

    /** "Completed", "Candidate for graduation", "Ongoing" */
    public function label(): string
    {
        return match ($this) {
            self::Completed => 'Completed',
            self::Candidate => 'Candidate for graduation',
            self::Ongoing => 'Ongoing',
        };
    }
}
