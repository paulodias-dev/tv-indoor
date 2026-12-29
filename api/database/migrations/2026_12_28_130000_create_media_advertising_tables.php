<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_assets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->string('scope', 12)->default('client');
            $table->string('title', 180);
            $table->string('media_type', 15);
            $table->string('status', 20)->default('uploading');
            $table->string('orientation', 12)->default('unknown');
            $table->string('mime_type', 120);
            $table->string('extension', 20)->nullable();
            $table->unsignedBigInteger('original_bytes')->default(0);
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->char('checksum_sha256', 64)->nullable();
            $table->string('storage_key', 500);
            $table->string('error_code', 60)->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('last_played_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
            $table->index(['client_id', 'status', 'media_type']);
            $table->index(['client_id', 'orientation']);
            $table->index(['last_played_at', 'created_at']);
        });

        Schema::create('media_objects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('media_asset_id')->constrained('media_assets')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('disk', 80);
            $table->string('storage_key', 500);
            $table->unsignedBigInteger('bytes')->default(0);
            $table->char('checksum_sha256', 64)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
            $table->unique(['disk', 'storage_key']);
            $table->index(['media_asset_id', 'kind', 'status']);
        });

        Schema::create('media_jobs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('media_asset_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->string('job_type', 30);
            $table->string('idempotency_key', 180)->unique();
            $table->string('status', 20)->default('queued');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->json('payload')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'job_type']);
        });

        Schema::create('media_exports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('queued');
            $table->string('disk', 80)->nullable();
            $table->string('storage_key', 500)->nullable();
            $table->unsignedBigInteger('bytes')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->json('manifest')->nullable();
            $table->text('error')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
            $table->index(['expires_at', 'status']);
        });

        Schema::create('media_export_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('media_export_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_asset_id')->constrained('media_assets')->restrictOnDelete();
            $table->string('status', 20)->default('queued');
            $table->unsignedBigInteger('bytes')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
            $table->unique(['media_export_id', 'media_asset_id']);
        });

        Schema::create('media_deletion_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('media_asset_id')->nullable();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 180)->nullable();
            $table->unsignedBigInteger('bytes_before')->default(0);
            $table->text('motive');
            $table->json('links')->nullable();
            $table->json('result')->nullable();
            $table->timestamp('created_at')->index();
        });

        Schema::create('advertisements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_fallback')->default(false);
            $table->string('title', 180);
            $table->string('category', 120)->nullable();
            $table->text('description')->nullable();
            $table->string('status', 20)->default('draft');
            $table->unsignedSmallInteger('duration_seconds')->default(60);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('timezone', 64)->default('America/Maceio');
            $table->unsignedInteger('sort_order')->default(0);
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('previewed_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();
            $table->index(['client_id', 'status', 'starts_at', 'ends_at']);
            $table->index(['is_fallback', 'status']);
        });

        Schema::create('ad_variants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('advertisement_id')->constrained()->cascadeOnDelete();
            $table->string('orientation', 12);
            $table->foreignId('media_asset_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->foreignId('audio_asset_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->foreignId('rendered_media_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->unsignedTinyInteger('volume_percent')->default(100);
            $table->string('status', 20)->default('draft');
            $table->unsignedSmallInteger('duration_seconds')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
            $table->unique(['advertisement_id', 'orientation']);
            $table->index(['media_asset_id', 'status']);
        });

        Schema::create('ad_targets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('advertisement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('point_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('tv_device_id')->nullable()->constrained()->nullOnDelete();
            $table->string('target_hash', 191);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['advertisement_id', 'target_hash']);
            $table->index(['client_id', 'unit_id', 'point_id', 'tv_device_id']);
        });

        Schema::create('ad_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('advertisement_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('status', 20);
            $table->json('snapshot');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('previewed_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['advertisement_id', 'version']);
        });

        Schema::create('manifest_revisions', function (Blueprint $table): void {
            $table->id();
            $table->string('scope_key', 100)->unique();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->string('orientation', 12);
            $table->unsignedBigInteger('revision')->default(1);
            $table->timestamps();
            $table->index(['client_id', 'orientation']);
        });
    }

    public function down(): void
    {
        foreach (['manifest_revisions', 'ad_versions', 'ad_targets', 'ad_variants', 'advertisements', 'media_deletion_logs', 'media_export_items', 'media_exports', 'media_jobs', 'media_objects', 'media_assets'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
