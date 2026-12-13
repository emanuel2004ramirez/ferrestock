<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** `php artisan db:seed` nunca carga datos ficticios; para eso está DemoSeeder. */
    public function run(): void
    {
        $this->call(ProductionSeeder::class);
    }
}
