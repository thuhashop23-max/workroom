<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\MetaOAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MetaOAuthController extends Controller
{
    public function __construct(protected MetaOAuthService $metaOAuthService) {}

    /**
     * Get current Meta OAuth App configuration status (without exposing App Secret).
     */
    public function config(Request $request): JsonResponse
    {
        $cfg = $this->metaOAuthService->getOAuthConfig($request->getSchemeAndHttpHost());

        return response()->json([
            'status' => 'success',
            'data' => [
                'configured' => $cfg['configured'],
                'source' => $cfg['source'],
                'app_id' => $cfg['app_id'],
                'has_app_secret' => $cfg['app_secret'] !== '',
                'redirect_uri' => $cfg['redirect_uri'],
                'scopes' => $cfg['scopes'],
                'instagram_scopes' => $cfg['instagram_scopes'] ?? [],
            ],
        ]);
    }

    /**
     * Save Meta App ID & Secret once so anyone on the team can click "Continue with Facebook".
     */
    public function saveConfig(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'app_id' => 'required|string|max:120',
            'app_secret' => 'nullable|string|max:255',
        ]);

        $existing = $this->metaOAuthService->getOAuthConfig($request->getSchemeAndHttpHost());
        if (empty($validated['app_secret']) && $existing['app_secret'] === '') {
            return response()->json([
                'status' => 'error',
                'message' => 'Meta App Secret is required for first-time setup.',
            ], 422);
        }

        $saved = $this->metaOAuthService->saveOAuthConfig(
            $validated['app_id'],
            $validated['app_secret'] ?? null,
            $request->user()?->id
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Meta App saved! You can now click "Continue with Facebook" to connect your Facebook Pages.',
            'data' => [
                'configured' => $saved['configured'],
                'source' => $saved['source'],
                'app_id' => $saved['app_id'],
                'has_app_secret' => $saved['app_secret'] !== '',
                'redirect_uri' => $saved['redirect_uri'],
            ],
        ]);
    }

    /**
     * Start StreamYard-style "Continue with Facebook" OAuth flow.
     */
    public function start(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'return_path' => 'nullable|string|max:120',
            'include_instagram' => 'nullable|boolean',
        ]);

        try {
            $url = $this->metaOAuthService->buildAuthorizationUrl(
                (int) $request->user()->id,
                $validated['return_path'] ?? '/connector/destinations',
                (bool) ($validated['include_instagram'] ?? true),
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
     * Public Meta OAuth callback endpoint. Fetches managed pages & redirects to frontend Page Picker.
     */
    public function callback(Request $request): RedirectResponse
    {
        $configuredFrontend = trim((string) config('app.frontend_url', ''));
        $frontendBase = rtrim($configuredFrontend !== '' ? $configuredFrontend : $request->getSchemeAndHttpHost(), '/');
        if (str_contains($frontendBase, 'localhost') && ! str_contains($request->getHost(), 'localhost') && $request->getHost() !== '127.0.0.1') {
            $frontendBase = $request->getSchemeAndHttpHost();
        }

        if ($request->filled('error')) {
            $errMsg = (string) ($request->query('error_message') ?: $request->query('error_description') ?: $request->query('error'));
            return redirect()->away($frontendBase . '/connector/destinations?fb_error=' . urlencode('Facebook login cancelled: ' . $errMsg));
        }

        $code = (string) $request->query('code', '');
        $state = (string) $request->query('state', '');

        if ($code === '' || $state === '') {
            return redirect()->away($frontendBase . '/connector/destinations?fb_error=' . urlencode('Missing authorization code or state from Facebook.'));
        }

        try {
            $result = $this->metaOAuthService->handleOAuthCallback($code, $state, $request->getSchemeAndHttpHost());
            $returnPath = $result['return_path'] ?? '/connector/destinations';

            $query = http_build_query([
                'fb_select' => $result['selection_token'],
            ]);

            return redirect()->away($frontendBase . $returnPath . '?' . $query);
        } catch (\Throwable $e) {
            return redirect()->away($frontendBase . '/connector/destinations?fb_error=' . urlencode($e->getMessage()));
        }
    }

    /**
     * List pending Facebook Pages returned by OAuth callback for the StreamYard-style page picker.
     */
    public function pendingPages(Request $request, string $selectionToken): JsonResponse
    {
        try {
            $pages = $this->metaOAuthService->getPendingPages($selectionToken, (int) $request->user()->id);

            return response()->json([
                'status' => 'success',
                'data' => $pages,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Finalize connection for user-selected Facebook Pages (and optional linked Instagram Business accounts).
     */
    public function connectPages(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'selection_token' => 'required|string',
            'page_ids' => 'required|array|min:1',
            'page_ids.*' => 'required|string',
            'connect_linked_instagram' => 'nullable|boolean',
        ]);

        try {
            $connected = $this->metaOAuthService->connectSelectedPages(
                $validated['selection_token'],
                (int) $request->user()->id,
                $validated['page_ids'],
                (bool) ($validated['connect_linked_instagram'] ?? true)
            );

            $names = collect($connected)->pluck('name')->implode(', ');

            return response()->json([
                'status' => 'success',
                'message' => 'Connected successfully: ' . $names,
                'data' => $connected,
            ], 201);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
