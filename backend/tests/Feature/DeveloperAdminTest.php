<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\SupportMessageNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class DeveloperAdminTest extends TestCase
{
    use DatabaseTransactions;

    public function test_developer_account_is_hidden_from_the_administrator_directory(): void
    {
        $owner = User::where('role', 'admin')->where('is_developer', false)->firstOrFail();
        $developer = User::create([
            'name' => 'Developer Administrator',
            'email' => 'developer-test@example.com',
            'role' => 'admin',
            'is_developer' => true,
            'password' => Hash::make('TestingOnly!123'),
        ]);

        $this->actingAs($owner)
            ->getJson('/api/admins')
            ->assertOk()
            ->assertJsonMissing(['email' => $developer->email]);
    }

    public function test_developer_account_does_not_receive_routine_store_notifications(): void
    {
        Notification::fake();
        $customer = User::where('role', 'client')->firstOrFail();
        $owner = User::where('role', 'admin')->where('is_developer', false)->firstOrFail();
        $developer = User::create([
            'name' => 'Developer Administrator',
            'email' => 'developer-notify-test@example.com',
            'role' => 'admin',
            'is_developer' => true,
            'password' => Hash::make('TestingOnly!123'),
        ]);

        $this->actingAs($customer)
            ->postJson('/api/messages', ['text' => 'Please help with this order.'])
            ->assertCreated();

        Notification::assertSentTo($owner, SupportMessageNotification::class);
        Notification::assertNotSentTo($developer, SupportMessageNotification::class);
    }
}
