<?php

namespace App\Enums;

/**
 * faculty_trainings.level (IQ-31).
 */
enum TrainingLevel: string
{
    case Local = 'local';
    case National = 'national';
    case International = 'international';
}
