<?php

namespace App\Jobs;

use App\Models\Payment;
use App\Services\Payments\PaymentService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Returns the money when a second payment succeeds for an already unlocked profile.
 */
class RefundDuplicatePaymentJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $backoff = 60;

    public function __construct(public readonly string $paymentId)
    {
        $this->onQueue('payments');
    }

    public function handle(PaymentService $payments): void
    {
        $payment = Payment::query()->find($this->paymentId);

        if ($payment !== null) {
            $payments->refund($payment, 'Duplicate payment for an already unlocked profile.');
        }
    }
}
