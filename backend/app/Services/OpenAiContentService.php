<?php

namespace App\Services;

use App\Models\AiPostSuggestion;
use App\Models\ContentProfile;
use App\Models\ContentReference;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class OpenAiContentService
{
    public const ALLOWED_TEXT_MODELS = [
        'gpt-4o-mini',
        'gpt-4o',
        'gpt-4.1-mini',
        'gpt-4.1',
    ];

    public const ALLOWED_IMAGE_MODELS = [
        'gpt-image-1',
        'dall-e-3',
    ];

    /**
     * Resolve OpenAI configuration (encrypted DB SystemSetting overrides .env).
     */
    public function getConfig(): array
    {
        $dbKeyEnc = (string) SystemSetting::getValue('openai_api_key', '');
        $dbKey = '';
        if ($dbKeyEnc !== '') {
            try {
                $dbKey = trim(Crypt::decryptString($dbKeyEnc));
            } catch (\Throwable) {
                $dbKey = trim($dbKeyEnc);
            }
        }

        $envKey = trim((string) config('services.openai.api_key', ''));
        $apiKey = $dbKey !== '' ? $dbKey : $envKey;

        $textModel = trim((string) SystemSetting::getValue('openai_text_model', ''))
            ?: (string) config('services.openai.text_model', 'gpt-4o-mini');
        $imageModel = trim((string) SystemSetting::getValue('openai_image_model', ''))
            ?: (string) config('services.openai.image_model', 'gpt-image-1');

        $maskedKey = '';
        if ($apiKey !== '') {
            $maskedKey = strlen($apiKey) > 10
                ? substr($apiKey, 0, 7) . '...' . substr($apiKey, -4)
                : 'sk-****';
        }

        return [
            'configured' => $apiKey !== '',
            'source' => $dbKey !== '' ? 'database' : ($envKey !== '' ? 'env' : 'none'),
            'api_key' => $apiKey,
            'masked_key' => $maskedKey,
            'text_model' => $textModel,
            'image_model' => $imageModel,
            'available_text_models' => self::ALLOWED_TEXT_MODELS,
            'available_image_models' => self::ALLOWED_IMAGE_MODELS,
        ];
    }

    /**
     * Save encrypted OpenAI API key and model preferences.
     */
    public function saveConfig(?string $apiKey, ?string $textModel, ?string $imageModel, ?int $userId = null): array
    {
        if ($apiKey !== null && trim($apiKey) !== '') {
            SystemSetting::setValue(
                'openai_api_key',
                Crypt::encryptString(trim($apiKey)),
                'openai',
                'string',
                $userId
            );
        }

        if ($textModel !== null && in_array($textModel, self::ALLOWED_TEXT_MODELS, true)) {
            SystemSetting::setValue('openai_text_model', $textModel, 'openai', 'string', $userId);
        }

        if ($imageModel !== null && in_array($imageModel, self::ALLOWED_IMAGE_MODELS, true)) {
            SystemSetting::setValue('openai_image_model', $imageModel, 'openai', 'string', $userId);
        }

        return $this->getConfig();
    }

    /**
     * Verify OpenAI API key with a lightweight /v1/models request.
     */
    public function testConnection(): array
    {
        $cfg = $this->getConfig();
        if (! $cfg['configured']) {
            throw new \RuntimeException('OpenAI API key is not configured yet.');
        }

        $res = Http::withToken($cfg['api_key'])
            ->timeout(15)
            ->get('https://api.openai.com/v1/models');

        if (! $res->successful()) {
            $err = $res->json('error.message') ?? ('OpenAI API HTTP ' . $res->status());
            throw new \RuntimeException($err);
        }

        return [
            'ok' => true,
            'text_model' => $cfg['text_model'],
            'image_model' => $cfg['image_model'],
            'models_count' => count($res->json('data') ?? []),
        ];
    }

    /**
     * Fetch latest reference topics/posts from a YouTube channel, public Telegram channel, own FB page, or RSS/website.
     */
    public function refreshReference(ContentReference $ref): array
    {
        $items = [];
        $resolvedId = $ref->resolved_id;

        try {
            if ($ref->type === 'youtube_channel' && ! empty($ref->url_or_handle)) {
                [$resolvedId, $items] = $this->fetchYouTubeReference($ref->url_or_handle, $resolvedId);
            } elseif ($ref->type === 'telegram_channel' && ! empty($ref->url_or_handle)) {
                $items = $this->fetchTelegramReference($ref->url_or_handle);
            } elseif ($ref->type === 'facebook_page') {
                $items = $this->fetchFacebookReference($ref);
            } elseif ($ref->type === 'website_rss' && ! empty($ref->url_or_handle)) {
                $items = $this->fetchWebsiteOrRssReference($ref->url_or_handle);
            }
        } catch (\Throwable $e) {
            Log::warning("ContentReference #{$ref->id} refresh warning: " . $e->getMessage());
        }

        $ref->update([
            'resolved_id' => $resolvedId,
            'cached_items' => array_slice($items, 0, 12),
            'last_fetched_at' => now(),
        ]);

        return $items;
    }

    protected function fetchYouTubeReference(string $input, ?string $cachedChannelId = null): array
    {
        $channelId = $cachedChannelId;
        $trimmed = trim($input);

        // Extract UC... channel ID directly if present
        if (! $channelId && preg_match('/(UC[a-zA-Z0-9_-]{20,})/', $trimmed, $m)) {
            $channelId = $m[1];
        }

        // Resolve @handle or custom channel URL to UC... ID via channel HTML
        if (! $channelId) {
            $url = $trimmed;
            if (! str_starts_with($url, 'http')) {
                $handle = str_starts_with($url, '@') ? $url : ('@' . ltrim($url, '/'));
                $url = "https://www.youtube.com/{$handle}";
            }

            $htmlRes = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (compatible; WorkroomBot/1.0)',
                'Accept-Language' => 'en-US,en;q=0.9',
            ])->timeout(12)->get($url);

            if ($htmlRes->successful()) {
                $body = $htmlRes->body();
                if (preg_match('/"externalId":"(UC[a-zA-Z0-9_-]{20,})"/', $body, $m)
                    || preg_match('/"channelId":"(UC[a-zA-Z0-9_-]{20,})"/', $body, $m)
                    || preg_match('/youtube\.com\/channel\/(UC[a-zA-Z0-9_-]{20,})/', $body, $m)) {
                    $channelId = $m[1];
                }
            }
        }

        if (! $channelId) {
            return [null, []];
        }

        $feedRes = Http::timeout(12)->get("https://www.youtube.com/feeds/videos.xml?channel_id={$channelId}");
        if (! $feedRes->successful()) {
            return [$channelId, []];
        }

        $items = [];
        $xml = @simplexml_load_string($feedRes->body());
        if ($xml && isset($xml->entry)) {
            foreach ($xml->entry as $entry) {
                $title = trim((string) ($entry->title ?? ''));
                if ($title === '') {
                    continue;
                }
                $published = trim((string) ($entry->published ?? ''));
                $items[] = [
                    'title' => $title,
                    'date' => $published ? substr($published, 0, 10) : null,
                ];
                if (count($items) >= 10) {
                    break;
                }
            }
        }

        return [$channelId, $items];
    }

    protected function fetchTelegramReference(string $input): array
    {
        $clean = trim($input);
        if (preg_match('/t\.me\/(?:s\/)?([a-zA-Z0-9_]+)/', $clean, $m)) {
            $username = $m[1];
        } else {
            $username = ltrim($clean, '@');
        }

        if ($username === '') {
            return [];
        }

        $res = Http::withHeaders(['User-Agent' => 'Mozilla/5.0'])->timeout(12)->get("https://t.me/s/{$username}");
        if (! $res->successful()) {
            return [];
        }

        $items = [];
        if (preg_match_all('/<div class="tgme_widget_message_text[^"]*"[^>]*>(.*?)<\/div>/si', $res->body(), $matches)) {
            $raw = array_slice(array_reverse($matches[1]), 0, 10);
            foreach ($raw as $html) {
                $text = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                if ($text !== '') {
                    $items[] = ['title' => Str::limit($text, 220)];
                }
            }
        }

        return $items;
    }

    protected function fetchFacebookReference(ContentReference $ref): array
    {
        $items = [];
        $needle = strtolower(trim((string) $ref->url_or_handle));
        $titleNeedle = strtolower(trim((string) $ref->title));

        // If this references one of our own connected Facebook Pages, read its synced posts from DB!
        $matchedAccount = SocialAccount::where('platform', 'facebook_page')
            ->get()
            ->first(function (SocialAccount $acc) use ($needle, $titleNeedle) {
                $uname = strtolower((string) $acc->username);
                $name = strtolower((string) $acc->name);
                return ($uname !== '' && str_contains($needle, $uname))
                    || ($name !== '' && ($name === $titleNeedle || str_contains($needle, $name)));
            });

        if ($matchedAccount) {
            $posts = SocialPost::where('social_account_id', $matchedAccount->id)
                ->orderByDesc('published_at')
                ->limit(10)
                ->get();
            foreach ($posts as $p) {
                $msg = trim((string) $p->message);
                if ($msg !== '' && ! str_starts_with($msg, 'Facebook Post #')) {
                    $items[] = [
                        'title' => Str::limit(preg_replace('/\s+/', ' ', $msg), 220),
                        'date' => $p->published_at?->toDateString(),
                    ];
                }
            }
        }

        return $items;
    }

    protected function fetchWebsiteOrRssReference(string $url): array
    {
        $url = trim($url);
        if (! str_starts_with($url, 'http')) {
            $url = 'https://' . $url;
        }

        $res = Http::withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; WorkroomBot/1.0)'])->timeout(12)->get($url);
        if (! $res->successful()) {
            return [];
        }

        $body = $res->body();
        $items = [];

        // Try RSS / Atom XML first
        $xml = @simplexml_load_string($body);
        if ($xml) {
            $entries = $xml->channel->item ?? $xml->entry ?? [];
            foreach ($entries as $entry) {
                $title = trim((string) ($entry->title ?? ''));
                if ($title !== '') {
                    $items[] = ['title' => Str::limit($title, 200)];
                }
                if (count($items) >= 10) {
                    break;
                }
            }
            if (! empty($items)) {
                return $items;
            }
        }

        // Fallback: extract page title & h1/h2 headlines
        if (preg_match_all('/<h[12][^>]*>(.*?)<\/h[12]>/si', $body, $matches)) {
            foreach ($matches[1] as $h) {
                $clean = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($h), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                if (strlen($clean) >= 10) {
                    $items[] = ['title' => Str::limit($clean, 180)];
                }
                if (count($items) >= 10) {
                    break;
                }
            }
        }

        return $items;
    }

    /**
     * Generate daily static post ideas + captions + image prompts using OpenAI Chat Completions API.
     */
    public function generateSuggestions(
        ContentProfile $profile,
        int $count = 2,
        ?string $focusTopic = null,
        ?int $userId = null
    ): array {
        $cfg = $this->getConfig();
        if (! $cfg['configured']) {
            throw new \RuntimeException('OpenAI API key is not configured. Please add your OpenAI API key in the OpenAI Settings tab.');
        }

        $count = max(1, min(8, $count));

        // Gather references tied to this profile + global references
        $references = ContentReference::where('is_active', true)
            ->where(function ($q) use ($profile) {
                $q->where('content_profile_id', $profile->id)
                    ->orWhereNull('content_profile_id');
            })
            ->get();

        // Refresh stale references (> 6 hours old)
        foreach ($references as $ref) {
            if (! $ref->last_fetched_at || $ref->last_fetched_at->lt(now()->subHours(6))) {
                $this->refreshReference($ref);
                $ref->refresh();
            }
        }

        // Build reference context block
        $refLines = [];
        foreach ($references as $ref) {
            $block = "- [{$ref->type}] {$ref->title}" . ($ref->url_or_handle ? " ({$ref->url_or_handle})" : '');
            $cached = $ref->cached_items ?? [];
            if (! empty($cached)) {
                $snippets = collect($cached)->take(6)->pluck('title')->filter()->implode(' | ');
                if ($snippets !== '') {
                    $block .= "\n  Recent topics/posts: {$snippets}";
                }
            }
            if (! empty($ref->sample_notes)) {
                $block .= "\n  Style / Sample Notes: " . Str::limit(trim((string) $ref->sample_notes), 600);
            }
            $refLines[] = $block;
        }

        // Avoid repeating recent topics
        $recentTitles = AiPostSuggestion::where('content_profile_id', $profile->id)
            ->orderByDesc('id')
            ->limit(12)
            ->pluck('topic_title')
            ->filter()
            ->implode(', ');

        $languageGuide = match ($profile->language) {
            'bangla' => 'Write the post captions in natural, high-converting Bengali (বাংলা script). Write image_prompt in detailed English.',
            'banglish' => 'Write the post captions in natural Bangladeshi Banglish (Bengali written in English letters, friendly social media tone). Write image_prompt in detailed English.',
            default => 'Write the post captions in clear, engaging English. Write image_prompt in detailed English.',
        };

        $postTypes = ! empty($profile->post_types) ? implode(', ', $profile->post_types) : 'Tips, Educational Infographic, Quote/Motivation, Carousel/Fact, Offer/CTA';
        $today = now('Asia/Dhaka')->toDateString();

        $systemPrompt = <<<SYS
You are a senior social media strategist and visual art director creating high-engagement STATIC IMAGE social media posts for Facebook Pages, Instagram, and Telegram channels.
Always return STRICT valid JSON matching this exact schema:
{
  "posts": [
    {
      "topic_title": "Short internal title (max 80 chars)",
      "post_type": "Category from allowed post types",
      "inspiration_source": "Which reference channel/page/topic inspired this (or 'Brand Strategy')",
      "caption": "Complete ready-to-publish static post caption with strong hook, clean formatting/line breaks, emojis where helpful, and clear CTA",
      "hashtags": "#Tag1 #Tag2 #Tag3",
      "image_prompt": "Detailed, concrete visual generation prompt in English describing composition, subject, lighting, typography/headline layout (if educational poster/infographic), color palette, and clean modern graphic design style suitable for gpt-image-1 / DALL-E 3 / Midjourney",
      "image_aspect_ratio": "4:5 or 1:1"
    }
  ]
}
Never copy reference posts verbatim — always synthesize fresh, original, copyright-safe static post angles tailored to the brand.
SYS;

        $userPrompt = "Today's Date (Bangladesh): {$today}\n"
            . "Generate exactly {$count} unique STATIC social media post suggestions for this Brand Profile:\n"
            . "- Profile Name: {$profile->name}\n"
            . "- Niche: {$profile->niche}\n"
            . ($profile->target_audience ? "- Target Audience: {$profile->target_audience}\n" : '')
            . "- Tone: {$profile->tone}\n"
            . "- Language Rule: {$languageGuide}\n"
            . "- Preferred Post Types: {$postTypes}\n"
            . ($profile->default_hashtags ? "- Default Hashtags to include/blend: {$profile->default_hashtags}\n" : '')
            . ($profile->image_style_guide ? "- Visual / Brand Image Style Guide: {$profile->image_style_guide}\n" : '')
            . ($profile->custom_instructions ? "- Custom Brand Instructions:\n{$profile->custom_instructions}\n" : '')
            . ($focusTopic ? "- Today's Specific Focus Topic requested by user: {$focusTopic}\n" : '')
            . (! empty($refLines) ? "\nReference Channels & Pages for Inspiration:\n" . implode("\n", $refLines) . "\n" : '')
            . ($recentTitles !== '' ? "\nAvoid repeating these recent topics: {$recentTitles}\n" : '');

        $res = Http::withToken($cfg['api_key'])
            ->timeout(90)
            ->post('https://api.openai.com/v1/chat/completions', [
                'model' => $cfg['text_model'],
                'response_format' => ['type' => 'json_object'],
                'temperature' => 0.85,
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $userPrompt],
                ],
            ]);

        if (! $res->successful()) {
            $err = $res->json('error.message') ?? ('OpenAI Chat API HTTP ' . $res->status());
            throw new \RuntimeException($err);
        }

        $content = (string) ($res->json('choices.0.message.content') ?? '');
        $decoded = json_decode($content, true);
        $rawPosts = $decoded['posts'] ?? (is_array($decoded) && isset($decoded[0]) ? $decoded : []);

        if (! is_array($rawPosts) || empty($rawPosts)) {
            throw new \RuntimeException('OpenAI returned an unexpected format. Please try generating again.');
        }

        $created = [];
        foreach (array_slice($rawPosts, 0, $count) as $item) {
            $caption = trim((string) ($item['caption'] ?? ''));
            if ($caption === '') {
                continue;
            }

            $aspect = in_array(($item['image_aspect_ratio'] ?? '4:5'), ['1:1', '4:5', '16:9'], true)
                ? $item['image_aspect_ratio']
                : '4:5';

            $created[] = AiPostSuggestion::create([
                'content_profile_id' => $profile->id,
                'user_id' => $userId,
                'suggested_for_date' => $today,
                'topic_title' => Str::limit(trim((string) ($item['topic_title'] ?? 'Daily Post Idea')), 250),
                'post_type' => Str::limit(trim((string) ($item['post_type'] ?? 'Static Post')), 75),
                'inspiration_source' => ! empty($item['inspiration_source']) ? Str::limit(trim((string) $item['inspiration_source']), 250) : null,
                'caption' => $caption,
                'hashtags' => trim((string) ($item['hashtags'] ?? ($profile->default_hashtags ?? ''))),
                'image_prompt' => trim((string) ($item['image_prompt'] ?? 'Clean modern educational social media static graphic')),
                'image_aspect_ratio' => $aspect,
                'selected_targets' => $profile->default_targets ?? [],
                'status' => 'pending',
            ])->load('profile:id,name');
        }

        $profile->update(['last_generated_at' => now()]);

        return $created;
    }

    /**
     * Generate a static post image directly via OpenAI Images API (gpt-image-1 or dall-e-3) and attach to suggestion.
     */
    public function generateImageForSuggestion(AiPostSuggestion $suggestion, ?string $customPrompt = null): AiPostSuggestion
    {
        $cfg = $this->getConfig();
        if (! $cfg['configured']) {
            throw new \RuntimeException('OpenAI API key is not configured.');
        }

        $prompt = trim((string) ($customPrompt ?: $suggestion->image_prompt));
        if ($prompt === '') {
            throw new \RuntimeException('Image prompt is empty.');
        }

        $model = $cfg['image_model'];
        $aspect = $suggestion->image_aspect_ratio ?: '4:5';

        if ($model === 'dall-e-3') {
            $size = match ($aspect) {
                '16:9' => '1792x1024',
                '4:5' => '1024x1792',
                default => '1024x1024',
            };
            $payload = [
                'model' => 'dall-e-3',
                'prompt' => Str::limit($prompt, 3900),
                'n' => 1,
                'size' => $size,
                'response_format' => 'b64_json',
            ];
        } else {
            // gpt-image-1 returns base64 JSON natively and supports 1024x1024, 1024x1536, 1536x1024
            $size = match ($aspect) {
                '16:9' => '1536x1024',
                '4:5' => '1024x1536',
                default => '1024x1024',
            };
            $payload = [
                'model' => 'gpt-image-1',
                'prompt' => Str::limit($prompt, 3900),
                'n' => 1,
                'size' => $size,
            ];
        }

        $res = Http::withToken($cfg['api_key'])
            ->timeout(120)
            ->post('https://api.openai.com/v1/images/generations', $payload);

        if (! $res->successful()) {
            $err = $res->json('error.message') ?? ('OpenAI Image API HTTP ' . $res->status());
            throw new \RuntimeException($err);
        }

        $b64 = $res->json('data.0.b64_json');
        $imgUrl = $res->json('data.0.url');
        $binary = null;

        if (! empty($b64)) {
            $binary = base64_decode((string) $b64, true);
        } elseif (! empty($imgUrl)) {
            $dl = Http::timeout(60)->get((string) $imgUrl);
            if ($dl->successful()) {
                $binary = $dl->body();
            }
        }

        if (! $binary) {
            throw new \RuntimeException('OpenAI did not return image bytes.');
        }

        $targetDir = public_path('uploads/publisher');
        if (! File::isDirectory($targetDir)) {
            File::makeDirectory($targetDir, 0755, true, true);
        }

        $filename = 'ai_' . time() . '_' . Str::random(8) . '.png';
        $fullPath = $targetDir . DIRECTORY_SEPARATOR . $filename;
        file_put_contents($fullPath, $binary);

        $suggestion->update([
            'image_prompt' => $prompt,
            'image_path' => $fullPath,
            'image_url' => url("uploads/publisher/{$filename}"),
            'image_source' => 'ai_generated',
            'status' => $suggestion->status === 'published' ? 'published' : 'ready',
        ]);

        return $suggestion->fresh(['profile:id,name', 'publishedPost.targetResults']);
    }
}
