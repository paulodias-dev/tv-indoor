<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table): void {
            $table->string('status', 20)->default('prospect')->after('active');
            $table->string('responsible_name', 150)->nullable()->after('name');
            $table->string('phone', 30)->nullable()->after('responsible_name');
            $table->string('email', 191)->nullable()->after('phone');
            $table->softDeletes();
            $table->index(['status', 'active']);
        });

        Schema::create('billing_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->unique()->constrained()->restrictOnDelete();
            $table->string('tax_id', 14)->unique();
            $table->string('legal_name', 180);
            $table->string('email', 191);
            $table->string('postal_code', 9);
            $table->string('street', 180);
            $table->string('number', 30);
            $table->string('complement', 120)->nullable();
            $table->string('neighborhood', 120);
            $table->string('city', 120);
            $table->char('state', 2);
            $table->char('country', 2)->default('BR');
            $table->timestamps();
        });

        Schema::create('units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('code', 50)->nullable();
            $table->string('address', 220)->nullable();
            $table->boolean('active')->default(true);
            $table->softDeletes();
            $table->timestamps();
            $table->unique(['client_id', 'code']);
            $table->index(['client_id', 'active']);
        });

        Schema::create('points', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('kind', 80)->nullable();
            $table->string('orientation', 12)->default('horizontal');
            $table->boolean('active')->default(true);
            $table->softDeletes();
            $table->timestamps();
            $table->index(['client_id', 'unit_id', 'active']);
        });

        Schema::create('tv_devices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('point_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('orientation', 12)->default('horizontal');
            $table->string('status', 20)->default('inventory');
            $table->boolean('active')->default(true);
            $table->text('notes')->nullable();
            $table->softDeletes();
            $table->timestamps();
            $table->index(['client_id', 'point_id', 'active']);
        });

        Schema::create('brandings', function (Blueprint $table): void {
            $table->id();
            $table->string('scope_key', 80)->unique();
            $table->string('scope', 12);
            $table->foreignId('client_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->string('display_name', 180)->nullable();
            $table->string('logo_path')->nullable();
            $table->string('background_path')->nullable();
            $table->string('primary_color', 7)->default('#2563EB');
            $table->string('secondary_color', 7)->default('#0F172A');
            $table->string('accent_color', 7)->default('#14B8A6');
            $table->string('font_color', 7)->default('#FFFFFF');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['scope', 'client_id']);
        });

        Schema::create('plans', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 80)->unique();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('plan_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->unsignedBigInteger('price_cents');
            $table->string('currency', 3)->default('BRL');
            $table->string('billing_period', 15);
            $table->unsignedSmallInteger('period_days')->nullable();
            $table->unsignedInteger('max_tvs')->nullable();
            $table->unsignedInteger('max_users')->nullable();
            $table->unsignedInteger('max_media')->nullable();
            $table->unsignedBigInteger('storage_bytes')->nullable();
            $table->json('features')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamp('effective_from');
            $table->timestamps();
            $table->unique(['plan_id', 'version']);
            $table->index(['plan_id', 'active']);
        });

        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->foreignId('plan_version_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('price_cents');
            $table->string('currency', 3)->default('BRL');
            $table->string('billing_period', 15);
            $table->unsignedSmallInteger('period_days')->nullable();
            $table->json('limits')->nullable();
            $table->json('features')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('next_due_at')->nullable();
            $table->timestamp('grace_until')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['client_id', 'status']);
            $table->index(['status', 'next_due_at']);
        });

        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('subscription_id')->constrained()->restrictOnDelete();
            $table->string('number', 50)->unique();
            $table->string('idempotency_key', 120)->nullable()->unique();
            $table->string('status', 20)->default('open');
            $table->unsignedBigInteger('amount_cents');
            $table->string('currency', 3)->default('BRL');
            $table->timestamp('due_at');
            $table->timestamp('paid_at')->nullable();
            $table->string('gateway', 30)->nullable();
            $table->string('gateway_environment', 15)->nullable();
            $table->string('gateway_reference', 120)->nullable()->index();
            $table->text('payment_url')->nullable();
            $table->text('pix_qr_code')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['client_id', 'status', 'due_at']);
        });

        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->string('provider', 30);
            $table->string('environment', 15);
            $table->string('external_id', 120);
            $table->string('status', 30);
            $table->unsignedBigInteger('amount_cents')->nullable();
            $table->string('currency', 3)->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'environment', 'external_id']);
            $table->index(['invoice_id', 'status']);
        });

        Schema::create('payment_events', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 30);
            $table->string('environment', 15);
            $table->string('event_id', 150);
            $table->string('event_type', 60)->nullable();
            $table->string('status', 20)->default('received');
            $table->json('payload')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'environment', 'event_id']);
        });

        Schema::create('billing_notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->string('type', 30);
            $table->string('status', 20)->default('queued');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('scheduled_at');
            $table->timestamp('sent_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
            $table->unique(['invoice_id', 'type']);
            $table->index(['status', 'scheduled_at']);
        });
    }

    public function down(): void
    {
        foreach (['billing_notifications', 'payment_events', 'payments', 'invoices', 'subscriptions', 'plan_versions', 'plans', 'brandings', 'tv_devices', 'points', 'units', 'billing_profiles'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('clients', function (Blueprint $table): void {
            $table->dropIndex(['status', 'active']);
            $table->dropSoftDeletes();
            $table->dropColumn(['status', 'responsible_name', 'phone', 'email']);
        });
    }
};
