<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ConsentType;
use App\Enums\PaymentStatus;
use App\Enums\PhotoStatus;
use App\Enums\ReportStatus;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\MatchingResult;
use App\Models\Payment;
use App\Models\ProfileUnlock;
use App\Models\User;
use App\Models\UserConsent;
use App\Models\UserPhoto;
use App\Models\UserReport;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        $revenue = Payment::query()
            ->where('status', PaymentStatus::Succeeded)
            ->selectRaw('currency, sum(amount_minor) as total_minor')
            ->groupBy('currency')
            ->pluck('total_minor', 'currency')
            ->map(fn (mixed $minor, string $currency): string => number_format(((int) $minor) / 100, 2).' '.$currency)
            ->values()
            ->all();

        return Inertia::render('admin/Dashboard', [
            'stats' => [
                'total_users' => User::query()->count(),
                'active_users' => User::query()->where('last_active_at', '>=', now()->subDays(30))->count(),
                'suspended_users' => User::query()->where('status', UserStatus::Suspended)->count(),
                'opted_in_users' => UserConsent::query()
                    ->where('type', ConsentType::BiometricMatching)
                    ->whereNull('withdrawn_at')
                    ->distinct()
                    ->count('user_id'),
                'photos_processed' => UserPhoto::query()->where('status', PhotoStatus::Processed)->count(),
                'photos_failed' => UserPhoto::query()->whereIn('status', [PhotoStatus::Failed, PhotoStatus::Rejected])->count(),
                'photos_in_progress' => UserPhoto::query()->whereIn('status', [PhotoStatus::Pending, PhotoStatus::Processing])->count(),
                'matches' => intdiv(MatchingResult::query()->count(), 2),
                'unlocks' => ProfileUnlock::query()->active()->count(),
                'revenue' => $revenue,
                'payment_failures' => Payment::query()->where('status', PaymentStatus::Failed)->count(),
                'refunds' => Payment::query()->where('status', PaymentStatus::Refunded)->count(),
                'open_reports' => UserReport::query()->whereIn('status', [ReportStatus::Open, ReportStatus::Reviewing])->count(),
                'reported_accounts' => UserReport::query()
                    ->whereIn('status', [ReportStatus::Open, ReportStatus::Reviewing])
                    ->distinct()
                    ->count('reported_user_id'),
            ],
        ]);
    }
}
