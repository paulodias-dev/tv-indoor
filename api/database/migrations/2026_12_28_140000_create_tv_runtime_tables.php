<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tv_pairings', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->string('code_display', 12);
            $table->char('code_hash', 64);
            $table->char('polling_secret_hash', 64);
            $table->string('orientation', 12);
            $table->string('status', 20)->default('pending');
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('point_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('tv_device_id')->nullable()->constrained()->nullOnDelete();
            $table->string('device_name', 120)->nullable();
            $table->string('app_version', 80)->nullable();
            $table->string('browser', 120)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->unsignedSmallInteger('poll_count')->default(0);
            $table->text('delivery_token_ciphertext')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('last_polled_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('declined_at')->nullable();
            $table->foreignId('declined_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('token_claimed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'expires_at']);
            $table->index(['client_id', 'status']);
        });

        Schema::create('tv_credentials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tv_device_id')->unique()->constrained()->restrictOnDelete();
            $table->string('token_prefix', 24);
            $table->text('token_hash');
            $table->unsignedInteger('token_version')->default(1);
            $table->timestamp('issued_at');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['token_prefix', 'revoked_at']);
        });

        Schema::create('tv_states', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tv_device_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->string('connectivity_status', 20)->default('never_connected');
            $table->string('authorization_status', 20)->default('unconfigured');
            $table->string('playback_status', 20)->default('waiting');
            $table->string('content_mode', 20)->default('neutral');
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('last_heartbeat_at')->nullable();
            $table->timestamp('last_manifest_at')->nullable();
            $table->timestamp('last_event_at')->nullable();
            $table->foreignId('current_advertisement_id')->nullable()->constrained('advertisements')->nullOnDelete();
            $table->foreignId('current_media_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->string('manifest_revision', 120)->nullable();
            $table->string('orientation', 12)->nullable();
            $table->string('app_version', 80)->nullable();
            $table->string('browser', 120)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('error_code', 80)->nullable();
            $table->string('error_message', 500)->nullable();
            $table->timestamps();
            $table->index(['client_id', 'connectivity_status']);
            $table->index(['client_id', 'last_seen_at']);
        });

        Schema::create('tv_sessions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('tv_device_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('open');
            $table->timestamp('started_at');
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('close_reason', 80)->nullable();
            $table->string('orientation', 12)->nullable();
            $table->string('app_version', 80)->nullable();
            $table->string('browser', 120)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
            $table->index(['tv_device_id', 'status']);
            $table->index(['client_id', 'started_at']);
        });

        Schema::create('tv_commands', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('tv_device_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->string('command_type', 20);
            $table->string('status', 20)->default('queued');
            $table->string('idempotency_key', 191)->unique();
            $table->json('payload')->nullable();
            $table->json('result')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('requested_at');
            $table->timestamp('expires_at');
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->unsignedSmallInteger('delivery_attempts')->default(0);
            $table->string('error_code', 80)->nullable();
            $table->string('error_message', 500)->nullable();
            $table->timestamps();
            $table->index(['tv_device_id', 'status', 'expires_at']);
            $table->index(['client_id', 'requested_at']);
        });

        Schema::create('tv_play_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tv_device_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('tv_session_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('advertisement_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('media_asset_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->string('event_id', 191);
            $table->string('event_type', 20);
            $table->timestamp('occurred_at');
            $table->timestamp('received_at');
            $table->unsignedInteger('duration_ms')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
            $table->unique(['tv_device_id', 'event_id']);
            $table->index(['client_id', 'occurred_at']);
            $table->index(['tv_device_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        foreach (['tv_play_events', 'tv_commands', 'tv_sessions', 'tv_states', 'tv_credentials', 'tv_pairings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
