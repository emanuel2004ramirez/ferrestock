<?php

use App\FerreStock\Ai\SimulatedProvider;

return [
    'provider' => env('ASSISTANT_PROVIDER', 'simulated'),
    'model' => env('ASSISTANT_MODEL'),
    'providers' => ['simulated' => SimulatedProvider::class],
];
