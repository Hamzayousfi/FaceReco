<?php

namespace App\Enums;

enum ContactMethod: string
{
    case InApp = 'in_app';
    case Email = 'email';
    case Phone = 'phone';
    case Instagram = 'instagram';
    case Telegram = 'telegram';
    case Other = 'other';
}
