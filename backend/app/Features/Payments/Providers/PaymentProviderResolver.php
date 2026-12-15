<?php

namespace App\Features\Payments\Providers;

use InvalidArgumentException;
use RuntimeException;

class PaymentProviderResolver
{
    public function __construct(
        private readonly SandboxPaymentProvider $sandboxProvider,
    ) {}

    public function resolve(?string $driver = null): PaymentProviderInterface
    {
        return $this->sandboxProvider;
    }
}
