<?php

namespace App\Services\Moderation;

use App\Jobs\RefreshMatchesJob;
use App\Models\User;
use App\Models\UserBlock;
use App\Services\Matching\MatchingService;

class BlockService
{
    public function __construct(private readonly MatchingService $matching) {}

    public function block(User $blocker, User $blocked): void
    {
        if ($blocker->is($blocked)) {
            return;
        }

        UserBlock::query()->firstOrCreate(['blocker_id' => $blocker->id, 'blocked_id' => $blocked->id]);

        $this->matching->forgetPair($blocker->id, $blocked->id);
    }

    public function unblock(User $blocker, User $blocked): void
    {
        UserBlock::query()->where(['blocker_id' => $blocker->id, 'blocked_id' => $blocked->id])->delete();

        RefreshMatchesJob::dispatch($blocker->id);
    }
}
