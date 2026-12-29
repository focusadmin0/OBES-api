<?php

namespace App\Enums;

/**
 * faculty_availability.availability: unavailable is a hard rule for the conflict check, preferred a soft wish.
 */
enum Availability: string
{
    case Available = 'available';
    case Preferred = 'preferred';
    case Unavailable = 'unavailable';
}
