<?php

use App\Models\Role;
use App\Models\User;
use App\Services\Audit;
use App\Services\BillingProcessor;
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

app()->booted(function (): void {
    app(Schedule::class)->command('billing:process')->hourly()->withoutOverlapping();
});
