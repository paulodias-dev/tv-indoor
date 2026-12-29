<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bi_alerts', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 50);
            $table->string('severity', 20)->default('warning');
            $table->string('status', 20)->default('open');
            $table->string('fingerprint', 191);
            $table->string('title', 180);
            $table->text('message');
            $table->json('context')->nullable();
            $table->timestamp('first_detected_at');
            $table->timestamp('last_detected_at');
            $table->timestamp('read_at')->nullable();
            $table->foreignId('read_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index(['client_id', 'status', 'last_detected_at']);
            $table->index(['type', 'status', 'last_detected_at']);
            $table->index('fingerprint');
        });

        Schema::create('bi_playback_daily', function (Blueprint $table): void {
            $table->id();
            $table->date('day');
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('tv_device_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('advertisement_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('media_asset_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->string('aggregation_key', 191)->unique();
            $table->unsignedBigInteger('started_count')->default(0);
            $table->unsignedBigInteger('completed_count')->default(0);
            $table->unsignedBigInteger('failed_count')->default(0);
            $table->unsignedBigInteger('duration_ms')->default(0);
            $table->timestamp('aggregated_at');
            $table->timestamps();
            $table->index(['client_id', 'day']);
            $table->index(['day', 'aggregated_at']);
        });

        Schema::create('retention_runs', function (Blueprint $table): void {
            $table->id();
            $table->string('mode', 12)->default('dry_run');
            $table->string('status', 20)->default('running');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('held_count')->default(0);
            $table->json('counts')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
            $table->index(['status', 'started_at']);
        });

        Schema::create('retention_holds', function (Blueprint $table): void {
            $table->id();
            $table->string('entity_type', 50);
            $table->unsignedBigInteger('entity_id');
            $table->text('reason');
            $table->string('status', 20)->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
            $table->index(['entity_type', 'entity_id', 'status']);
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        foreach (['retention_holds', 'retention_runs', 'bi_playback_daily', 'bi_alerts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
