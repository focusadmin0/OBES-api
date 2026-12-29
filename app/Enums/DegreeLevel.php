<?php

namespace App\Enums;

/**
 * faculty_degrees.level: the faculty profile columns and the share of master's and doctoral holders (IQ-28).
 */
enum DegreeLevel: string
{
    case Bachelor = 'bachelor';
    case Master = 'master';
    case Doctorate = 'doctorate';

    /** "Bachelor's", "Master's", "Doctorate" */
    public function label(): string
    {
        return match ($this) {
            self::Bachelor => 'Bachelor\'s',
            self::Master => 'Master\'s',
            self::Doctorate => 'Doctorate',
        };
    }
}
