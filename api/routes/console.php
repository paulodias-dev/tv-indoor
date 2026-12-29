<?php

use App\Models\Role;
use App\Models\User;
use App\Services\Audit;
use App\Services\BiAggregationService;
use App\Services\BiAlertService;
use App\Services\BillingProcessor;
use App\Services\RetentionService;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

Artisan::command('indoor:admin {email}', function () {
    $email = strtolower(trim((string) $this->argument('email')));
    $name = $this->ask('Nome do administrador');
    $password = $this->secret('Senha (mínimo 12 caracteres)');
    if ($password !== $this->secret('Confirme a senha')) {
        $this->error('Senhas diferentes.');

        return 1;
    }
    $data = Validator::make(['name' => $name, 'email' => $email, 'password' => $password], ['name' => 'required|string|max:150', 'email' => 'required|email|max:191|unique:users,email', 'password' => 'required|string|min:12'])->validate();
    if (! $this->confirm('Criar administrador geral com acesso total?', false)) {
        return 1;
    }
    DB::transaction(function () use ($data) {
        app(DatabaseSeeder::class)->run();
        $user = new User([...$data, 'role_id' => Role::where('code', 'super-admin')->firstOrFail()->id]);
        $user->forceFill(['is_super_admin' => true, 'active' => true])->save();
        Audit::record('admin.bootstrap', null, entity: 'user', id: $user->id);
    });
    $this->info('Administrador criado.');

    return 0;
})->purpose('Criar administrador geral explicitamente, sem senha padrão');

Artisan::command('billing:process', function () {
    $result = app(BillingProcessor::class)->process();
    $this->info('Notificações enfileiradas: '.$result['notifications_queued']);
    $this->info('Assinaturas suspensas: '.$result['subscriptions_suspended']);
})->purpose('Processar lembretes, tolerância e suspensão de assinaturas');

Artisan::command('bi:aggregate {--day=}', function () {
    $day = $this->option('day') ? CarbonImmutable::parse((string) $this->option('day')) : CarbonImmutable::yesterday();
    $result = app(BiAggregationService::class)->aggregate($day);
    $this->info('Agregação BI concluída: '.$result['rows'].' agrupamento(s), '.$result['events'].' evento(s).');
})->purpose('Consolidar eventos de reprodução em agregados diários');

Artisan::command('bi:sync-alerts', function () {
    $actor = User::query()->whereNull('client_id')->where('is_super_admin', true)->where('active', true)->first();
    if (! $actor) {
        $this->warn('Nenhum administrador geral ativo para sincronizar alertas.');

        return 0;
    }
    app(BiAlertService::class)->sync($actor);
    $this->info('Alertas BI sincronizados.');
})->purpose('Detectar alertas operacionais deduplicados');

Artisan::command('indoor:retention {--apply}', function () {
    $result = app(RetentionService::class)->run((bool) $this->option('apply'));
    $this->info(($result['applied'] ? 'Limpeza aplicada' : 'Simulação concluída').'.');
    foreach ($result['counts'] as $type => $count) {
        $this->line($type.': '.$count['eligible'].' elegível(is), '.$count['held'].' protegido(s).');
    }
})->purpose('Simular ou aplicar a política de retenção configurada');

app()->booted(function (): void {
    app(Schedule::class)->command('billing:process')->hourly()->withoutOverlapping();
    app(Schedule::class)->command('bi:sync-alerts')->hourly()->withoutOverlapping();
    app(Schedule::class)->command('bi:aggregate')->dailyAt('01:15')->withoutOverlapping();
    app(Schedule::class)->command('indoor:retention --apply')->dailyAt('02:15')->withoutOverlapping();
});
