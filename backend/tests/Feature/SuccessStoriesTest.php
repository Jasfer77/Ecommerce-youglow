<?php

namespace Tests\Feature;

use App\Models\SuccessStory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SuccessStoriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_manage_and_publish_stories(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        $this->withSession(['admin_user_id' => $admin->id]);
        $base = '/api/admin-success-stories';
        $this->post($base, ['images' => [
            UploadedFile::fake()->image('first.jpg', 250, 500),
            UploadedFile::fake()->image('second.png'),
        ]], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('count', 2);
        [$first, $second] = SuccessStory::orderBy('id')->get();
        $this->assertSame($admin->id, $first->created_by);
        $disk = Storage::disk('public');
        $disk->assertExists([$first->image_path, $second->image_path]);
        $this->assertSame([250, 500], array_slice(getimagesizefromstring($disk->get($first->image_path)), 0, 2));
        $this->getJson('/api/success-stories')->assertExactJson([]);
        $this->get("/api/success-stories/{$first->id}/image")->assertNotFound();
        $this->get("$base/{$first->id}/image")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->getJson($base)->assertJsonCount(2)->assertJsonPath('0.published', false);

        $this->patchJson("$base/{$first->id}/publish", ['published' => true])->assertNoContent();
        $this->getJson('/api/success-stories')->assertJsonCount(1)
            ->assertJsonPath('0.title', 'Customer success story');
        $this->patchJson("$base/{$first->id}/publish", ['published' => false])->assertNoContent();
        $this->patchJson("$base/{$second->id}", ['title' => "Story {$second->id}", 'alt_text' => 'Customer testimonial'])
            ->assertNoContent();
        $this->patchJson("$base/publish-selected", ['ids' => [$first->id, $second->id + 1000]])->assertUnprocessable();
        $this->getJson('/api/success-stories')->assertExactJson([]);
        $this->patchJson("$base/publish-selected", ['ids' => [$first->id, $second->id]])
            ->assertOk()->assertJsonPath('count', 2);
        $this->patchJson("$base/{$second->id}/move", ['direction' => 'up'])->assertNoContent();
        $this->getJson('/api/success-stories')->assertJsonPath('0.title', "Story {$second->id}")
            ->assertJsonMissing(['permissionReference' => 'Private permission record']);
        $this->get("/api/success-stories/{$first->id}/image")->assertOk();
        $this->patchJson("$base/{$second->id}/publish", ['published' => false])->assertNoContent();
        $this->get("/api/success-stories/{$second->id}/image")->assertNotFound();
        $this->post("$base/{$first->id}/image", ['image' => UploadedFile::fake()->image('replacement.png')])
            ->assertNoContent();
        $disk->assertMissing($first->image_path);
        $first->refresh();
        $this->assertFalse($first->is_published);
        $this->assertNull($first->advertising_reviewed_at);
        $this->deleteJson("$base/{$first->id}")->assertNoContent();
        $disk->assertMissing($first->image_path);
        $this->assertModelMissing($first);
    }

    public function test_upload_is_admin_only_and_rejects_invalid_images(): void
    {
        $base = '/api/admin-success-stories';
        $this->postJson($base)->assertUnauthorized();
        $this->patchJson("$base/publish-selected", ['ids' => [1]])->assertUnauthorized();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->withSession(['admin_user_id' => $admin->id]);
        $this->post($base, ['images' => [
            UploadedFile::fake()->createWithContent('fake.jpg', '<?php echo "not an image";'),
            UploadedFile::fake()->image('large.jpg')->size(5121),
        ]], ['Accept' => 'application/json'])->assertUnprocessable()
            ->assertJsonValidationErrors(['images.0', 'images.1']);
        $this->assertDatabaseCount('success_stories', 0);
    }

    public function test_webp_upload_preserves_proportions_on_the_configured_image_processor(): void
    {
        if (! (gd_info()['WebP Support'] ?? false)) {
            $this->markTestSkipped('This PHP GD build lacks WebP. The admin UI converts WebP before upload.');
        }
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        $webp = base64_decode('UklGRiQAAABXRUJQVlA4IBgAAAAwAQCdASoDAAcAAUAmJaQAA3AA/vz0AAA=');
        $this->withSession(['admin_user_id' => $admin->id])->post('/api/admin-success-stories', [
            'images' => [UploadedFile::fake()->createWithContent('story.webp', $webp)],
        ], ['Accept' => 'application/json'])->assertCreated();
        $path = SuccessStory::firstOrFail()->image_path;
        $this->assertSame([3, 7], array_slice(getimagesizefromstring(Storage::disk('public')->get($path)), 0, 2));
    }
}
