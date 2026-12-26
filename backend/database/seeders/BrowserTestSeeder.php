<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Accounts for the browser test that runs the real frontend and backend together.
 * It is never called by DatabaseSeeder and refuses to run outside APP_ENV=e2e.
 */
class BrowserTestSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('e2e')) {
            throw new RuntimeException('BrowserTestSeeder only runs with APP_ENV=e2e.');
        }

        $password = (string) env('E2E_PASSWORD');

        if ($password === '') {
            throw new RuntimeException('Set E2E_PASSWORD before running BrowserTestSeeder.');
        }

        User::factory()->teacher()->create([
            'name' => 'Ana Professora',
            'email' => 'professora@example.com',
            'password' => $password,
        ]);

        User::factory()->student()->create([
            'name' => 'Aluno Teste',
            'email' => 'aluno@example.com',
            'password' => $password,
        ]);
    }
}
