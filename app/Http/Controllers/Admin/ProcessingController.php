<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PhotoStatus;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessPhotoJob;
use App\Models\UserPhoto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * AI processing jobs and matching errors. Shows processing metadata only:
 * never photos or embeddings.
 */
class ProcessingController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate(['status' => ['nullable', Rule::enum(PhotoStatus::class)]]);

        $photos = UserPhoto::query()
            ->with('user:id,name,email')
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->latest('updated_at')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('admin/Processing', [
            'jobs' => $photos->through(fn (UserPhoto $photo): array => [
                'photo_id' => $photo->id,
                'user' => $photo->user->only(['id', 'name', 'email']),
                'status' => $photo->status->value,
                'failure_code' => $photo->failure_code,
                'attempts' => $photo->processing_attempts,
                'uploaded_at' => $photo->created_at?->toIso8601String(),
                'processed_at' => $photo->processed_at?->toIso8601String(),
                'can_retry' => in_array($photo->status, [PhotoStatus::Failed, PhotoStatus::Pending, PhotoStatus::Processing], true),
            ]),
            'filters' => ['status' => $filters['status'] ?? ''],
            'failed_jobs' => DB::table('failed_jobs')
                ->latest('failed_at')
                ->limit(20)
                ->get(['uuid', 'queue', 'payload', 'exception', 'failed_at'])
                ->map(fn (object $job): array => [
                    'uuid' => $job->uuid,
                    'queue' => $job->queue,
                    'job' => json_decode($job->payload, true)['displayName'] ?? 'Unknown job',
                    'error' => str($job->exception)->before("\n")->limit(200)->toString(),
                    'failed_at' => Carbon::parse($job->failed_at)->toIso8601String(),
                ]),
        ]);
    }

    public function retry(UserPhoto $photo): RedirectResponse
    {
        abort_if($photo->status === PhotoStatus::Processed || $photo->status === PhotoStatus::Rejected, 422, 'This photo does not need re-processing.');

        $photo->update(['status' => PhotoStatus::Pending, 'failure_code' => null, 'failure_message' => null]);
        ProcessPhotoJob::dispatch($photo->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Photo queued for processing.')]);

        return back();
    }
}
