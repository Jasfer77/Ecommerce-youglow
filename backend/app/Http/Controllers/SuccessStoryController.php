<?php

namespace App\Http\Controllers;

use App\Models\SuccessStory;
use App\Services\ImageStorageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SuccessStoryController extends Controller
{
    private const IMAGE_RULES = ['required', 'image', 'mimes:jpg,jpeg,png,webp',
        'extensions:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=5000,max_height=5000'];

    public function index()
    {
        return response()->json(SuccessStory::where('is_published', true)
            ->orderBy('display_order')->orderBy('id')->get()->map(fn ($story) => [
                'title' => $story->title,
                'altText' => $story->alt_text,
                'imageUrl' => route('success-stories.image', ['story' => $story,
                    'v' => basename($story->image_path)], absolute: false),
            ]))->header('Cache-Control', 'no-store');
    }

    public function adminIndex()
    {
        return response()->json(SuccessStory::orderBy('display_order')->orderBy('id')->get()->map(fn ($story) => [
            'id' => $story->id,
            'title' => $story->title,
            'altText' => $story->alt_text,
            'published' => $story->is_published,
            'permissionReference' => $story->permission_reference,
            'imageUrl' => route('admin-success-stories.image', ['story' => $story, 'portal' => 'admin',
                'v' => basename($story->image_path)], absolute: false),
        ]))->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, ImageStorageService $images)
    {
        $request->validate([
            'images' => ['required', 'array', 'min:1', 'max:10'],
            'images.*' => self::IMAGE_RULES,
        ]);
        $paths = [];
        try {
            foreach ($request->file('images') as $image) {
                $paths[] = $images->successStory($image);
            }
            DB::transaction(function () use ($request, $paths) {
                $order = (int) SuccessStory::max('display_order');
                foreach ($paths as $path) {
                    SuccessStory::create([
                        'image_path' => $path,
                        'display_order' => ++$order,
                        'created_by' => $request->user()->id,
                    ]);
                }
            });
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($paths);
            throw $exception;
        }
        return response()->json(['count' => count($paths)], 201);
    }

    public function update(Request $request, SuccessStory $story)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'alt_text' => ['required', 'string', 'max:250'],
        ]);
        DB::transaction(function () use ($story, $data) {
            $current = SuccessStory::lockForUpdate()->findOrFail($story->id);
            $current->fill($data);
            if ($current->isDirty()) {
                $current->fill($this->draftState())->save();
            }
        });
        return response()->noContent();
    }

    public function publish(Request $request, SuccessStory $story)
    {
        $publishing = $request->boolean('published');
        $data = $request->validate([
            'published' => ['required', 'boolean'],
            'permission_reference' => [Rule::requiredIf($publishing), 'nullable', 'string', 'max:255'],
            'advertising_reviewed' => [Rule::excludeIf(! $publishing), 'required', 'accepted'],
        ]);
        DB::transaction(function () use ($publishing, $request, $story, $data) {
            $current = SuccessStory::lockForUpdate()->findOrFail($story->id);
            if ($publishing && (blank($current->title) || blank($current->alt_text))) {
                throw ValidationException::withMessages(['title' => 'Save a title and alt text before publishing.']);
            }
            $current->update($publishing ? [
                'is_published' => true,
                'permission_reference' => $data['permission_reference'],
                'advertising_reviewed_at' => now(),
                'reviewed_by' => $request->user()->id,
            ] : ['is_published' => false]);
        });
        return response()->noContent();
    }

    public function move(Request $request, SuccessStory $story)
    {
        $direction = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'];
        DB::transaction(function () use ($story, $direction) {
            $stories = SuccessStory::orderBy('display_order')->orderBy('id')->lockForUpdate()->get();
            $index = $stories->search(fn ($item) => $item->is($story));
            abort_if($index === false, 404);
            $target = $direction === 'up' ? $index - 1 : $index + 1;
            if (! $stories->has($target)) {
                return;
            }
            $items = $stories->all();
            [$items[$index], $items[$target]] = [$items[$target], $items[$index]];
            foreach ($items as $position => $item) {
                $item->update(['display_order' => $position + 1]);
            }
        });
        return response()->noContent();
    }

    public function replace(Request $request, SuccessStory $story, ImageStorageService $images)
    {
        $request->validate(['image' => self::IMAGE_RULES]);
        $path = $images->successStory($request->file('image'));
        try {
            $previousPath = DB::transaction(function () use ($story, $path) {
                $current = SuccessStory::lockForUpdate()->findOrFail($story->id);
                $previousPath = $current->image_path;
                $current->update(['image_path' => $path] + $this->draftState());
                return $previousPath;
            });
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($path);
            throw $exception;
        }
        Storage::disk('public')->delete($previousPath);
        return response()->noContent();
    }

    public function destroy(SuccessStory $story)
    {
        $path = DB::transaction(function () use ($story) {
            $current = SuccessStory::lockForUpdate()->findOrFail($story->id);
            $current->delete();
            return $current->image_path;
        });
        Storage::disk('public')->delete($path);
        return response()->noContent();
    }

    public function image(SuccessStory $story)
    {
        abort_unless($story->is_published, 404);
        return $this->adminImage($story);
    }

    public function adminImage(SuccessStory $story)
    {
        $disk = Storage::disk('public');
        abort_unless($disk->exists($story->image_path), 404);
        $extension = pathinfo($story->image_path, PATHINFO_EXTENSION);
        return $disk->response($story->image_path, 'success-story.'.$extension, [
            'Content-Type' => $extension === 'jpg' ? 'image/jpeg' : 'image/'.$extension,
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function draftState(): array
    {
        return ['is_published' => false, 'permission_reference' => null,
            'advertising_reviewed_at' => null, 'reviewed_by' => null];
    }
}
