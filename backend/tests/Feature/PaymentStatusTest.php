<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

class PaymentStatusTest extends TestCase
{
    public function test_status_tidak_membocorkan_kredensial(): void
    {
        config([
            'payment.driver' => 'ipaymu',
            'payment.gateways' => ['komerce' => false, 'ipaymu' => true],
            'ipaymu.va' => '0000001234567890',
            'ipaymu.api_key' => 'rahasia-sekali',
            'mengantar.api_key' => 'kunci-kurir-rahasia',
            'mengantar.webhook_secret' => 'secret-webhook-rahasia',
        ]);

        $response = $this->getJson('/api/v1/payment-status')->assertOk();

        $body = (string) $response->getContent();
        $this->assertStringNotContainsString('0000001234567890', $body);
        $this->assertStringNotContainsString('rahasia-sekali', $body);
        $this->assertStringNotContainsString('kunci-kurir-rahasia', $body);
        $this->assertStringNotContainsString('secret-webhook-rahasia', $body);

        $response->assertJsonPath('data.driver', 'ipaymu')
            ->assertJsonPath('data.ipaymu.enabled', true)
            ->assertJsonPath('data.komerce.enabled', false)
            ->assertJsonPath('data.shipping.provider', 'mengantar')
            ->assertJsonPath('data.shipping.configured', true)
            ->assertJsonPath('data.shipping.webhook_configured', true);
    }
}
