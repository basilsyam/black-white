<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recipient_id')->constrained('users')->cascadeOnDelete();
            $table->string('notification_type', 48)->index();
            $table->string('event_key', 140);
            $table->string('translation_key', 120);
            $table->json('translation_params');
            $table->string('entity_type', 32);
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->string('required_permission', 64)->nullable();
            $table->string('priority', 16)->default('normal');
            $table->timestamp('read_at')->nullable()->index();
            $table->timestamp('dismissed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['recipient_id', 'event_key'], 'admin_notifications_recipient_event_unique');
            $table->index(['recipient_id', 'read_at', 'id'], 'admin_notifications_unread_idx');
        });

        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('value', 255);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('updated_at')->nullable();
        });

        DB::table('notification_preferences')->insert([
            ['key' => 'pending_new_minutes', 'value' => '30', 'updated_at' => now()],
            ['key' => 'pending_awaiting_minutes', 'value' => '120', 'updated_at' => now()],
            ['key' => 'reminder_repeat_minutes', 'value' => '60', 'updated_at' => now()],
            ['key' => 'polling_interval_ms', 'value' => '15000', 'updated_at' => now()],
            ['key' => 'enable_non_critical', 'value' => '1', 'updated_at' => now()],
        ]);

        Schema::create('outbound_messages', function (Blueprint $table) {
            $table->id();
            $table->string('message_uuid', 36)->unique();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('purpose', 40);
            $table->string('channel', 24)->default('whatsapp');
            $table->string('recipient_phone', 32);
            $table->string('language', 2);
            $table->string('template_key', 64);
            $table->string('template_revision', 24)->default('v1');
            $table->text('rendered_body');
            $table->json('payload_snapshot');
            $table->string('status', 40)->default('awaiting_provider_configuration')->index();
            $table->unsignedInteger('attempt_count')->default(0);
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('next_retry_at')->nullable()->index();
            $table->string('provider_message_id', 120)->nullable();
            $table->text('last_error')->nullable();
            $table->boolean('requires_review')->default(false);
            $table->boolean('approved_for_historical_send')->default(false);
            $table->timestamps();

            $table->unique(['order_id', 'purpose'], 'outbound_messages_order_purpose_unique');
        });

        Schema::create('notification_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 48)->index();
            $table->foreignId('outbound_message_id')->nullable()->constrained('outbound_messages')->nullOnDelete();
            $table->json('details')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        throw new LogicException('Restore an approved backup to reverse the notifications migration.');
    }
};
