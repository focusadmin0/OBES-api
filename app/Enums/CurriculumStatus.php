<?php

namespace App\Enums;

/**
 * curricula.status: only active curricula generate class offerings.
 */
enum CurriculumStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Retired = 'retired';
}
