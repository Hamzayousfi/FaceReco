<?php

namespace App\Http\Controllers;

use App\Exceptions\InvalidWebhookException;
use App\Exceptions\PaymentGatewayException;
use App\Services\Payments\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    /**
     * Receive a provider webhook. Authentication is the provider signature.
     */
    public function __invoke(Request $request, string $provider, PaymentService $payments): JsonResponse
    {
        $headers = collect($request->headers->all())
            ->mapWithKeys(fn (array $values, string $name): array => [strtolower($name) => (string) ($values[0] ?? '')])
            ->all();

        try {
            $outcome = $payments->handleWebhook($provider, $request->getContent(), $headers);
        } catch (InvalidWebhookException) {
            return response()->json(['error' => 'invalid_signature'], 400);
        } catch (PaymentGatewayException) {
            return response()->json(['error' => 'unknown_provider'], 404);
        }

        return response()->json(['status' => $outcome]);
    }
}
