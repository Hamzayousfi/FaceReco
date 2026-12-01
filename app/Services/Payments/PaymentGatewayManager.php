<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGatewayInterface;
use App\Exceptions\PaymentGatewayException;
use App\Services\Payments\Gateways\SandboxGateway;
use App\Services\Payments\Gateways\StripeGateway;
use Illuminate\Contracts\Container\Container;

/**
 * Resolves payment gateways by provider key. Add a provider by implementing
 * PaymentGatewayInterface and registering it here.
 */
class PaymentGatewayManager
{
    /**
     * @var array<string, class-string<PaymentGatewayInterface>>
     */
    private const array GATEWAYS = [
        'sandbox' => SandboxGateway::class,
        'stripe' => StripeGateway::class,
    ];

    public function __construct(private readonly Container $container) {}

    public function default(): PaymentGatewayInterface
    {
        return $this->gateway((string) config('facematch.payments.provider'));
    }

    public function gateway(string $provider): PaymentGatewayInterface
    {
        if (! isset(self::GATEWAYS[$provider])) {
            throw new PaymentGatewayException("Unsupported payment provider [{$provider}].");
        }

        if ($provider === 'sandbox' && $this->container->make('app')->isProduction()) {
            throw new PaymentGatewayException('The sandbox payment gateway cannot be used in production.');
        }

        return $this->container->make(self::GATEWAYS[$provider]);
    }
}
