<?php

namespace Tests\Feature;

use App\Features\Payments\Providers\PaymentProviderInterface;
use App\Features\Payments\Providers\PaymentProviderResolver;
use App\Features\Payments\Providers\SandboxPaymentProvider;
use App\Features\Payments\Support\PaymentStatusMapper;
use Tests\TestCase;

class PaymentProviderPreparationTest extends TestCase
{
    public function test_resolver_returns_sandbox_provider(): void
    {
        $resolver = app(PaymentProviderResolver::class);

        config(['salo.payments.driver' => 'sandbox']);
        $provider = $resolver->resolve();
        $this->assertInstanceOf(PaymentProviderInterface::class, $provider);
        $this->assertInstanceOf(SandboxPaymentProvider::class, $provider);
        $this->assertSame('sandbox', $provider->name());
    }

    public function test_sandbox_provider_initiates_online_payment_metadata_without_fake_checkout_url(): void
    {
        $provider = app(SandboxPaymentProvider::class);

        $prepared = $provider->initiateOnlinePayment([
            'payment_reference' => 'SALO-PAY-TEST-001',
            'channel' => 'gcash',
            'amount' => '250.00',
            'currency' => 'PHP',
        ]);

        $this->assertSame('sandbox', $prepared['provider_name']);
        $this->assertNull($prepared['provider_payment_id']);
        $this->assertNull($prepared['provider_reference']);
        $this->assertNull($prepared['checkout_url']);
        $this->assertNull($prepared['expires_at']);
        $this->assertSame('requires_customer_action', $prepared['payment_status']);
        $this->assertSame('gcash', $prepared['meta']['channel']);
        $this->assertSame('sandbox', $prepared['meta']['provider']);
    }

    public function test_payment_status_mapper_maps_sandbox_statuses_and_rejects_unknown_statuses(): void
    {
        $this->assertSame('paid', PaymentStatusMapper::mapSandboxStatus('paid'));
        $this->assertSame('pending', PaymentStatusMapper::mapSandboxStatus('pending'));
        $this->assertSame('requires_customer_action', PaymentStatusMapper::mapSandboxStatus('requires_customer_action'));
        $this->assertSame('failed', PaymentStatusMapper::mapSandboxStatus('failed'));
        $this->assertNull(PaymentStatusMapper::mapSandboxStatus('MYSTERY_STATUS'));
        $this->assertSame('paid', app(SandboxPaymentProvider::class)->mapStatus('paid'));
        $this->assertNull(app(SandboxPaymentProvider::class)->mapStatus('unknown'));
    }

    public function test_sandbox_payment_configuration_keys_are_registered(): void
    {
        $this->assertSame('sandbox', config('salo.payments.driver'));
        $this->assertSame(['sandbox'], config('salo.payments.supported_drivers'));
    }
}
