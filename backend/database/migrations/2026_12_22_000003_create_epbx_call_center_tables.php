<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('epbx_settings')) {
            Schema::create('epbx_settings', function (Blueprint $table) {
                $table->id();
                $table->string('provider', 50)->default('epbx_bd');
                $table->string('api_base_url', 255)->default('https://epbx.bd/api/v1');
                $table->text('api_token')->nullable();
                $table->string('trunk_number', 50)->nullable();
                $table->string('default_extension', 20)->nullable();
                $table->string('extension_password', 255)->nullable();
                $table->string('sip_server', 100)->nullable()->default('103.15.140.151');
                $table->string('sip_port', 10)->nullable()->default('5060');
                $table->string('web_dialer_url', 255)->nullable();
                $table->string('webhook_secret', 100)->nullable();
                $table->boolean('is_enabled')->default(false);
                $table->boolean('auto_call_orders_enabled')->default(false);
                $table->string('auto_call_orders_trigger', 30)->default('auto_on_order');
                $table->unsignedInteger('auto_call_delay_seconds')->default(60);
                $table->text('order_call_custom_text')->nullable();
                $table->text('order_call_confirm_text')->nullable();
                $table->text('order_call_cancel_text')->nullable();
                $table->string('order_call_key_1_action', 30)->default('hangup');
                $table->string('order_call_key_1_status', 30)->default('confirmed');
                $table->string('order_call_key_1_wc_status', 30)->default('processing');
                $table->string('order_call_key_2_action', 30)->default('hangup');
                $table->string('order_call_key_2_status', 30)->default('cancelled');
                $table->string('order_call_key_2_wc_status', 30)->default('cancelled');
                $table->string('order_call_no_answer_status', 30)->default('pending_confirmation');
                $table->unsignedInteger('auto_call_max_retries')->default(2);
                $table->string('order_call_agent_extension', 20)->nullable();
                $table->decimal('last_balance', 10, 2)->nullable();
                $table->timestamp('last_checked_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('call_logs')) {
            Schema::create('call_logs', function (Blueprint $table) {
                $table->id();
                $table->string('call_session_id', 100)->nullable()->unique();
                $table->enum('direction', ['outbound', 'inbound'])->default('outbound');
                $table->string('customer_phone', 30);
                $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
                $table->unsignedBigInteger('order_id')->nullable()->index();
                $table->foreignId('agent_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('agent_extension', 20)->default('101');
                $table->string('trunk_number', 50)->nullable();
                $table->enum('status', ['initiated', 'ringing', 'answered', 'busy', 'no_answer', 'failed'])->default('initiated');
                $table->unsignedInteger('duration_seconds')->default(0);
                $table->string('recording_url', 500)->nullable();
                $table->decimal('cost', 8, 2)->default(0.00);
                $table->string('disposition', 50)->nullable();
                $table->text('notes')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('answered_at')->nullable();
                $table->timestamp('ended_at')->nullable();
                $table->timestamps();

                $table->index('customer_phone');
                $table->index('agent_user_id');
                $table->index('status');
                $table->index('created_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('call_logs');
        Schema::dropIfExists('epbx_settings');
    }
};
