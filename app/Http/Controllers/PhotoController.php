<?php

namespace App\Http\Controllers;

use App\Enums\PhotoStatus;
use App\Http\Requests\StorePhotoRequest;
use App\Jobs\ProcessPhotoJob;
use App\Models\UserPhoto;
use App\Services\Photos\PhotoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PhotoController extends Controller
{
    public function __construct(private readonly PhotoService $photos) {}

    public function index(Request $request): Response
    {
        return Inertia::render('photos/Index', [
            'photos' => $request->user()->photos()->latest()->get()->map(fn (UserPhoto $photo): array => [
                'id' => $photo->id,
                'url' => $this->photos->temporaryUrl($photo),
                'status' => $photo->status->value,
                'failure_message' => $photo->failure_message,
                'is_primary' => $photo->is_primary,
                'created_at' => $photo->created_at?->toIso8601String(),
            ]),
            'consent_granted' => $request->user()->hasBiometricConsent(),
            'limits' => [
                'max_photos' => (int) config('facematch.photos.max_per_user'),
                'max_kilobytes' => (int) config('facematch.photos.max_kilobytes'),
                'min_dimension' => (int) config('facematch.photos.min_dimension'),
            ],
        ]);
    }

    public function store(StorePhotoRequest $request): RedirectResponse
    {
        $this->photos->store($request->user(), $request->file('photo'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Photo uploaded. We are analysing it now.')]);

        return to_route('photos.index');
    }

    public function primary(UserPhoto $photo): RedirectResponse
    {
        Gate::authorize('manage', $photo);

        abort_unless($photo->status === PhotoStatus::Processed, 422, 'Only processed photos can be used for matching.');

        $this->photos->makePrimary($photo);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Matching photo updated.')]);

        return to_route('photos.index');
    }

    public function retry(UserPhoto $photo): RedirectResponse
    {
        Gate::authorize('manage', $photo);

        abort_unless(in_array($photo->status, [PhotoStatus::Failed, PhotoStatus::Pending], true), 422, 'This photo cannot be re-processed.');

        $photo->update(['status' => PhotoStatus::Pending, 'failure_code' => null, 'failure_message' => null]);
        ProcessPhotoJob::dispatch($photo->id);

        return to_route('photos.index');
    }

    public function destroy(UserPhoto $photo): RedirectResponse
    {
        Gate::authorize('manage', $photo);

        $this->photos->delete($photo);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Photo deleted.')]);

        return to_route('photos.index');
    }
}
