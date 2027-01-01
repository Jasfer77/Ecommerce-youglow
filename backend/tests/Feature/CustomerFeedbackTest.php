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

    public function test_admin_can_soft_delete_pending_published_and_hidden_reviews(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'client']);
        $this->withSession(['admin_user_id' => $admin->id]);

        foreach (['Pending', 'Published', 'Hidden'] as $state) {
            $id = $this->post('/api/admin-feedback', [
                'customer_name' => $state,
                'photos' => [
                    UploadedFile::fake()->image('first.jpg'),
                    UploadedFile::fake()->image('second.png'),
                ],
            ], ['Accept' => 'application/json'])->assertCreated()->json('id');
            $review = CustomerFeedback::findOrFail($id);
            $review->update(['user_id' => $customer->id]);
            $url = "/api/admin-feedback/{$id}";
            if ($state !== 'Pending') {
                $this->patchJson($url, ['approved' => true])->assertOk();
                $this->getJson('/api/feedback')->assertJsonFragment(['id' => $id]);
            }
            if ($state === 'Hidden') {
                $this->patchJson($url, ['approved' => false])->assertOk();
            }

            $this->deleteJson($url)->assertNoContent();
            $this->deleteJson($url)->assertNotFound();
            $this->assertSoftDeleted($review);
            $this->assertDatabaseHas('customer_feedback', ['id' => $id, 'deleted_by' => $admin->id]);
            Storage::disk('local')->assertExists($review->photo_paths);
            $this->get("/api/feedback/{$id}/photos/0")->assertNotFound();
            $this->getJson('/api/feedback')->assertExactJson([]);
            $this->getJson('/api/feedback?all=1')->assertExactJson([]);
            $this->getJson('/api/admin-feedback')->assertExactJson([]);
        }
        $this->assertModelExists($customer);
    }

    public function test_customer_cannot_delete_a_review_by_id(): void
    {
        $customer = User::factory()->create(['role' => 'client']);
        $review = CustomerFeedback::create(['customer_name' => 'Customer', 'comment' => 'Review',
            'rating' => 0, 'user_id' => $customer->id, 'is_approved' => true]);
        $url = "/api/admin-feedback/{$review->id}";
        $this->deleteJson($url)->assertUnauthorized();
        $this->actingAs($customer)->deleteJson($url)->assertUnauthorized();
        $this->assertNotSoftDeleted($review);
    }
}
