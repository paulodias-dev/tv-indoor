<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Demo restrito ao ambiente de desenvolvimento/teste.');
        }
        $password = (string) env('DEMO_PASSWORD');
        if (strlen($password) < 12) {
            throw new \RuntimeException('Defina DEMO_PASSWORD com pelo menos 12 caracteres somente no ambiente de desenvolvimento.');
        }
        $this->call(DatabaseSeeder::class);
        foreach (['A', 'B'] as $letter) {
            $client = Client::firstOrCreate(['name' => 'Cliente demo '.$letter], ['active' => true]);
            User::firstOrCreate(['email' => strtolower($letter).'@example.test'], ['name' => 'Administrador demo '.$letter, 'role_id' => Role::where('code', 'client-admin')->firstOrFail()->id, 'client_id' => $client->id, 'password' => $password]);
        }
    }
}
