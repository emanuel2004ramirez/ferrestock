<?php

/*
| Aprovisionamiento inicial (php artisan db:seed). Las contraseñas solo se leen del entorno:
| nunca se escriben en el código ni se guardan en Git.
*/
return [
    'email_domain' => env('SEED_EMAIL_DOMAIN', 'ferrestock.test'),

    // Vacío = admin@<dominio>.
    'admin_email' => env('SEED_ADMIN_EMAIL'),

    // Mínimo 12 caracteres y distintas entre sí. Una cuenta de personal sin contraseña se crea deshabilitada.
    'passwords' => [
        'admin' => env('SEED_ADMIN_PASSWORD'),
        'caja01' => env('SEED_CAJA01_PASSWORD'),
        'caja02' => env('SEED_CAJA02_PASSWORD'),
        'bodega01' => env('SEED_BODEGA01_PASSWORD'),
        'bodega02' => env('SEED_BODEGA02_PASSWORD'),
        'bodega03' => env('SEED_BODEGA03_PASSWORD'),
        'bodega04' => env('SEED_BODEGA04_PASSWORD'),
        'pantalla01' => env('SEED_PANTALLA01_PASSWORD'),
    ],

    // Autoriza explícitamente los datos ficticios cuando APP_ENV=production.
    'allow_demo' => (bool) env('SEED_DEMO_ALLOWED', false),
];
