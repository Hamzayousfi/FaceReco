<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserPhoto;
use App\Models\UserReport;
use App\Services\Moderation\UserModerationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(UserStatus::class)],
        ]);

        $users = User::query()
            ->with('profile:id,user_id,username,country')
            ->withCount(['photos', 'unlocks'])
            ->when($filters['search'] ?? null, fn ($query, string $search) => $query->where(fn ($query) => $query
                ->whereLike('email', "%{$search}%")
                ->orWhereLike('name', "%{$search}%")
                ->orWhereHas('profile', fn ($query) => $query->whereLike('username', "%{$search}%"))))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('admin/Users', [
            'users' => $users->through(fn (User $user): array => $this->present($user)),
            'filters' => ['search' => $filters['search'] ?? '', 'status' => $filters['status'] ?? ''],
        ]);
    }

    /**
     * Account overview. Biometric embeddings and photos are deliberately absent.
     */
    public function show(User $user): Response
    {
        $user->load('profile')->loadCount(['photos', 'unlocks', 'payments']);

        return Inertia::render('admin/UserDetail', [
            'user' => [
                ...$this->present($user),
                'suspension_reason' => $user->suspension_reason,
                'suspended_at' => $user->suspended_at?->toIso8601String(),
                'has_biometric_consent' => $user->hasBiometricConsent(),
                'payments_count' => $user->getAttribute('payments_count'),
                'photo_statuses' => $user->photos()->get()->map(fn (UserPhoto $photo): array => [
                    'id' => $photo->id,
                    'status' => $photo->status->value,
                    'failure_code' => $photo->failure_code,
                    'created_at' => $photo->created_at?->toIso8601String(),
                ]),
                'reports_received' => $user->hasMany(UserReport::class, 'reported_user_id')->count(),
            ],
        ]);
    }

    public function suspend(Request $request, User $user, UserModerationService $moderation): RedirectResponse
    {
        abort_if($user->is($request->user()), 422, 'You cannot suspend your own account.');
        abort_if($user->isAdministrator(), 422, 'Administrator accounts cannot be suspended here.');

        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);

        $moderation->suspend($user, $request->user(), $data['reason']);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Account suspended.')]);

        return back();
    }

    public function reinstate(Request $request, User $user, UserModerationService $moderation): RedirectResponse
    {
        $moderation->reinstate($user, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Account reinstated.')]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'username' => $user->profile?->username,
            'country' => $user->profile?->country,
            'role' => $user->role->value,
            'status' => $user->status->value,
            'email_verified' => $user->hasVerifiedEmail(),
            'photos_count' => $user->getAttribute('photos_count'),
            'unlocks_count' => $user->getAttribute('unlocks_count'),
            'last_active_at' => $user->last_active_at?->toIso8601String(),
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }
}
