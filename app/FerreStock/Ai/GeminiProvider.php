<?php

namespace App\FerreStock\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Comunicación con Gemini mediante el cliente HTTP de Laravel (generateContent con llamadas a funciones).
 * La clave viaja solo en el encabezado x-goog-api-key y nunca se registra ni se devuelve al navegador.
 */
class GeminiProvider implements AIProvider
{
    public function chat(string $system, array $messages, array $tools): array
    {
        $key = config('assistant.gemini.api_key');
        if (! is_string($key) || trim($key) === '') {
            throw new AssistantUnavailable('not_configured');
        }

        $body = [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => $this->contents($messages),
            'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => config('assistant.gemini.max_output_tokens')],
        ];
        if ($tools !== []) {
            $body['tools'] = [['functionDeclarations' => array_map(fn (array $tool) => [
                'name' => $tool['name'], 'description' => $tool['description'], 'parametersJsonSchema' => $tool['parameters'],
            ], $tools)]];
            $body['toolConfig'] = ['functionCallingConfig' => ['mode' => 'AUTO']];
        }

        $url = rtrim((string) config('assistant.gemini.base_url'), '/').'/models/'.config('assistant.gemini.model').':generateContent';
        try {
            $request = Http::withHeaders(['x-goog-api-key' => $key]);
            $bundle = config('assistant.gemini.ca_bundle');
            if (is_string($bundle) && $bundle !== '' && is_file($bundle)) {
                $request = $request->withOptions(['verify' => $bundle]);
            }
            $response = $request
                ->acceptJson()->asJson()
                ->connectTimeout(10)->timeout(max(1, (int) config('assistant.gemini.timeout')))
                ->post($url, $body);
        } catch (ConnectionException $exception) {
            $message = strtolower($exception->getMessage());
            preg_match('/curl error (\d+)/', $message, $code);
            Log::warning('Asistente: fallo de conexión con Gemini.', ['curl_error' => $code[1] ?? null]);
            throw new AssistantUnavailable(match (true) {
                str_contains($message, 'timed out') => 'timeout',
                in_array($code[1] ?? null, ['35', '51', '58', '60', '77'], true) => 'ssl',
                default => 'network',
            });
        }

        if ($response->failed()) {
            throw new AssistantUnavailable($this->reason($response));
        }

        return $this->parse($response);
    }

    /**
     * @param  list<array<string, mixed>>  $messages
     * @return list<array<string, mixed>>
     */
    private function contents(array $messages): array
    {
        $contents = [];
        foreach ($messages as $message) {
            $contents[] = match ($message['role']) {
                'user' => ['role' => 'user', 'parts' => [['text' => $message['text']]]],
                'model' => ['role' => 'model', 'parts' => $this->echoed($message['raw'] ?? null) ?: $this->modelParts($message)],
                'tool' => ['role' => 'user', 'parts' => array_map(fn (array $result) => [
                    'functionResponse' => ['name' => $result['name'], 'response' => $result['response']],
                ], $message['results'])],
            };
        }

        return $contents;
    }

    /**
     * Devuelve tal cual las partes originales del modelo (incluidas las firmas de razonamiento que Gemini
     * exige al continuar una llamada a función), con argumentos vacíos como objeto JSON.
     *
     * @return list<array<string, mixed>>
     */
    private function echoed(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        return array_map(function ($part) {
            if (is_array($part) && isset($part['functionCall']) && ($part['functionCall']['args'] ?? []) === []) {
                $part['functionCall']['args'] = (object) [];
            }

            return $part;
        }, $raw);
    }

    /**
     * @param  array<string, mixed>  $message
     * @return list<array<string, mixed>>
     */
    private function modelParts(array $message): array
    {
        $parts = [];
        if (($message['text'] ?? '') !== '') {
            $parts[] = ['text' => $message['text']];
        }
        foreach ($message['calls'] ?? [] as $call) {
            $parts[] = ['functionCall' => ['name' => $call['name'], 'args' => (object) $call['args']]];
        }

        return $parts;
    }

    private function reason(Response $response): string
    {
        $status = (string) $response->json('error.status');
        $code = $response->status();
        Log::warning('Asistente: Gemini respondió con error.', ['http' => $code, 'status' => $status]);

        return match (true) {
            $code === 429 || $status === 'RESOURCE_EXHAUSTED' => 'quota',
            $code === 401 || $code === 403 || $status === 'PERMISSION_DENIED' || $status === 'UNAUTHENTICATED'
                || ($code === 400 && str_contains(strtolower((string) $response->json('error.message')), 'api key')) => 'invalid_key',
            $code === 400 => 'invalid_response',
            default => 'unavailable',
        };
    }

    /**
     * @return array{text: ?string, calls: list<array{name: string, args: array<string, mixed>}>, raw: mixed}
     */
    private function parse(Response $response): array
    {
        $parts = $response->json('candidates.0.content.parts');
        if (! is_array($parts) || $parts === []) {
            Log::warning('Asistente: Gemini no devolvió contenido.', ['finish' => $response->json('candidates.0.finishReason'), 'blocked' => $response->json('promptFeedback.blockReason')]);
            throw new AssistantUnavailable('invalid_response');
        }

        $text = '';
        $calls = [];
        foreach ($parts as $part) {
            if (! is_array($part)) {
                throw new AssistantUnavailable('invalid_response');
            }
            if (isset($part['functionCall'])) {
                $name = $part['functionCall']['name'] ?? null;
                $args = $part['functionCall']['args'] ?? [];
                if (! is_string($name) || ! is_array($args)) {
                    throw new AssistantUnavailable('invalid_response');
                }
                $calls[] = ['name' => $name, 'args' => $args];
            } elseif (isset($part['text']) && is_string($part['text']) && empty($part['thought'])) {
                $text .= $part['text'];
            }
        }
        $text = trim($text);
        if ($calls === [] && $text === '') {
            throw new AssistantUnavailable('invalid_response');
        }

        return ['text' => $text === '' ? null : $text, 'calls' => $calls, 'raw' => $parts];
    }
}
