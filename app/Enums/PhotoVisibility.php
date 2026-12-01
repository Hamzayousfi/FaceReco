<?php

namespace App\Enums;

enum PhotoVisibility: string
{
    case Matches = 'matches';
    case Unlocked = 'unlocked';
    case Hidden = 'private';
}
