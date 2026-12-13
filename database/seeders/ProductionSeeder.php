<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Datos operativos de una instalación real: sin productos, proveedores ni existencias ficticias.
 * El orden importa: el administrador audita los catálogos y las bodegas se asignan al personal.
 */
class ProductionSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([AdminSeeder::class, CatalogSeeder::class, LocationSeeder::class, UserSeeder::class]);
    }
}
