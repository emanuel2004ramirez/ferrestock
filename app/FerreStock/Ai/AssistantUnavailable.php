<?php

namespace App\FerreStock\Ai;

use RuntimeException;

/**
 * El proveedor de IA no pudo responder. Nunca se sustituye por una respuesta simulada.
 */
class AssistantUnavailable extends RuntimeException
{
    public const MESSAGES = [
        'disabled' => 'El asistente está deshabilitado. Puedes seguir usando todos los módulos de FerreStock.',
        'not_configured' => 'El asistente no está configurado todavía. Pide al administrador que registre la clave de Gemini.',
        'invalid_key' => 'El asistente no pudo autenticarse con Gemini: la clave de API no es válida. Avisa al administrador.',
        'quota' => 'Se agotó la cuota gratuita de Gemini por ahora. Inténtalo más tarde; los demás módulos siguen disponibles.',
        'ssl' => 'PHP no pudo verificar el certificado seguro de Gemini. Falta configurar el paquete de certificados (GEMINI_CA_BUNDLE o curl.cainfo). Avisa al administrador.',
        'network' => 'No se pudo conectar con Gemini. Revisa la conexión e inténtalo de nuevo.',
        'timeout' => 'Gemini tardó demasiado en responder. Inténtalo de nuevo con una consulta más corta.',
        'invalid_response' => 'Gemini devolvió una respuesta que no se puede usar. Reformula la consulta e inténtalo otra vez.',
        'unavailable' => 'Gemini no está disponible en este momento. Inténtalo más tarde.',
    ];

    private const STATUS = [
        'disabled' => 503, 'not_configured' => 503, 'invalid_key' => 503, 'quota' => 429,
        'ssl' => 503, 'network' => 503, 'timeout' => 504, 'invalid_response' => 502, 'unavailable' => 503,
    ];

    public function __construct(public readonly string $reason)
    {
        parent::__construct(self::MESSAGES[$reason] ?? self::MESSAGES['unavailable']);
    }

    public function status(): int
    {
        return self::STATUS[$this->reason] ?? 503;
    }
}
