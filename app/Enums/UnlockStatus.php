<?php

namespace App\Enums;

enum UnlockStatus: string
{
    case Active = 'active';
    case Revoked = 'revoked';
    case Refunded = 'refunded';
}
