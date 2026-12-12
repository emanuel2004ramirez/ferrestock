<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        User::firstOrCreate(['email' => 'admin@ferrestock.test'], [
            'name' => 'admin',
            'password' => '12345678',
            'role' => 'admin',
            'active' => true,
        ]);
    }
}
