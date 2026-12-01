<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentStatus;
use App\Exceptions\PaymentGatewayException;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\ProfileUnlock;
use App\Services\Payments\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PaymentController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate(['status' => ['nullable', Rule::enum(PaymentStatus::class)]]);

        $payments = Payment::query()
            ->with(['user:id,name,email', 'targetUser:id,name'])
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('admin/Payments', [
            'payments' => $payments->through(fn (Payment $payment): array => [
                'id' => $payment->id,
                'buyer' => $payment->user?->only(['id', 'name', 'email']),
                'target' => $payment->targetUser?->only(['id', 'name']),
                'provider' => $payment->provider,
                'provider_reference' => $payment->provider_reference,
                'amount' => $payment->formattedAmount(),
                'status' => $payment->status->value,
                'failure_reason' => $payment->failure_reason,
                'refund_reason' => $payment->refund_reason,
                'created_at' => $payment->created_at?->toIso8601String(),
                'paid_at' => $payment->paid_at?->toIso8601String(),
                'refunded_at' => $payment->refunded_at?->toIso8601String(),
                'can_refund' => $payment->status === PaymentStatus::Succeeded,
            ]),
            'filters' => ['status' => $filters['status'] ?? ''],
        ]);
    }

    public function unlocks(): Response
    {
        $unlocks = ProfileUnlock::query()
            ->with(['user:id,name,email', 'targetUser:id,name'])
            ->latest()
            ->paginate(25);

        return Inertia::render('admin/Unlocks', [
            'unlocks' => $unlocks->through(fn (ProfileUnlock $unlock): array => [
                'id' => $unlock->id,
                'buyer' => $unlock->user->only(['id', 'name', 'email']),
                'target' => $unlock->targetUser->only(['id', 'name']),
                'payment_id' => $unlock->payment_id,
                'amount' => number_format($unlock->amount_minor / 100, 2).' '.$unlock->currency,
                'status' => $unlock->status->value,
                'created_at' => $unlock->created_at?->toIso8601String(),
                'revoked_at' => $unlock->revoked_at?->toIso8601String(),
            ]),
        ]);
    }

    public function refund(Request $request, Payment $payment, PaymentService $payments): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:250']]);

        try {
            $payments->refund($payment, $data['reason'], $request->user());
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Payment refunded and unlock revoked.')]);
        } catch (PaymentGatewayException $exception) {
            report($exception);
            Inertia::flash('toast', ['type' => 'error', 'message' => __('The refund could not be completed: :reason', ['reason' => $exception->getMessage()])]);
        }

        return back();
    }
}
