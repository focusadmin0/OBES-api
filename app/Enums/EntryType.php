<?php

namespace App\Enums;

/**
 * students.entry_type: admission reports (IQ-23).
 */
enum EntryType: string
{
    case Freshman = 'freshman';
    case Shiftee = 'shiftee';
    case Transferee = 'transferee';
}
