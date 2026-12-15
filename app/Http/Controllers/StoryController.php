<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessStoryVideoJob;
use App\Models\Story;
use App\Models\StoryView;
use App\Services\MediaOptimizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StoryController extends Controller
{
    public function markViewed(Request $request, Story $story): JsonResponse
    {
        $user = $request->user();
        $sessionId = $request->session()->getId();

        if ($user) {
            StoryView::firstOrCreate(
                ['story_id' => $story->id, 'user_id' => $user->id],
                ['session_id' => $sessionId, 'viewed_at' => now()]
            );
        } elseif ($sessionId) {
            StoryView::firstOrCreate(
                ['story_id' => $story->id, 'session_id' => $sessionId],
                ['viewed_at' => now()]
            );
        }

        return response()->json(['ok' => true]);
    }

    public function presign(Request $request, MediaOptimizationService $media): JsonResponse
    {
        $maxBytes = (int) config('media.story.max_video_mb', 15) * 1024 * 1024;
        $maxDuration = (int) config('media.story.max_video_seconds', 30);

        $data = $request->validate([
            'filename' => ['required', 'string', 'max:180'],
            'mime_type' => ['required', 'string', 'in:video/mp4,video/webm,video/quicktime'],
            'size_bytes' => ['required', 'integer', 'min:1', "max:{$maxBytes}"],
            'duration_seconds' => ['nullable', 'integer', 'min:1', "max:{$maxDuration}"],
        ]);

        $target = $media->createPresignedUploadTarget(
            $data['filename'],
            $data['mime_type'],
            (int) $data['size_bytes']
        );

        return response()->json($target);
    }

    public function webhook(Request $request): JsonResponse
    {
        $secret = config('media.cloud_direct_upload.webhook_secret');
        if ($secret) {
            $signature = (string) $request->header('X-Media-Signature', '');
            $expected = hash_hmac('sha256', $request->getContent(), (string) $secret);
            if (! hash_equals($expected, $signature)) {
                return response()->json(['message' => 'Invalid signature.'], 403);
            }
        }

        $data = $request->validate([
            'story_id' => ['required', 'integer', 'exists:stories,id'],
            'status' => ['required', 'string', 'in:ready,processing,failed'],
            'processed_path' => ['nullable', 'string', 'max:500'],
        ]);

        $story = Story::findOrFail($data['story_id']);

        if ($data['status'] === 'ready') {
            $story->update([
                'processed_path' => $data['processed_path'] ?: $story->media_path,
                'processing_status' => Story::STATUS_READY,
            ]);
        } elseif ($data['status'] === 'processing') {
            $story->update(['processing_status' => Story::STATUS_PROCESSING]);
            ProcessStoryVideoJob::dispatch($story->id);
        } else {
            $story->update(['processing_status' => Story::STATUS_FAILED]);
        }

        return response()->json(['ok' => true]);
    }
}
