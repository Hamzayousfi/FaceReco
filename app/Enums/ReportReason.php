<?php

namespace App\Enums;

enum ReportReason: string
{
    case FakeProfile = 'fake_profile';
    case Harassment = 'harassment';
    case Spam = 'spam';
    case InappropriateContent = 'inappropriate_content';
    case Impersonation = 'impersonation';
    case Underage = 'underage';
    case Other = 'other';
}
