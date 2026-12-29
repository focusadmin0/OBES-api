<?php

namespace App\Enums;

/**
 * students.status: only enrolled students get a schedule.
 */
enum StudentStatus: string
{
    case Enrolled = 'enrolled';
    case Inactive = 'inactive';
    case Graduated = 'graduated';
}
