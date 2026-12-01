<?php

namespace App\Services\Privacy;

use App\Models\Conversation;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Photos\PhotoService;
use Illuminate\Support\Facades\DB;

class AccountDeletionService
{
    public function __construct(
        private readonly PhotoService $photos,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Permanently delete an account and everything derived from it.
     *
     * Payment rows are kept for accounting with their user references nulled;
     * every other record is removed by cascading foreign keys.
     */
    public function delete(User $user): void
    {
        $paths = $user->photos()->get()->all();

        DB::transaction(function () use ($user): void {
            Conversation::query()->forUser($user)->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            DB::table('notifications')->where('notifiable_id', $user->id)->delete();

            $this->audit->record('account.deleted', null, ['role' => $user->role->value], $user);

            $user->delete();
        });

        foreach ($paths as $photo) {
            $this->photos->deleteFiles($photo);
        }
    }
}
