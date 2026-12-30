<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AiPostSuggestion;
use App\Models\ContentProfile;
use App\Models\ContentReference;
use App\Models\PublishedPost;
use App\Models\PublishedPostTarget;
use App\Services\OpenAiContentService;
use App\Services\SocialPublisherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class AiContentStudioController extends Controller
{
    public function __construct(
        protected OpenAiContentService $openAi,
        protected SocialPublisherService $publisherService
    ) {}

    // === OpenAI Settings ===

    public function getConfig(): JsonResponse
    {
        $cfg = $this->openAi->getConfig();

        return response()->json([
            'status' => 'success',
            'data' => [
                'configured' => $cfg['configured'],
                'source' => $cfg['source'],
                'masked_key' => $cfg['masked_key'],
                'text_model' => $cfg['text_model'],
                'image_model' => $cfg['image_model'],
                'available_text_models' => $cfg['available_text_models'],
                'available_image_models' => $cfg['available_image_models'],
            ],
        ]);
    }

    public function saveConfig(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'api_key' => 'nullable|string|max:300',
            'text_model' => 'nullable|in:' . implode(',', OpenAiContentService::ALLOWED_TEXT_MODELS),
            'image_model' => 'nullable|in:' . implode(',', OpenAiContentService::ALLOWED_IMAGE_MODELS),
        ]);

        $existing = $this->openAi->getConfig();
        if (empty($validated['api_key']) && ! $existing['configured']) {
            return response()->json([
                'status' => 'error',
                'message' => 'Please enter your OpenAI API key (sk-...).',
            ], 422);
        }

        $saved = $this->openAi->saveConfig(
            $validated['api_key'] ?? null,
            $validated['text_model'] ?? null,
            $validated['image_model'] ?? null,
            $request->user()?->id
        );

        return response()->json([
            'status' => 'success',
            'message' => 'OpenAI API settings saved securely!',
            'data' => [
                'configured' => $saved['configured'],
                'source' => $saved['source'],
                'masked_key' => $saved['masked_key'],
                'text_model' => $saved['text_model'],
                'image_model' => $saved['image_model'],
            ],
        ]);
    }

    public function testConnection(): JsonResponse
    {
        try {
            $result = $this->openAi->testConnection();

            return response()->json([
                'status' => 'success',
                'message' => "OpenAI API connected! ({$result['text_model']} + {$result['image_model']} ready)",
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'OpenAI connection failed: ' . $e->getMessage(),
            ], 422);
        }
    }

    // === Content Profiles (Per Page / Channel Configuration) ===

    public function profiles(): JsonResponse
    {
        $profiles = ContentProfile::withCount(['references', 'suggestions'])
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $profiles,
        ]);
    }

    public function storeProfile(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:180',
            'niche' => 'required|string|max:255',
            'target_audience' => 'nullable|string|max:255',
            'language' => 'nullable|in:bangla,banglish,english',
            'tone' => 'nullable|string|max:120',
            'post_types' => 'nullable|array',
            'post_types.*' => 'string|max:60',
            'custom_instructions' => 'nullable|string|max:10000',
            'default_hashtags' => 'nullable|string|max:1000',
            'image_style_guide' => 'nullable|string|max:2000',
            'default_targets' => 'nullable|array',
            'daily_post_count' => 'nullable|integer|min:1|max:8',
            'schedule_time' => 'nullable|string|max:10',
            'auto_generate_enabled' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ]);

        $profile = ContentProfile::create([
            'name' => trim($validated['name']),
            'niche' => trim($validated['niche']),
            'target_audience' => $validated['target_audience'] ?? null,
            'language' => $validated['language'] ?? 'bangla',
            'tone' => $validated['tone'] ?? 'friendly, helpful, engaging',
            'post_types' => $validated['post_types'] ?? ['Study Tips', 'Educational Infographic', 'Motivation', 'Quiz / Question'],
            'custom_instructions' => $validated['custom_instructions'] ?? null,
            'default_hashtags' => $validated['default_hashtags'] ?? null,
            'image_style_guide' => $validated['image_style_guide'] ?? null,
            'default_targets' => $validated['default_targets'] ?? [],
            'daily_post_count' => $validated['daily_post_count'] ?? 2,
            'schedule_time' => $validated['schedule_time'] ?? '09:00',
            'auto_generate_enabled' => $validated['auto_generate_enabled'] ?? true,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => "Content profile '{$profile->name}' created!",
            'data' => $profile,
        ], 201);
    }

    public function updateProfile(Request $request, ContentProfile $profile): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:180',
            'niche' => 'sometimes|required|string|max:255',
            'target_audience' => 'nullable|string|max:255',
            'language' => 'nullable|in:bangla,banglish,english',
            'tone' => 'nullable|string|max:120',
            'post_types' => 'nullable|array',
            'post_types.*' => 'string|max:60',
            'custom_instructions' => 'nullable|string|max:10000',
            'default_hashtags' => 'nullable|string|max:1000',
            'image_style_guide' => 'nullable|string|max:2000',
            'default_targets' => 'nullable|array',
            'daily_post_count' => 'nullable|integer|min:1|max:8',
            'schedule_time' => 'nullable|string|max:10',
            'auto_generate_enabled' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ]);

        $profile->update($validated);

        return response()->json([
            'status' => 'success',
            'message' => "Content profile '{$profile->name}' updated.",
            'data' => $profile->fresh(),
        ]);
    }

    public function destroyProfile(ContentProfile $profile): JsonResponse
    {
        $name = $profile->name;
        $profile->delete();

        return response()->json([
            'status' => 'success',
            'message' => "Content profile '{$name}' deleted.",
        ]);
    }

    // === Reference Channels & Pages ===

    public function references(Request $request): JsonResponse
    {
        $query = ContentReference::with('profile:id,name')->orderByDesc('id');
        if ($request->filled('content_profile_id')) {
            $query->where('content_profile_id', $request->content_profile_id);
        }

        return response()->json([
            'status' => 'success',
            'data' => $query->get(),
        ]);
    }

    public function storeReference(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'content_profile_id' => 'nullable|exists:content_profiles,id',
            'type' => 'required|in:youtube_channel,facebook_page,telegram_channel,website_rss,manual_notes',
            'title' => 'required|string|max:200',
            'url_or_handle' => 'nullable|string|max:500',
            'sample_notes' => 'nullable|string|max:8000',
        ]);

        $ref = ContentReference::create($validated);

        // Immediately fetch latest reference topics (non-blocking)
        $fetched = $this->openAi->refreshReference($ref);
        $ref->refresh()->load('profile:id,name');

        return response()->json([
            'status' => 'success',
            'message' => "Reference '{$ref->title}' added" . (count($fetched) > 0 ? ' (' . count($fetched) . ' recent topics fetched)!' : '!'),
            'data' => $ref,
        ], 201);
    }

    public function refreshReference(ContentReference $reference): JsonResponse
    {
        $items = $this->openAi->refreshReference($reference);

        return response()->json([
            'status' => 'success',
            'message' => 'Fetched ' . count($items) . " recent topic(s) from '{$reference->title}'.",
            'data' => $reference->fresh(['profile:id,name']),
        ]);
    }

    public function destroyReference(ContentReference $reference): JsonResponse
    {
        $title = $reference->title;
        $reference->delete();

        return response()->json([
            'status' => 'success',
            'message' => "Reference '{$title}' removed.",
        ]);
    }

    // === Daily AI Post Suggestions ===

    public function suggestions(Request $request): JsonResponse
    {
        $query = AiPostSuggestion::with(['profile:id,name,language', 'publishedPost.targetResults'])
            ->orderByDesc('suggested_for_date')
            ->orderByDesc('id');

        if ($request->filled('content_profile_id') && $request->content_profile_id !== 'all') {
            $query->where('content_profile_id', $request->content_profile_id);
        }

        if ($request->filled('status') && $request->status !== 'all') {
            if ($request->status === 'active') {
                $query->whereIn('status', ['pending', 'ready']);
            } else {
                $query->where('status', $request->status);
            }
        }

        return response()->json([
            'status' => 'success',
            'data' => $query->limit(60)->get(),
        ]);
    }

    public function generateSuggestions(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'content_profile_id' => 'required|exists:content_profiles,id',
            'count' => 'nullable|integer|min:1|max:8',
            'focus_topic' => 'nullable|string|max:300',
        ]);

        $profile = ContentProfile::findOrFail($validated['content_profile_id']);
        $count = (int) ($validated['count'] ?? $profile->daily_post_count ?? 2);

        try {
            $created = $this->openAi->generateSuggestions(
                $profile,
                $count,
                $validated['focus_topic'] ?? null,
                $request->user()?->id
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Generated ' . count($created) . " static post suggestion(s) for '{$profile->name}'!",
                'data' => $created,
            ], 201);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'AI generation failed: ' . $e->getMessage(),
            ], 422);
        }
    }

    public function updateSuggestion(Request $request, AiPostSuggestion $suggestion): JsonResponse
    {
        $validated = $request->validate([
            'topic_title' => 'sometimes|string|max:255',
            'caption' => 'sometimes|string|max:5000',
            'hashtags' => 'nullable|string|max:1000',
            'image_prompt' => 'sometimes|string|max:4000',
            'image_aspect_ratio' => 'sometimes|in:1:1,4:5,16:9',
            'selected_targets' => 'nullable|array',
            'status' => 'sometimes|in:pending,ready,dismissed',
        ]);

        $suggestion->update($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Suggestion updated.',
            'data' => $suggestion->fresh(['profile:id,name,language', 'publishedPost.targetResults']),
        ]);
    }

    public function uploadImage(Request $request, AiPostSuggestion $suggestion): JsonResponse
    {
        $request->validate([
            'image' => 'required|file|mimes:jpg,jpeg,png,webp,gif|max:25600', // Up to 25 MB static image
        ]);

        $file = $request->file('image');
        $targetDir = public_path('uploads/publisher');
        if (! File::isDirectory($targetDir)) {
            File::makeDirectory($targetDir, 0755, true, true);
        }

        $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
        $filename = 'studio_' . time() . '_' . Str::random(8) . '.' . $ext;
        $file->move($targetDir, $filename);

        $suggestion->update([
            'image_path' => $targetDir . DIRECTORY_SEPARATOR . $filename,
            'image_url' => url("uploads/publisher/{$filename}"),
            'image_source' => 'uploaded',
            'status' => $suggestion->status === 'published' ? 'published' : 'ready',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Image attached! Ready to publish to your selected Pages/Channels.',
            'data' => $suggestion->fresh(['profile:id,name,language', 'publishedPost.targetResults']),
        ]);
    }

    public function generateImage(Request $request, AiPostSuggestion $suggestion): JsonResponse
    {
        $validated = $request->validate([
            'image_prompt' => 'nullable|string|max:4000',
            'image_aspect_ratio' => 'nullable|in:1:1,4:5,16:9',
        ]);

        if (! empty($validated['image_aspect_ratio'])) {
            $suggestion->update(['image_aspect_ratio' => $validated['image_aspect_ratio']]);
        }

        try {
            $updated = $this->openAi->generateImageForSuggestion($suggestion, $validated['image_prompt'] ?? null);

            return response()->json([
                'status' => 'success',
                'message' => 'AI image generated & attached! Review and click Publish Now.',
                'data' => $updated,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'AI image generation failed: ' . $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Publish an AI static post suggestion directly to selected Facebook Pages, Instagram, and Telegram channels.
     */
    public function publishSuggestion(Request $request, AiPostSuggestion $suggestion): JsonResponse
    {
        $validated = $request->validate([
            'caption' => 'nullable|string|max:5000',
            'hashtags' => 'nullable|string|max:1000',
            'targets' => 'required|array|min:1',
            'targets.*.platform' => 'required|in:facebook_page,instagram_business,telegram',
            'targets.*.id' => 'required',
            'targets.*.name' => 'required|string',
        ]);

        $caption = trim((string) ($validated['caption'] ?? $suggestion->caption));
        $hashtags = trim((string) ($validated['hashtags'] ?? ($suggestion->hashtags ?? '')));
        $targets = $validated['targets'];

        $hasImage = ! empty($suggestion->image_path) && file_exists($suggestion->image_path);
        $mediaType = $hasImage ? 'image' : 'text';

        $post = PublishedPost::create([
            'user_id' => $request->user()?->id,
            'title' => $suggestion->topic_title,
            'caption' => $caption,
            'hashtags' => $hashtags !== '' ? $hashtags : null,
            'media_type' => $mediaType,
            'post_format' => 'post',
            'media_url' => $hasImage ? $suggestion->image_url : null,
            'media_path' => $hasImage ? $suggestion->image_path : null,
            'targets' => $targets,
            'status' => 'draft',
        ]);

        foreach ($targets as $t) {
            PublishedPostTarget::create([
                'published_post_id' => $post->id,
                'platform' => $t['platform'],
                'post_format' => 'post',
                'social_account_id' => $t['id'],
                'account_name' => $t['name'],
                'status' => 'pending',
            ]);
        }

        $publishedPost = $this->publisherService->publishPost($post);

        $suggestion->update([
            'caption' => $caption,
            'hashtags' => $hashtags !== '' ? $hashtags : null,
            'selected_targets' => $targets,
            'published_post_id' => $publishedPost->id,
            'status' => in_array($publishedPost->status, ['published', 'partial'], true) ? 'published' : $suggestion->status,
            'published_at' => in_array($publishedPost->status, ['published', 'partial'], true) ? now() : null,
        ]);

        return response()->json([
            'status' => $publishedPost->status === 'failed' ? 'error' : 'success',
            'message' => match ($publishedPost->status) {
                'published' => 'Static post published to all selected Pages & Channels!',
                'partial' => 'Published to some destinations with warnings. Check statuses below.',
                default => 'Publishing failed on selected destinations. Check errors below.',
            },
            'data' => $suggestion->fresh(['profile:id,name,language', 'publishedPost.targetResults']),
        ], $publishedPost->status === 'failed' ? 422 : 200);
    }

    public function destroySuggestion(AiPostSuggestion $suggestion): JsonResponse
    {
        $suggestion->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Suggestion removed.',
        ]);
    }
}
