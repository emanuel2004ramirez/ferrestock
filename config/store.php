<?php

return [
    // Número con código de país y solo dígitos, por ejemplo 504XXXXXXXX. Vacío oculta el botón.
    // Se antepone a los teléfonos de 8 dígitos al escribir al cliente por WhatsApp.
    'country_code' => env('STORE_COUNTRY_CODE', '504'),

    'whatsapp' => preg_replace('/\D+/', '', (string) env('STORE_WHATSAPP')),
];
