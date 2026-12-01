<?php

namespace App\Services\Moderation;

use App\Enums\UserStatus;
use App\Jobs\RefreshMatchesJob;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Matching\MatchEligibility;
use Illuminate\Support\Facades\DB;

class UserModerationService
{
    public function __construct(
        private readonly MatchEligibility $eligibility,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Suspend an account: sign it out everywhere and hide it from matching.
     */
    public function suspend(User $user, User $administrator, string $reason): void
    {
        $user->forceFill([
            'status' => UserStatus::Suspended,
            'suspended_at' => now(),
            'suspension_reason' => $reason,
            'remember_token' => null,
        ])->save();

        DB::table('sessions')->where('user_id', $user->id)->delete();
        $this->eligibility->sync($user);

        $this->audit->record('user.suspended', $user, ['reason' => $reason], $administrator);
    }

    public function reinstate(User $user, User $administrator): void
    {
        $user->forceFill(['status' => UserStatus::Active, 'suspended_at' => null, 'suspension_reason' => null])->save();

        $this->eligibility->sync($user);
        RefreshMatchesJob::dispatch($user->id);

        $this->audit->record('user.reinstated', $user, [], $administrator);
    }
}
