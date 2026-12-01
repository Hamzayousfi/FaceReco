<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReportStatus;
use App\Http\Controllers\Controller;
use App\Models\UserReport;
use App\Services\Moderation\ReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(ReportStatus::class)],
            'type' => ['nullable', Rule::in(['profile', 'message'])],
        ]);

        $reports = UserReport::query()
            ->with(['reporter:id,name,email', 'reportedUser:id,name,email,status', 'message:id,body,created_at'])
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when(($filters['type'] ?? null) === 'message', fn ($query) => $query->whereNotNull('message_id'))
            ->when(($filters['type'] ?? null) === 'profile', fn ($query) => $query->whereNull('message_id'))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('admin/Reports', [
            'reports' => $reports->through(fn (UserReport $report): array => [
                'id' => $report->id,
                'type' => $report->message_id === null ? 'profile' : 'message',
                'reason' => $report->reason->value,
                'details' => $report->details,
                'status' => $report->status->value,
                'reporter' => $report->reporter?->only(['id', 'name', 'email']),
                'reported_user' => [
                    'id' => $report->reportedUser->id,
                    'name' => $report->reportedUser->name,
                    'email' => $report->reportedUser->email,
                    'status' => $report->reportedUser->status->value,
                ],
                'message_body' => $report->message?->body,
                'resolution_note' => $report->resolution_note,
                'created_at' => $report->created_at?->toIso8601String(),
                'resolved_at' => $report->resolved_at?->toIso8601String(),
            ]),
            'filters' => ['status' => $filters['status'] ?? '', 'type' => $filters['type'] ?? ''],
        ]);
    }

    public function update(Request $request, UserReport $report, ReportService $reports): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(ReportStatus::class)],
            'resolution_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $reports->resolve(
            $report,
            $request->user(),
            ReportStatus::from($data['status']),
            array_key_exists('resolution_note', $data) ? $data['resolution_note'] : $report->resolution_note,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Report updated.')]);

        return back();
    }
}
