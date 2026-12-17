<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $password = env('GHP_SEED_PASSWORD');

        if (! $password) {
            return;
        }

        $admin = User::firstOrCreate(
            ['email' => 'admin@ghp.local'],
            [
                'name' => 'GHP Admin',
                'role' => User::ROLE_ADMINISTRATOR,
                'is_active' => true,
            ]
        );

        if ($admin->wasRecentlyCreated || empty($admin->password)) {
            $admin->password = $password;
            $admin->save();
        }
    }
}