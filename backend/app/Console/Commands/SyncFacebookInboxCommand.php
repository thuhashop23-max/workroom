<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\ConversationController;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SyncFacebookInboxCommand extends Command
{
    protected $signature = 'inbox:sync-facebook';

    protected $description = 'Automatically pull recent Facebook Page conversations & messages into Unified Inbox';

    public function handle(): int
    {
        try {
            $response = app(ConversationController::class)->syncInboxFromGraph();
            $data = $response->getData(true);

            if (($data['status'] ?? '') === 'success') {
                $this->info($data['message'] ?? 'Facebook inbox synced.');
                return self::SUCCESS;
            }

            $this->warn($data['message'] ?? 'Facebook inbox sync returned a warning.');
            return self::FAILURE;
        } catch (\Throwable $e) {
            Log::error('Scheduled Facebook Inbox Sync failed: ' . $e->getMessage());
            $this->error($e->getMessage());
            return self::FAILURE;
        }
    }
}
