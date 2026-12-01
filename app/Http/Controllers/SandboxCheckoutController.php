<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Services\Payments\Gateways\SandboxGateway;
use App\Services\Payments\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Stand-in for a provider's hosted checkout page during local development.
 * The routes are only registered when the sandbox gateway is active.
 */
class SandboxCheckoutController extends Controller
{
    public function show(Payment $payment): Response|RedirectResponse
    {
        Gate::authorize('view', $payment);

        if (! $payment->status->isOpen() || $payment->provider !== 'sandbox') {
            return to_route('payments.return', $payment);
        }

        return Inertia::render('payments/SandboxCheckout', [
            'payment' => ['id' => $payment->id, 'amount' => $payment->formattedAmount()],
        ]);
    }

    /**
     * Simulate the shopper's decision, then deliver the provider's signed
     * webhook through the same handler real providers use.
     */
    public function update(Request $request, Payment $payment, SandboxGateway $gateway, PaymentService $payments): RedirectResponse
    {
        Gate::authorize('view', $payment);
        abort_unless($payment->provider === 'sandbox', 404);

        $approved = $request->validate(['outcome' => ['required', 'in:approve,decline']])['outcome'] === 'approve';

        if ($payment->status->isOpen()) {
            $webhook = $gateway->simulateOutcome($payment, $approved);
            $payments->handleWebhook('sandbox', $webhook['payload'], $webhook['headers']);
        }

        return to_route('payments.return', $payment);
    }
}
