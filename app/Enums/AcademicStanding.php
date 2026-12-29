<?php

namespace App\Enums;

/**
 * students.academic_standing: retention policy reports (IQ-22).
 */
enum AcademicStanding: string
{
    case Regular = 'regular';
    case Irregular = 'irregular';
    case Probation1 = 'probation_1';
    case Probation2 = 'probation_2';

    /** "Regular", "Irregular", "Probation 1", "Probation 2" */
    public function label(): string
    {
        return match ($this) {
            self::Regular => 'Regular',
            self::Irregular => 'Irregular',
            self::Probation1 => 'Probation 1',
            self::Probation2 => 'Probation 2',
        };
    }
}
