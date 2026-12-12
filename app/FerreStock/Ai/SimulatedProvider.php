<?php

namespace App\FerreStock\Ai;

use App\FerreStock\RuleViolation;

class SimulatedProvider implements Provider
{
    public function plan(string $message, ?string $model, array $tools): array
    {
        $request = json_decode($message, true);
        RuleViolation::ensure(is_array($request) && in_array($request['tool'] ?? null, $tools, true)
            && is_array($request['arguments'] ?? null), 'El simulador requiere una herramienta y argumentos en JSON.');

        return $request;
    }
}
