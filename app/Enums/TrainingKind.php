<?php

namespace App\Enums;

/**
 * faculty_trainings.kind (IQ-31).
 */
enum TrainingKind: string
{
    case Seminar = 'seminar';
    case Workshop = 'workshop';
    case Congress = 'congress';
    case Training = 'training';
}
