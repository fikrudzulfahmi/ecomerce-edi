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
        ]);

        $response = $this->getJson('/api/v1/payment-status')->assertOk();

        $body = $response->getContent();
        $this->assertStringNotContainsString('0000001234567890', (string) $body);
        $this->assertStringNotContainsString('rahasia-sekali', (string) $body);

        $response->assertJsonPath('data.driver', 'ipaymu')
            ->assertJsonPath('data.ipaymu.enabled', true)
            ->assertJsonPath('data.komerce.enabled', false);
    }
}
