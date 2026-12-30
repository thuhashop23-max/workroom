<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\YouTubeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class YoutubeOAuthController extends Controller
{
    public function __construct(protected YouTubeService $youtubeService) {}

    /**
     * Get current Google OAuth App configuration status (without exposing client secret).
     */
    public function config(Request $request): JsonResponse
    {
        $origin = $request->getSchemeAndHttpHost();
        $cfg = $this->youtubeService->getOAuthConfig($origin);

        return response()->json([
            'status' => 'success',
            'data' => [
                'configured' => $cfg['configured'],
                'source' => $cfg['source'],
                'client_id' => $cfg['client_id'],
                'has_client_secret' => $cfg['client_secret'] !== '',
                'redirect_uri' => $cfg['redirect_uri'],
                'scopes' => $cfg['scopes'],
            ],
        ]);
    }

    /**
     * Save Google OAuth Client ID & Client Secret once for the whole workspace.
     */
    public function saveConfig(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'client_id' => 'required|string|max:255',
            'client_secret' => 'nullable|string|max:255',
        ]);

        $existing = $this->youtubeService->getOAuthConfig($request->getSchemeAndHttpHost());
        if (empty($validated['client_secret']) && $existing['client_secret'] === '') {
            return response()->json([
                'status' => 'error',
                'message' => 'Google OAuth Client Secret is required for first-time setup.',
            ], 422);
        }

        $saved = $this->youtubeService->saveOAuthConfig(
            $validated['client_id'],
            $validated['client_secret'] ?? null,
            $request->user()?->id
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Google OAuth App credentials saved! You can now click "Continue with Google" to connect any YouTube channel.',
            'data' => [
                'configured' => $saved['configured'],
                'source' => $saved['source'],
                'client_id' => $saved['client_id'],
                'has_client_secret' => $saved['client_secret'] !== '',
                'redirect_uri' => $saved['redirect_uri'],
            ],
        ]);
    }

    /**
     * Start StreamYard-style "Continue with Google" OAuth flow.
     */
    public function start(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'return_path' => 'nullable|string|max:120',
        ]);

        try {
            $url = $this->youtubeService->buildAuthorizationUrl(
                (int) $request->user()->id,
                $validated['return_path'] ?? '/publisher',
                $request->getSchemeAndHttpHost()
            );

            return response()->json([
                'status' => 'success',
                'data' => [
                    'auth_url' => $url,
                ],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Public OAuth 2.0 callback endpoint called by Google after user clicks Allow.
     */
    public function callback(Request $request): RedirectResponse
    {
        $configuredFrontend = trim((string) config('app.frontend_url', ''));
        $frontendBase = rtrim($configuredFrontend !== '' ? $configuredFrontend : $request->getSchemeAndHttpHost(), '/');
        // In production on Hostinger (same domain), prefer the request origin if FRONTEND_URL is localhost
        if (str_contains($frontendBase, 'localhost') && ! str_contains($request->getHost(), 'localhost') && $request->getHost() !== '127.0.0.1') {
            $frontendBase = $request->getSchemeAndHttpHost();
        }

        if ($request->filled('error')) {
            $errMsg = (string) ($request->query('error_description') ?: $request->query('error'));
            return redirect()->away($frontendBase . '/publisher?youtube_error=' . urlencode('Google sign-in cancelled: ' . $errMsg));
        }

        $code = (string) $request->query('code', '');
        $state = (string) $request->query('state', '');

        if ($code === '' || $state === '') {
            return redirect()->away($frontendBase . '/publisher?youtube_error=' . urlencode('Missing authorization code or state from Google.'));
        }

        try {
            $result = $this->youtubeService->handleOAuthCallback($code, $state, $request->getSchemeAndHttpHost());
            $returnPath = $result['return_path'] ?? '/publisher';
            $channelTitle = $result['youtube_account']->channel_title ?? 'YouTube Channel';
            $videos = $result['sync']['videos_synced'] ?? 0;
            $comments = $result['sync']['comments_synced'] ?? 0;

            $query = http_build_query([
                'youtube_connected' => '1',
                'channel' => $channelTitle,
                'videos' => $videos,
                'comments' => $comments,
            ]);

            return redirect()->away($frontendBase . $returnPath . '?' . $query);
        } catch (\Throwable $e) {
            return redirect()->away($frontendBase . '/publisher?youtube_error=' . urlencode($e->getMessage()));
        }
    }

    /**
     * Trigger manual YouTube videos & comments sync across connected channels.
     */
    public function sync(): JsonResponse
    {
        $summary = $this->youtubeService->syncAllActiveChannels();

        $msg = $summary['channels_count'] === 0
            ? 'No connected YouTube channels found.'
            : "Synced {$summary['videos_synced']} YouTube videos and {$summary['comments_synced']} comments across {$summary['channels_count']} channel(s).";

        return response()->json([
            'status' => empty($summary['errors']) ? 'success' : 'partial',
            'message' => $msg,
            'data' => $summary,
        ]);
    }
}
