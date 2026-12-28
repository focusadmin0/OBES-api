<?php

namespace App\Enums;

enum UserType: string
{
    case Staff = 'staff';
    case Faculty = 'faculty';
    case Student = 'student';
}
