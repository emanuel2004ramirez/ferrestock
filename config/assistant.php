<?php

use App\FerreStock\Ai\GeminiProvider;

return [
    /*
    | El asistente es un módulo complementario: con AI_ENABLED=false el resto de FerreStock no cambia.
    */
    'enabled' => (bool) env('AI_ENABLED', true),

    'provider' => env('AI_PROVIDER', 'gemini'),

    /*
    | Proveedores disponibles. Para cambiar de proveedor se implementa App\FerreStock\Ai\AIProvider
    | y se registra aquí; el resto del asistente no depende de Gemini.
    */
    'providers' => ['gemini' => GeminiProvider::class],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        // Modelo estable con nivel gratuito y llamadas a funciones. Se puede cambiar sin tocar el código.
        'model' => env('GEMINI_MODEL') ?: 'gemini-3.8-flash',
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 30),
        // Ruta a un paquete de certificados (cacert.pem) cuando PHP no trae uno configurado. Nunca se desactiva la verificación.
        'ca_bundle' => env('GEMINI_CA_BUNDLE'),
        'max_output_tokens' => (int) env('GEMINI_MAX_OUTPUT_TOKENS', 1024),
    ],

    'limits' => [
        // Solicitudes al asistente por usuario. Protegen la cuota gratuita compartida del proyecto.
        'per_minute' => (int) env('AI_RATE_PER_MINUTE', 8),
        'per_day' => (int) env('AI_RATE_PER_DAY', 150),
        'message_length' => 500,
        // Mensajes previos (solo texto) que se reenvían al proveedor; nunca la conversación completa.
        'history_messages' => (int) env('AI_HISTORY_MESSAGES', 6),
        'max_tool_steps' => (int) env('AI_MAX_TOOL_STEPS', 4),
        'max_calls_per_step' => 3,
        'max_tool_bytes' => 9000,
        'quote_confirmation_minutes' => 10,
    ],

    /*
    | Términos comunes en Honduras y equivalentes. La búsqueda amplía cada palabra con sus sinónimos.
    | Lista inicial editable: valídala con el personal de la ferretería.
    */
    'synonyms' => [
        'bombillo' => ['foco', 'lampara', 'luminaria'],
        'foco' => ['bombillo'],
        'cubeta' => ['balde', 'cuñete', 'cubo'],
        'balde' => ['cubeta'],
        'lamina' => ['zinc', 'techo'],
        'zinc' => ['lamina'],
        'block' => ['bloque'],
        'bloque' => ['block'],
        'varilla' => ['hierro', 'corrugado'],
        'hierro' => ['varilla'],
        'pega' => ['pegamento', 'adhesivo'],
        'pegamento' => ['pega', 'adhesivo'],
        'tubo' => ['tuberia'],
        'tuberia' => ['tubo'],
        'grifo' => ['llave', 'chorro'],
        'machete' => ['cuma'],
        'candado' => ['cerradura'],
        'tornillo' => ['perno'],
        'brocha' => ['pincel'],
        'pintura' => ['esmalte', 'latex'],
        'alambre' => ['cable'],
    ],

    'stopwords' => ['de', 'del', 'la', 'el', 'los', 'las', 'un', 'una', 'para', 'con', 'y', 'o', 'en', 'por', 'quiero', 'necesito', 'hay', 'tienen'],
];
