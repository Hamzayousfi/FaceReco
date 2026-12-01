<?php

namespace App\Services\Moderation;

use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Models\Message;
use App\Models\User;
use App\Models\UserReport;
use App\Services\Audit\AuditLogger;

class ReportService
{
    /**
     * Distinct reporters within a week after which an account is flagged for urgent review.
     */
    private const int FLAG_THRESHOLD = 3;

    public function __construct(private readonly AuditLogger $audit) {}

    public function report(User $reporter, User $reported, ReportReason $reason, ?string $details = null, ?Message $message = null): UserReport
    {
        $report = UserReport::query()->create([
            'reporter_id' => $reporter->id,
            'reported_user_id' => $reported->id,
            'message_id' => $message?->id,
            'reason' => $reason,
            'details' => $details,
            'status' => ReportStatus::Open,
        ]);

        $distinctReporters = UserReport::query()
            ->where('reported_user_id', $reported->id)
            ->where('created_at', '>=', now()->subWeek())
            ->distinct()
            ->count('reporter_id');

        if ($distinctReporters === self::FLAG_THRESHOLD) {
            $this->audit->record('abuse.report_threshold_reached', $reported, ['distinct_reporters' => $distinctReporters], $reporter);
        }

        return $report;
    }

    public function resolve(UserReport $report, User $administrator, ReportStatus $status, ?string $note = null): void
    {
        $report->update([
            'status' => $status,
            'resolved_by' => $administrator->id,
            'resolution_note' => $note,
            'resolved_at' => in_array($status, [ReportStatus::Resolved, ReportStatus::Dismissed], true) ? now() : null,
        ]);

        $this->audit->record('report.'.$status->value, $report, [], $administrator);
    }
}
