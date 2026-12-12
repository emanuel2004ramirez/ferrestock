<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class StorageBinFactory extends Factory
{
    public function definition(): array
    {
        $aisle = fake()->unique()->bothify('??##');

        return ['aisle' => strtoupper($aisle), 'shelf' => '03', 'level' => '02', 'position' => '01', 'code' => strtoupper($aisle).'-03-02-01'];
    }
}
