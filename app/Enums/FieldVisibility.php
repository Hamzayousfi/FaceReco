<?php

namespace App\Enums;

enum FieldVisibility: string
{
    case Everyone = 'public';
    case Unlocked = 'unlocked';
    case Hidden = 'hidden';
}
