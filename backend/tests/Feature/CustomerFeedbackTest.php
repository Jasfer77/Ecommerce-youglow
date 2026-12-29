<?php

namespace Tests\Feature;

use App\Models\CustomerFeedback;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CustomerFeedbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_upload_multiple_review_photos_and_publish_the_review(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $review = $this->withSession(['admin_user_id' => $admin->id])
            ->post('/api/admin-feedback', [
                'customer_name' => 'Mia S.',
                'photos' => [
                    UploadedFile::fake()->image('delivery.jpg'),
                    UploadedFile::fake()->image('products.png'),
                ],
            ], ['Accept' => 'application/json'])->assertCreated();
        $feedback = CustomerFeedback::findOrFail($review->json('id'));
        $this->assertCount(2, $feedback->photo_paths);
        Storage::disk('local')->assertExists($feedback->photo_paths);
        $this->getJson('/api/feedback')->assertJsonMissing(['customer' => 'Mia S.']);

        $this->patchJson("/api/admin-feedback/{$feedback->id}", ['approved' => true])->assertOk();
        $this->getJson('/api/feedback')->assertJsonPath('0.customer', 'Mia S.')
            ->assertJsonCount(2, '0.photos');
        $this->get("/api/feedback/{$feedback->id}/photos/0")->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private');

        $this->patchJson("/api/admin-feedback/{$feedback->id}", ['approved' => false])
            ->assertOk()->assertJsonPath('approved', false);
        $this->getJson('/api/feedback')->assertJsonMissing(['customer' => 'Mia S.']);
        $this->flushSession();
        $this->get("/api/feedback/{$feedback->id}/photos/0")->assertForbidden();
    }

    public function test_customer_can_no_longer_submit_feedback(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'client']));
        $this->postJson('/api/feedback', ['comment' => 'A review'])->assertStatus(405);
        $this->postJson('/api/admin-feedback', ['comment' => 'A review'])->assertUnauthorized();
    }
}
