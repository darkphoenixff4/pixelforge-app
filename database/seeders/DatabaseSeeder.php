<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (app()->isProduction() && blank(config('app.admin_password'))) {
            throw new RuntimeException('Set ADMIN_PASSWORD before seeding production.');
        }

        User::updateOrCreate(
            ['email' => config('app.admin_email')],
            [
                'name' => 'Demo Admin',
                'password' => config('app.admin_password'),
                'is_admin' => true,
            ],
        );

        if (app()->isLocal()) {
            User::firstOrCreate(['email' => 'test@example.com'], User::factory()->raw(['name' => 'Test User']));
        }
    }
}
