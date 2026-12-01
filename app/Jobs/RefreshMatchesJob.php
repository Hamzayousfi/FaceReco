<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Matching\MatchingService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RefreshMatchesJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $uniqueFor = 300;

    public function __construct(public readonly string $userId)
    {
        $this->onQueue('matching');
    }

    public function uniqueId(): string
    {
        return $this->userId;
    }

    public function handle(MatchingService $matching): void
    {
        $user = User::query()->find($this->userId);

        if ($user !== null) {
            $matching->refreshFor($user);
        }
    }
}
