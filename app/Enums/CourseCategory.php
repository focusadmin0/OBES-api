<?php

namespace App\Enums;

/**
 * courses.category: groups the curriculum map and the program of study (IQ-11, IQ-14).
 */
enum CourseCategory: string
{
    case Math = 'math';
    case NaturalScience = 'natural_science';
    case BasicEngineering = 'basic_engineering';
    case Allied = 'allied';
    case Professional = 'professional';
    case Elective = 'elective';
    case NonTechnical = 'non_technical';
    case Institutional = 'institutional';

    public function label(): string
    {
        return match ($this) {
            self::Math => 'Mathematics',
            self::NaturalScience => 'Natural Science',
            self::BasicEngineering => 'Basic Engineering Sciences',
            self::Allied => 'Allied Courses',
            self::Professional => 'Professional Courses',
            self::Elective => 'Professional Electives',
            self::NonTechnical => 'Non-Technical Courses',
            self::Institutional => 'Institutional Courses',
        };
    }
}
