<?php

use App\Http\Controllers\Api\AiContentStudioController;
use App\Http\Controllers\Api\AnalyticsReportController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CallCenterController;
use App\Http\Controllers\Api\CallCenterWebhookController;
use App\Http\Controllers\Api\CallHistoryController;
use App\Http\Controllers\Api\CampaignController;
use App\Http\Controllers\Api\CommentAutomationController;
use App\Http\Controllers\Api\ConversationController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\FollowUpController;
use App\Http\Controllers\Api\ImportController;
use App\Http\Controllers\Api\IntegrationController;
use App\Http\Controllers\Api\MetaOAuthController;
use App\Http\Controllers\Api\MetaWebhookController;
use App\Http\Controllers\Api\ModeratorAnalyticsController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\SavedMessageController;
use App\Http\Controllers\Api\SocialAccountController;
use App\Http\Controllers\Api\SocialPublisherController;
use App\Http\Controllers\Api\StudentController;
use App\Http\Controllers\Api\StudentGroupController;
use App\Http\Controllers\Api\SuppressionController;
use App\Http\Controllers\Api\SystemAdminController;
use App\Http\Controllers\Api\TeamController;
use App\Http\Controllers\Api\VoiceTemplateController;
use App\Http\Controllers\Api\WebhookController;
use App\Http\Controllers\Api\YoutubeOAuthController;
use Illuminate\Support\Facades\Route;

// Health Check
Route::get('/health', function () {
    return response()->json([
        'success' => true,
        'app' => config('app.name'),
        'mode' => \App\Models\IntegrationSetting::epbx()->mode?->value ?? config('epbx.mode', 'mock'),
        'timezone' => config('app.timezone'),
        'timestamp' => now()->toIso8601String(),
    ]);
});

// Public Authentication Routes (No public registration)
Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:20,1');
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:10,1');
});

// Public ePBX Webhook Endpoint (GET & POST, token-hash authenticated, no browser CSRF)
Route::match(['get', 'post'], '/webhooks/epbx', [WebhookController::class, 'handleEpbx'])
    ->middleware('throttle:240,1');

// Public Meta Webhooks (Facebook, Instagram, WhatsApp)
Route::get('/webhooks/facebook', [MetaWebhookController::class, 'verify']);
Route::post('/webhooks/facebook', [MetaWebhookController::class, 'handleFacebook']);
Route::get('/webhooks/instagram', [MetaWebhookController::class, 'verify']);
Route::post('/webhooks/instagram', [MetaWebhookController::class, 'handleFacebook']);
Route::get('/webhooks/whatsapp', [MetaWebhookController::class, 'verify']);
Route::post('/webhooks/whatsapp', [MetaWebhookController::class, 'handleFacebook']);

// Public ePBX Call Center Webhook & Recording Stream
Route::match(['get', 'post'], '/webhooks/epbx-callcenter', [CallCenterWebhookController::class, 'handle']);
Route::get('/call-center/recordings/{uniqueid}', [CallCenterController::class, 'streamRecording']);

// Public Google / YouTube & Meta / Facebook OAuth 2.0 Callbacks (validated via one-time cached state tokens)
Route::get('/oauth/youtube/callback', [YoutubeOAuthController::class, 'callback']);
Route::get('/oauth/facebook/callback', [MetaOAuthController::class, 'callback']);

// Authenticated Application Routes
Route::middleware(['auth:sanctum', 'active'])->group(function () {
    // Auth & Session Management
    Route::prefix('auth')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/change-password', [AuthController::class, 'changePassword']);
        Route::get('/sessions', [AuthController::class, 'sessions']);
        Route::delete('/sessions/{tokenId}', [AuthController::class, 'revokeSession']);
    });

    // Dashboard
    Route::prefix('dashboard')->middleware('permission:dashboard.view')->group(function () {
        Route::get('/stats', [DashboardController::class, 'stats']);
        Route::get('/activity', [DashboardController::class, 'activity']);
    });

    // Students CRM
    Route::prefix('students')->group(function () {
        Route::get('/', [StudentController::class, 'index'])->middleware('permission:students.view');
        Route::get('/filter-options', [StudentController::class, 'filterOptions'])->middleware('permission:students.view');
        Route::get('/export', [StudentController::class, 'export'])->middleware('permission:reports.export');
        Route::post('/', [StudentController::class, 'store'])->middleware('permission:students.manage');
        Route::post('/bulk-archive', [StudentController::class, 'bulkArchive'])->middleware('permission:students.manage');
        Route::post('/bulk-verify-consent', [StudentController::class, 'bulkVerifyConsent'])->middleware('permission:students.manage');
        Route::get('/{student}', [StudentController::class, 'show'])->middleware('permission:students.view');
        Route::put('/{student}', [StudentController::class, 'update'])->middleware('permission:students.manage');
        Route::delete('/{student}', [StudentController::class, 'destroy'])->middleware('permission:students.manage');
        Route::post('/{student}/merge', [StudentController::class, 'merge'])->middleware('permission:students.manage');
    });

    // Suppression List
    Route::prefix('suppression')->group(function () {
        Route::get('/', [SuppressionController::class, 'index'])->middleware('permission:suppression.view');
        Route::post('/', [SuppressionController::class, 'store'])->middleware('permission:suppression.manage');
        Route::delete('/{suppression}', [SuppressionController::class, 'destroy'])->middleware('permission:suppression.manage');
    });

    // Student Imports
    Route::prefix('imports')->group(function () {
        Route::get('/', [ImportController::class, 'index'])->middleware('permission:students.import');
        Route::get('/sample-template', [ImportController::class, 'sampleTemplate'])->middleware('permission:students.import');
        Route::post('/students/preview', [ImportController::class, 'preview'])->middleware('permission:students.import');
        Route::post('/students/confirm', [ImportController::class, 'confirm'])->middleware('permission:students.import');
        Route::post('/{import}/revalidate', [ImportController::class, 'revalidate'])->middleware('permission:students.import');
        Route::get('/{import}', [ImportController::class, 'show'])->middleware('permission:students.import');
        Route::get('/{import}/errors', [ImportController::class, 'downloadErrors'])->middleware('permission:students.import');
    });

    // Student Groups
    Route::prefix('groups')->group(function () {
        Route::get('/', [StudentGroupController::class, 'index'])->middleware('permission:groups.view');
        Route::post('/', [StudentGroupController::class, 'store'])->middleware('permission:groups.manage');
        Route::get('/{group}', [StudentGroupController::class, 'show'])->middleware('permission:groups.view');
        Route::put('/{group}', [StudentGroupController::class, 'update'])->middleware('permission:groups.manage');
        Route::delete('/{group}', [StudentGroupController::class, 'destroy'])->middleware('permission:groups.manage');
        Route::post('/{group}/members', [StudentGroupController::class, 'addMembers'])->middleware('permission:groups.manage');
        Route::delete('/{group}/members/{studentId}', [StudentGroupController::class, 'removeMember'])->middleware('permission:groups.manage');
        Route::get('/{group}/export', [StudentGroupController::class, 'export'])->middleware('permission:reports.export');
    });

    // Voice Templates
    Route::prefix('voice-templates')->group(function () {
        Route::get('/', [VoiceTemplateController::class, 'index'])->middleware('permission:templates.view');
        Route::post('/preview', [VoiceTemplateController::class, 'preview'])->middleware('permission:templates.view');
        Route::post('/', [VoiceTemplateController::class, 'store'])->middleware('permission:templates.manage');
        Route::put('/{voiceTemplate}', [VoiceTemplateController::class, 'update'])->middleware('permission:templates.manage');
        Route::delete('/{voiceTemplate}', [VoiceTemplateController::class, 'destroy'])->middleware('permission:templates.manage');
    });

    // Campaigns
    Route::prefix('campaigns')->group(function () {
        Route::get('/', [CampaignController::class, 'index'])->middleware('permission:campaigns.view');
        Route::post('/estimate-audience', [CampaignController::class, 'estimateAudience'])->middleware('permission:campaigns.manage');
        Route::post('/', [CampaignController::class, 'store'])->middleware('permission:campaigns.manage');
        Route::get('/{campaign}', [CampaignController::class, 'show'])->middleware('permission:campaigns.view');
        Route::put('/{campaign}', [CampaignController::class, 'update'])->middleware('permission:campaigns.manage');
        Route::delete('/{campaign}', [CampaignController::class, 'destroy'])->middleware('permission:campaigns.manage');
        Route::post('/{campaign}/test-call', [CampaignController::class, 'testCall'])->middleware('permission:campaigns.test_call');
        Route::post('/{campaign}/launch', [CampaignController::class, 'launch'])->middleware('permission:campaigns.control');
        Route::post('/{campaign}/pause', [CampaignController::class, 'pause'])->middleware('permission:campaigns.control');
        Route::post('/{campaign}/resume', [CampaignController::class, 'resume'])->middleware('permission:campaigns.control');
        Route::post('/{campaign}/stop', [CampaignController::class, 'stop'])->middleware('permission:campaigns.control');
        Route::post('/{campaign}/duplicate', [CampaignController::class, 'duplicate'])->middleware('permission:campaigns.manage');
        Route::get('/{campaign}/analytics', [CampaignController::class, 'analytics'])->middleware('permission:campaigns.view');
        Route::get('/{campaign}/recipients', [CampaignController::class, 'recipients'])->middleware('permission:campaigns.view');
        Route::get('/{campaign}/export', [CampaignController::class, 'export'])->middleware('permission:reports.export');
    });

    // Call History & CDR Reconciliation
    Route::prefix('calls')->group(function () {
        Route::get('/', [CallHistoryController::class, 'index'])->middleware('permission:calls.view');
        Route::get('/export', [CallHistoryController::class, 'export'])->middleware('permission:reports.export');
        Route::post('/reconcile-cdr', [CallHistoryController::class, 'reconcileCdr'])->middleware('permission:calls.reconcile');
        Route::get('/{call}', [CallHistoryController::class, 'show'])->middleware('permission:calls.view');
    });

    // Follow-up CRM
    Route::prefix('follow-ups')->group(function () {
        Route::get('/', [FollowUpController::class, 'index'])->middleware('permission:followups.view');
        Route::get('/workload', [FollowUpController::class, 'workload'])->middleware('permission:followups.view');
        Route::get('/export', [FollowUpController::class, 'export'])->middleware('permission:reports.export');
        Route::post('/', [FollowUpController::class, 'store'])->middleware('permission:followups.manage');
        Route::put('/{followUp}', [FollowUpController::class, 'update'])->middleware('permission:followups.manage');
        Route::post('/{followUp}/notes', [FollowUpController::class, 'addNote'])->middleware('permission:followups.manage');
    });

    // Analytics & Reports
    Route::get('/analytics/overview', [AnalyticsReportController::class, 'overview'])->middleware('permission:analytics.view');
    Route::get('/reports/export', [AnalyticsReportController::class, 'exportReport'])->middleware('permission:reports.export');

    // ePBX Integration & Webhook Monitor (Super Admin only for config)
    Route::prefix('integrations/epbx')->group(function () {
        Route::get('/', [IntegrationController::class, 'show'])->middleware('permission:integrations.manage');
        Route::put('/', [IntegrationController::class, 'update'])->middleware('permission:integrations.manage');
        Route::post('/test', [IntegrationController::class, 'testConnection'])->middleware('permission:integrations.manage');
        Route::get('/balance', [IntegrationController::class, 'refreshBalance'])->middleware('permission:wallet.view');
        Route::post('/test-call', [IntegrationController::class, 'sendTestCall'])->middleware('permission:campaigns.test_call');
    });
    Route::get('/webhooks/events', [WebhookController::class, 'events'])->middleware('permission:integrations.manage');
    Route::get('/wallet/usage', [IntegrationController::class, 'walletUsage'])->middleware('permission:wallet.view');

    // Team Members & Roles
    Route::prefix('team')->middleware('permission:users.manage')->group(function () {
        Route::get('/', [TeamController::class, 'index']);
        Route::post('/', [TeamController::class, 'store']);
        Route::put('/{user}', [TeamController::class, 'update']);
        Route::delete('/{user}', [TeamController::class, 'destroy']);
    });
    Route::get('/roles', [TeamController::class, 'roles'])->middleware('permission:users.manage');

    // Activity Logs & Settings
    Route::get('/activity-logs', [SystemAdminController::class, 'activityLogs'])->middleware('permission:activity_logs.view');
    Route::get('/settings', [SystemAdminController::class, 'getSettings'])->middleware('permission:settings.manage');
    Route::put('/settings', [SystemAdminController::class, 'updateSettings'])->middleware('permission:settings.manage');

    // === Omnichannel Inbox, Social Channels, Comments & Moderator Analytics (ported from NexFlow) ===

    // Social Accounts & Channels
    Route::post('/social-accounts/verify-all-tokens', [SocialAccountController::class, 'verifyAllTokens'])->middleware('permission:channels.manage');
    Route::get('/social-accounts', [SocialAccountController::class, 'index'])->middleware('permission:inbox.view');
    Route::post('/social-accounts', [SocialAccountController::class, 'store'])->middleware('permission:channels.manage');
    Route::get('/social-accounts/{socialAccount}', [SocialAccountController::class, 'show'])->middleware('permission:inbox.view');
    Route::put('/social-accounts/{socialAccount}', [SocialAccountController::class, 'update'])->middleware('permission:channels.manage');
    Route::delete('/social-accounts/{socialAccount}', [SocialAccountController::class, 'destroy'])->middleware('permission:channels.manage');
    Route::get('/social-accounts/{socialAccount}/diagnostics', [SocialAccountController::class, 'diagnostics'])->middleware('permission:channels.manage');
    Route::post('/social-accounts/{socialAccount}/disconnect', [SocialAccountController::class, 'disconnect'])->middleware('permission:channels.manage');
    Route::post('/social-accounts/{socialAccount}/reconnect', [SocialAccountController::class, 'reconnect'])->middleware('permission:channels.manage');
    Route::post('/social-accounts/{socialAccount}/subscribe-webhooks', [SocialAccountController::class, 'subscribeWebhooks'])->middleware('permission:channels.manage');

    // Unified Omnichannel Inbox
    Route::middleware('permission:inbox.view')->group(function () {
        Route::post('/conversations/sync-names', [ConversationController::class, 'syncNames']);
        Route::post('/conversations/sync-inbox', [ConversationController::class, 'syncInboxFromGraph']);
        Route::get('/conversations', [ConversationController::class, 'index']);
        Route::get('/conversations/{conversation}', [ConversationController::class, 'show']);
        Route::get('/conversations/{conversation}/latest-messages', [ConversationController::class, 'latestMessages']);
        Route::post('/conversations/{conversation}/sync', [ConversationController::class, 'sync']);
    });
    Route::middleware('permission:inbox.reply')->group(function () {
        Route::post('/conversations/{conversation}/messages', [ConversationController::class, 'sendMessage']);
        Route::post('/conversations/{conversation}/messages/{message}/react', [ConversationController::class, 'reactMessage']);
        Route::post('/conversations/{conversation}/suggest-reply', [ConversationController::class, 'suggestReply']);
        Route::post('/conversations/{conversation}/takeover', [ConversationController::class, 'toggleTakeover']);
        Route::put('/conversations/{conversation}/status', [ConversationController::class, 'updateStatus']);
        Route::post('/conversations/{conversation}/assign', [ConversationController::class, 'assign']);
    });

    // Shortcuts & Saved Messages / Quick Replies
    Route::get('/saved-messages', [SavedMessageController::class, 'index'])->middleware('permission:inbox.view');
    Route::get('/saved-messages/{savedMessage}', [SavedMessageController::class, 'show'])->middleware('permission:inbox.view');
    Route::post('/saved-messages/{savedMessage}/use', [SavedMessageController::class, 'incrementUsage'])->middleware('permission:inbox.reply');
    Route::middleware('permission:saved_messages.manage')->group(function () {
        Route::post('/saved-messages', [SavedMessageController::class, 'store']);
        Route::post('/saved-messages/upload-image', [SavedMessageController::class, 'uploadImage']);
        Route::put('/saved-messages/{savedMessage}', [SavedMessageController::class, 'update']);
        Route::delete('/saved-messages/{savedMessage}', [SavedMessageController::class, 'destroy']);
    });

    // Social Posts & Comment Replies
    Route::middleware('permission:comments.manage')->group(function () {
        Route::get('/posts', [CommentAutomationController::class, 'posts']);
        Route::post('/posts/sync', [CommentAutomationController::class, 'syncPosts']);
        Route::put('/posts/{post}', [CommentAutomationController::class, 'updatePost']);
        Route::get('/comments', [CommentAutomationController::class, 'comments']);
        Route::post('/comments/{comment}/reply', [CommentAutomationController::class, 'replyToComment']);
        Route::post('/comments/{comment}/approve', [CommentAutomationController::class, 'approveReply']);
        Route::get('/automation/comment-instructions', [CommentAutomationController::class, 'getCommentInstructions']);
        Route::post('/automation/comment-instructions', [CommentAutomationController::class, 'updateCommentInstructions']);
    });

    // System Notifications
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllAsRead']);
    Route::put('/notifications/{notification}/read', [NotificationController::class, 'markAsRead']);
    Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy']);

    // Moderator Reply Tracking & Performance Analytics
    Route::get('/analytics/moderators', [ModeratorAnalyticsController::class, 'moderatorPerformance'])->middleware('permission:moderators.view');
    Route::get('/system/meta-webhooks', [ModeratorAnalyticsController::class, 'webhookEvents'])->middleware('permission:channels.manage');

    // Agent list for Inbox assignment dropdown (non-sensitive fields only)
    Route::get('/users', function () {
        $users = \App\Models\User::with('roles')
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn ($u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->primaryRole()?->name ?? 'staff',
                'avatar_url' => $u->avatar_url,
            ]);

        return response()->json(['status' => 'success', 'data' => $users]);
    })->middleware('permission:inbox.view');

    // === AI Calling Studio, IP Call Center & Recordings (ported from NexFlow) ===
    Route::middleware('permission:calls.view')->group(function () {
        Route::get('/call-center/settings', [CallCenterController::class, 'getSettings']);
        Route::get('/call-center/logs', [CallCenterController::class, 'getCallLogs']);
        Route::post('/call-center/logs', [CallCenterController::class, 'storeCallLog']);
        Route::put('/call-center/logs/{callLog}', [CallCenterController::class, 'updateCallLog']);
        Route::post('/call-center/sync-logs', [CallCenterController::class, 'syncLogs']);
        Route::get('/call-center/recordings', [CallCenterController::class, 'getRecordings']);
        Route::get('/call-center/customer-lookup', [CallCenterController::class, 'lookupCustomer']);
        Route::post('/call-center/originate', [CallCenterController::class, 'originateCall']);
        Route::post('/call-center/ai-order-confirmation/test-call', [CallCenterController::class, 'testAiOrderCall']);
    });
    Route::middleware('permission:integrations.manage')->group(function () {
        Route::post('/call-center/settings', [CallCenterController::class, 'saveSettings']);
        Route::post('/call-center/test-connection', [CallCenterController::class, 'testConnection']);
    });

    // === Multi-Platform Social Publisher (Facebook, Instagram & YouTube) ===
    Route::middleware('permission:channels.manage')->group(function () {
        Route::get('/oauth/youtube/config', [YoutubeOAuthController::class, 'config']);
        Route::post('/oauth/youtube/config', [YoutubeOAuthController::class, 'saveConfig']);
        Route::post('/oauth/youtube/start', [YoutubeOAuthController::class, 'start']);
        Route::post('/oauth/youtube/sync', [YoutubeOAuthController::class, 'sync']);

        Route::get('/oauth/facebook/config', [MetaOAuthController::class, 'config']);
        Route::post('/oauth/facebook/config', [MetaOAuthController::class, 'saveConfig']);
        Route::post('/oauth/facebook/start', [MetaOAuthController::class, 'start']);
        Route::get('/oauth/facebook/pending/{selectionToken}', [MetaOAuthController::class, 'pendingPages']);
        Route::post('/oauth/facebook/connect-pages', [MetaOAuthController::class, 'connectPages']);

        Route::get('/publisher/accounts', [SocialPublisherController::class, 'accounts']);
        Route::post('/publisher/youtube', [SocialPublisherController::class, 'connectYoutube']);
        Route::delete('/publisher/youtube/{youtubeAccount}', [SocialPublisherController::class, 'deleteYoutube']);
        Route::post('/publisher/telegram', [SocialPublisherController::class, 'connectTelegram']);
        Route::delete('/publisher/telegram/{telegramChannel}', [SocialPublisherController::class, 'deleteTelegram']);
        Route::get('/publisher/posts', [SocialPublisherController::class, 'index']);
        Route::post('/publisher/upload-chunk', [SocialPublisherController::class, 'uploadChunk']);
        Route::post('/publisher/posts', [SocialPublisherController::class, 'store']);
        Route::post('/publisher/posts/{publishedPost}/publish', [SocialPublisherController::class, 'publish']);
        Route::delete('/publisher/posts/{publishedPost}', [SocialPublisherController::class, 'destroy']);

        // === AI Content Studio (OpenAI Daily Static Posts + Image Prompts + 1-Click Publish) ===
        Route::get('/ai-studio/config', [AiContentStudioController::class, 'getConfig']);
        Route::post('/ai-studio/config', [AiContentStudioController::class, 'saveConfig']);
        Route::post('/ai-studio/test-connection', [AiContentStudioController::class, 'testConnection']);

        Route::get('/ai-studio/profiles', [AiContentStudioController::class, 'profiles']);
        Route::post('/ai-studio/profiles', [AiContentStudioController::class, 'storeProfile']);
        Route::put('/ai-studio/profiles/{profile}', [AiContentStudioController::class, 'updateProfile']);
        Route::delete('/ai-studio/profiles/{profile}', [AiContentStudioController::class, 'destroyProfile']);

        Route::get('/ai-studio/references', [AiContentStudioController::class, 'references']);
        Route::post('/ai-studio/references', [AiContentStudioController::class, 'storeReference']);
        Route::post('/ai-studio/references/{reference}/refresh', [AiContentStudioController::class, 'refreshReference']);
        Route::delete('/ai-studio/references/{reference}', [AiContentStudioController::class, 'destroyReference']);

        Route::get('/ai-studio/suggestions', [AiContentStudioController::class, 'suggestions']);
        Route::post('/ai-studio/suggestions/generate', [AiContentStudioController::class, 'generateSuggestions']);
        Route::put('/ai-studio/suggestions/{suggestion}', [AiContentStudioController::class, 'updateSuggestion']);
        Route::post('/ai-studio/suggestions/{suggestion}/upload-image', [AiContentStudioController::class, 'uploadImage']);
        Route::post('/ai-studio/suggestions/{suggestion}/generate-image', [AiContentStudioController::class, 'generateImage']);
        Route::post('/ai-studio/suggestions/{suggestion}/publish', [AiContentStudioController::class, 'publishSuggestion']);
        Route::delete('/ai-studio/suggestions/{suggestion}', [AiContentStudioController::class, 'destroySuggestion']);
    });
});
