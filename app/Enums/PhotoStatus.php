<?php

namespace App\Enums;

enum PhotoStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Processed = 'processed';
    case Rejected = 'rejected';
    case Failed = 'failed';

    /**
     * Whether background processing has reached a final state.
     */
    public function isFinal(): bool
    {
        return in_array($this, [self::Processed, self::Rejected, self::Failed], true);
    }
}
