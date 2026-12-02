<?php

namespace Tests\Feature;

use Tests\TestCase;

class LoginRateLimitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        app('cache')->flush();
    }

    public function test_login_attempts_are_isolated_by_account_portal_and_forwarded_visitor_ip(): void
    {
        $attempt = fn (string $email, string $portal, string $ip) => $this
            ->withServerVariables(['REMOTE_ADDR' => '10.0.0.10'])
            ->withHeaders([
                'X-Forwarded-For' => $ip,
                'X-YG-Portal' => $portal,
            ])
            ->postJson('/api/auth/login', [
                'email' => $email,
                'password' => 'incorrect-password',
            ]);

        for ($attemptNumber = 1; $attemptNumber <= 5; $attemptNumber++) {
            $attempt('shared@example.com', 'customer', '203.0.113.10')->assertStatus(422);
        }

        $attempt('shared@example.com', 'customer', '203.0.113.10')->assertStatus(429);
        $attempt('another@example.com', 'customer', '203.0.113.10')->assertStatus(422);
        $attempt('shared@example.com', 'admin', '203.0.113.10')->assertStatus(422);
        $attempt('shared@example.com', 'customer', '203.0.113.11')->assertStatus(422);
    }
}
