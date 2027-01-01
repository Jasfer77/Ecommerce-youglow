<?php

namespace App\Http\Controllers;

use App\Models\CustomerFeedback;
use App\Services\ImageStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class CustomerFeedbackController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $viewAll=$request->boolean('all');
        $feedback=CustomerFeedback::query()
                ->where('is_approved', true)
                ->latest('submitted_at')
                ->limit($viewAll?100:6)
                ->get()
                ->map(fn (CustomerFeedback $feedback) => [
                    'id' => $feedback->id,
                    'customer' => $feedback->customer_name,
                    'rating' => $feedback->rating,
                    'comment' => $feedback->comment,
                    'photos' => $this->photoUrls($feedback),
                    'date' => $feedback->submitted_at?->format('M Y'),
                ]);
        return response()->json($feedback)->header('Cache-Control','no-store');
    }

    public function store(Request $request, ImageStorageService $images): JsonResponse
    {
        abort_unless($request->user()?->role === 'admin', 403);

        $data = $request->validate([
            'customer_name' => ['required', 'string', 'max:120'],
            'comment' => ['nullable', 'required_without:photos', 'string', 'max:1000'],
            'photos' => ['nullable', 'array', 'max:3'],
            'photos.*' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'extensions:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=6000,max_height=6000'],
        ]);

        $paths = [];
        try {
            foreach ($request->file('photos', []) as $photo) {
                $paths[] = $images->feedbackPhoto($photo);
            }
            $feedback = CustomerFeedback::create([
                'customer_name' => $data['customer_name'],
                'rating' => 0,
                'comment' => $data['comment'] ?? '',
                'photo_paths' => $paths,
                'is_approved' => false,
                'submitted_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($paths);
            throw $exception;
        }

        return response()->json(['id' => $feedback->id], 201);
    }

    public function adminIndex(Request $request): JsonResponse
    {
        abort_unless($request->user()?->role==='admin',403);

        return response()->json(CustomerFeedback::query()
            ->with('order:id,order_number')
            ->latest('submitted_at')
            ->get()
            ->map(fn (CustomerFeedback $feedback) => [
                'id'=>$feedback->id,
                'customer'=>$feedback->customer_name,
                'orderNumber'=>$feedback->order?->order_number,
                'rating'=>$feedback->rating,
                'comment'=>$feedback->comment,
                'photos'=>$this->photoUrls($feedback),
                'approved'=>$feedback->is_approved,
                'date'=>$feedback->submitted_at?->format('M j, Y'),
            ]));
    }

    public function moderate(Request $request, CustomerFeedback $feedback): JsonResponse
    {
        abort_unless($request->user()?->role==='admin',403);
        $data=$request->validate(['approved'=>['required','boolean']]);
        $feedback->update(['is_approved'=>$data['approved']]);
        return response()->json(['id'=>$feedback->id,'approved'=>$feedback->is_approved]);
    }

    public function destroy(Request $request, CustomerFeedback $feedback): \Illuminate\Http\Response
    {
        abort_unless($request->user()?->role === 'admin', 403);
        $adminId = $request->user()->id;
        $deleted = DB::transaction(function () use ($feedback, $adminId) {
            $review = CustomerFeedback::lockForUpdate()->findOrFail($feedback->id);
            $review->deleted_by = $adminId;
            $review->save();
            $review->delete();

            return $review;
        });

        Log::info('Customer feedback deleted', [
            'admin_id' => $adminId,
            'review_id' => $deleted->id,
            'deleted_at' => $deleted->deleted_at->toIso8601String(),
        ]);

        return response()->noContent();
    }

    public function photo(Request $request, CustomerFeedback $feedback, int $index)
    {
        $user=$request->user();
        abort_unless($feedback->is_approved||($user&&($user->role==='admin'||(int)$feedback->user_id===(int)$user->id)),403);
        $path=($feedback->photo_paths??[])[$index]??null;
        abort_unless(is_string($path)
            && preg_match('~\Afeedback-photos/[a-z0-9-]+\.jpg\z~i', $path)
            && Storage::disk('local')->exists($path), 404);
        $response=Storage::disk('local')->response($path,"review-photo-{$feedback->id}-".($index+1).'.jpg',[
            'Content-Type'=>'image/jpeg',
        ]);
        if($feedback->is_approved) $response->setPublic();
        else $response->setPrivate();
        $response->headers->set('Cache-Control','private, no-store, max-age=0');
        return $response;
    }

    private function photoUrls(CustomerFeedback $feedback): array
    {
        return collect($feedback->photo_paths??[])
            ->keys()
            ->map(fn (int $index) => route('feedback.photo',['feedback'=>$feedback,'index'=>$index],absolute:false))
            ->values()
            ->all();
    }

}
