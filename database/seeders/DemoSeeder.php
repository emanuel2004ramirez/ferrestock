<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeedsBusinessData;
use Illuminate\Database\Seeder;

/** Conjunto completo para la presentación académica. Siempre se pide de forma explícita. */
class DemoSeeder extends Seeder
{
    use SeedsBusinessData;

    public function run(): void
    {
        $this->ensureDemoAllowed();
        $this->call([
            ProductionSeeder::class,
            ProductSeeder::class,
            ProductImageSeeder::class,
            PartnerSeeder::class,
            InitialInventorySeeder::class,
        ]);
    }
}
