<?php

use App\Http\Controllers\Api\AnalyticsReportController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CallHistoryController;
use App\Http\Controllers\Api\CampaignController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\FollowUpController;
use App\Http\Controllers\Api\ImportController;
use App\Http\Controllers\Api\IntegrationController;
use App\Http\Controllers\Api\StudentController;
use App\Http\Controllers\Api\StudentGroupController;
use App\Http\Controllers\Api\SuppressionController;
use App\Http\Controllers\Api\SystemAdminController;
use App\Http\Controllers\Api\TeamController;
use App\Http\Controllers\Api\VoiceTemplateController;
use App\Http\Controllers\Api\WebhookController;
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
});
