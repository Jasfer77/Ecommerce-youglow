<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RateLimitIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_notification_polling_does_not_consume_admin_review_uploads(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->withHeader('X-YG-Portal', 'admin')->withSession(['admin_user_id' => $admin->id]);
        for ($i = 0; $i < 12; $i++) {
            $this->getJson('/api/notifications/state')->assertOk();
        }
        $review = ['customer_name' => 'Test customer', 'comment' => 'Helpful service'];
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/admin-feedback', $review)->assertCreated();
        }
        $this->postJson('/api/admin-feedback', $review)->assertTooManyRequests();
        $this->getJson('/api/notifications/state')->assertOk();
    }

    public function test_csrf_requests_do_not_consume_registration_attempts(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->getJson('/csrf-token')->assertOk();
        }
        $this->postJson('/api/auth/register')->assertUnprocessable();
    }

    public function test_successful_login_does_not_consume_failed_attempt_allowance(): void
    {
        $customer = User::factory()->create(['role' => 'client']);
        $this->withHeader('X-YG-Portal', 'customer');
        $login = '/api/auth/login';
        for ($i = 0; $i < 6; $i++) {
            $this->postJson($login, ['email' => $customer->email, 'password' => 'password'])->assertOk();
        }
        for ($i = 0; $i < 5; $i++) {
            $this->postJson($login, ['email' => $customer->email, 'password' => 'wrong'])->assertUnprocessable();
        }
        $this->postJson($login, ['email' => $customer->email, 'password' => 'wrong'])->assertTooManyRequests();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->withHeader('X-YG-Portal', 'admin')
            ->postJson($login, ['email' => $admin->email, 'password' => 'password'])->assertOk();
    }
}
