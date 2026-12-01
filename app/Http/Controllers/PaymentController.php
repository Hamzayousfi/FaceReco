<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Exceptions\PaymentGatewayException;
use App\Models\Payment;
use App\Services\Payments\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PaymentController extends Controller
{
    /**
     * The user's payment history.
     */
    public function index(Request $request): Response
    {
        $payments = $request->user()->payments()->latest()->paginate(20);

        return Inertia::render('payments/Index', [
            'payments' => $payments->through(fn (Payment $payment): array => $this->present($payment)),
        ]);
    }

    /**
     * Landing page after the hosted checkout. The redirect itself proves
     * nothing: the state shown here comes from the provider, asked server-side.
     */
    public function result(Request $request, Payment $payment, PaymentService $payments): Response
    {
        Gate::authorize('view', $payment);

        if ($payment->status->isOpen()) {
            try {
                $payment = $payments->verify($payment);
            } catch (PaymentGatewayException $exception) {
                report($exception);
            }
        }

        return Inertia::render('payments/Result', [
            'payment' => $this->present($payment),
            'cancelled' => $request->boolean('cancelled') && $payment->status !== PaymentStatus::Succeeded,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Payment $payment): array
    {
        return [
            'id' => $payment->id,
            'status' => $payment->status->value,
            'amount' => $payment->formattedAmount(),
            'provider' => $payment->provider,
            'failure_reason' => $payment->failure_reason,
            'target_user_id' => $payment->target_user_id,
            'created_at' => $payment->created_at?->toIso8601String(),
            'paid_at' => $payment->paid_at?->toIso8601String(),
            'refunded_at' => $payment->refunded_at?->toIso8601String(),
        ];
    }
}
