<?php

namespace App\Enums;

/**
 * course_prerequisites.type: before the course, or at the same time.
 */
enum PrerequisiteType: string
{
    case Prerequisite = 'prerequisite';
    case Corequisite = 'corequisite';
}
