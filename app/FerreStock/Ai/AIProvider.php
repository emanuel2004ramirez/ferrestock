<?php

namespace App\FerreStock\Ai;

/**
 * Contrato del proveedor de IA. El asistente solo conoce este contrato; para cambiar de proveedor
 * basta implementarlo y registrarlo en config/assistant.php.
 *
 * Los mensajes son neutrales respecto del proveedor:
 *  - ['role' => 'user', 'text' => string]
 *  - ['role' => 'model', 'text' => ?string, 'calls' => list<array{name: string, args: array}>, 'raw' => mixed]
 *  - ['role' => 'tool', 'results' => list<array{name: string, response: array}>]
 *
 * Una herramienta es ['name' => string, 'description' => string, 'parameters' => array (JSON Schema)].
 */
interface AIProvider
{
    /**
     * @param  list<array<string, mixed>>  $messages
     * @param  list<array<string, mixed>>  $tools
     * @return array{text: ?string, calls: list<array{name: string, args: array<string, mixed>}>, raw: mixed}
     *
     * @throws AssistantUnavailable
     */
    public function chat(string $system, array $messages, array $tools): array;
}
