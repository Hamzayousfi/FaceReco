<?php

namespace Tests\Feature\Moderation;

use App\Enums\ReportStatus;
use App\Jobs\RefreshMatchesJob;
use App\Models\AuditLog;
use App\Models\MatchingResult;
use App\Models\ProfileUnlock;
use App\Models\UserBlock;
use App\Models\UserReport;
use App\Services\Messaging\ConversationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesMatchableUsers;
use Tests\TestCase;

class BlockAndReportTest extends TestCase
{
    use CreatesMatchableUsers, RefreshDatabase;

    public function test_blocking_a_user_removes_the_match_for_both_people(): void
    {
        [$viewer, $target] = $this->matchedPair();

        $this->actingAs($viewer)->post(route('users.block', $target))->assertRedirect(route('matches.index'));

        $this->assertTrue($viewer->hasBlocked($target));
        $this->assertSame(0, MatchingResult::query()->count());
    }

    public function test_blocking_twice_does_not_create_duplicate_blocks(): void
    {
        [$viewer, $target] = $this->matchedPair();

        $this->actingAs($viewer)->post(route('users.block', $target));
        $this->actingAs($viewer)->post(route('users.block', $target));

        $this->assertSame(1, UserBlock::query()->count());
    }

    public function test_users_cannot_block_themselves(): void
    {
        $user = $this->onboardedUser();

        $this->actingAs($user)->post(route('users.block', $user))->assertStatus(422);

        $this->assertSame(0, UserBlock::query()->count());
    }

    public function test_unblocking_removes_only_the_users_own_block_and_refreshes_matches(): void
    {
        Queue::fake([RefreshMatchesJob::class]);
        [$viewer, $target] = $this->matchedPair();
        UserBlock::query()->create(['blocker_id' => $viewer->id, 'blocked_id' => $target->id]);
        UserBlock::query()->create(['blocker_id' => $target->id, 'blocked_id' => $viewer->id]);

        $this->actingAs($viewer)->delete(route('users.unblock', $target));

        $this->assertFalse($viewer->hasBlocked($target));
        $this->assertTrue($target->hasBlocked($viewer));
        Queue::assertPushed(RefreshMatchesJob::class);
    }

    public function test_a_profile_can_be_reported(): void
    {
        [$viewer, $target] = $this->matchedPair();

        $this->actingAs($viewer)
            ->post(route('users.report', $target), ['reason' => 'fake_profile', 'details' => 'Uses a celebrity photo.'])
            ->assertSessionHasNoErrors();

        $report = UserReport::query()->sole();

        $this->assertSame([$viewer->id, $target->id], [$report->reporter_id, $report->reported_user_id]);
        $this->assertSame(['fake_profile', 'Uses a celebrity photo.', ReportStatus::Open], [$report->reason->value, $report->details, $report->status]);
    }

    public function test_a_report_needs_a_valid_reason(): void
    {
        [$viewer, $target] = $this->matchedPair();

        $this->actingAs($viewer)->post(route('users.report', $target), ['reason' => 'because'])->assertSessionHasErrors('reason');

        $this->assertSame(0, UserReport::query()->count());
    }

    public function test_users_cannot_report_themselves(): void
    {
        $user = $this->onboardedUser();

        $this->actingAs($user)->post(route('users.report', $user), ['reason' => 'spam'])->assertStatus(422);
    }

    public function test_a_received_message_can_be_reported(): void
    {
        [$viewer, $target] = $this->matchedPair();
        ProfileUnlock::factory()->create(['user_id' => $target->id, 'target_user_id' => $viewer->id]);
        $conversation = app(ConversationService::class)->start($target, $viewer);
        $message = app(ConversationService::class)->send($conversation, $target, 'Rude message');

        $this->actingAs($viewer)->post(route('users.report', $target), ['reason' => 'harassment', 'message_id' => $message->id])->assertSessionHasNoErrors();

        $this->assertSame($message->id, UserReport::query()->sole()->message_id);
    }

    public function test_a_message_from_someone_elses_conversation_cannot_be_attached_to_a_report(): void
    {
        [$viewer, $target] = $this->matchedPair();
        [$other, $otherTarget] = $this->matchedPair();
        ProfileUnlock::factory()->create(['user_id' => $other->id, 'target_user_id' => $otherTarget->id]);
        $conversation = app(ConversationService::class)->start($other, $otherTarget);
        $message = app(ConversationService::class)->send($conversation, $other, 'Private message');

        $this->actingAs($viewer)->post(route('users.report', $other), ['reason' => 'harassment', 'message_id' => $message->id])->assertNotFound();

        $this->assertSame(0, UserReport::query()->count());
    }

    public function test_an_account_reported_by_several_people_is_flagged_for_review(): void
    {
        $reported = $this->onboardedUser();

        foreach (range(1, 3) as $ignored) {
            $this->actingAs($this->onboardedUser())->post(route('users.report', $reported), ['reason' => 'spam']);
        }

        $this->assertSame(1, AuditLog::query()->where('action', 'abuse.report_threshold_reached')->where('subject_id', $reported->id)->count());
    }

    public function test_reporting_is_rate_limited(): void
    {
        config(['facematch.abuse.reports_per_day' => 1]);
        [$viewer, $target] = $this->matchedPair();

        $this->actingAs($viewer)->post(route('users.report', $target), ['reason' => 'spam'])->assertRedirect();
        $this->actingAs($viewer)->post(route('users.report', $target), ['reason' => 'spam'])->assertTooManyRequests();
    }
}
