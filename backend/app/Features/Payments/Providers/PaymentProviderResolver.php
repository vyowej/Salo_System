<?php

namespace App\Features\Payments\Providers;

use InvalidArgumentException;
use RuntimeException;

class PaymentProviderResolver
{
    public function __construct(
        private readonly SandboxPaymentProvider $sandboxProvider,
        private readonly XenditPaymentProvider $xenditProvider,
    ) {}

    public function resolve(?string $driver = null): PaymentProviderInterface
    {
        return $this->sandboxProvider;
    }

    private function resolveXenditProvider(): XenditPaymentProvider
    {
        $this->xenditProvider->assertTestModeReady();

        return $this->xenditProvider;
    }
}
