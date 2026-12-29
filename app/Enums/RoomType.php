<?php

namespace App\Enums;

/**
 * rooms.room_type: lab classes go only in lab rooms.
 */
enum RoomType: string
{
    case Lecture = 'lecture';
    case Lab = 'lab';
    case Special = 'special';
}
