<?php

namespace App\FerreStock;

use Illuminate\Support\Facades\DB;

class Operation
{
    private int $depth = 0;

    public function __construct(private Actor $actor) {}

    public function allowsBusinessWrite(): bool
    {
        return $this->depth > 0;
    }

    public function run(string $name, array $roles, callable $work, ?string $key = null, array $payload = [], ?int $location = null, ?callable $permission = null): mixed
    {
        return $this->actor->operation(fn () => DB::transaction(function () use ($name, $roles, $work, $key, $payload, $location, $permission) {
            // Todos los servicios adquieren este bloqueo antes de leer saldos o documentos.
            RuleViolation::ensure(DB::table('operation_mutex')->where('id', 1)->lockForUpdate()->first() !== null, 'Falta inicializar el bloqueo de operaciones.');
            $actor = $this->actor->authorize($roles, $location);
            if ($permission !== null) {
                $permission();
            }
            $scope = null;
            if ($key !== null) {
                RuleViolation::ensure(trim($key) !== '' && strlen($key) <= 128, 'Clave de idempotencia inválida.');
                $scope = DB::table('operation_keys')->where([
                    'actor_id' => $actor->id, 'operation' => $name, 'request_key' => hash('sha256', $key),
                ]);
                $fingerprint = hash('sha256', json_encode($this->canonical($payload), JSON_THROW_ON_ERROR));
                if ($existing = $scope->first()) {
                    RuleViolation::ensure($existing->fingerprint === $fingerprint, 'La clave ya se utilizó con otros datos.');
                    $result = json_decode($existing->result, true, flags: JSON_THROW_ON_ERROR);

                    return is_array($result) ? $this->canonical($result) : $result;
                }
            }

            $this->depth++;
            try {
                $result = $work($actor);
            } finally {
                $this->depth--;
            }
            if ($scope !== null) {
                $result = is_array($result) ? $this->canonical($result) : $result;
                DB::table('operation_keys')->insert([
                    'actor_id' => $actor->id, 'operation' => $name, 'request_key' => hash('sha256', $key),
                    'fingerprint' => $fingerprint, 'result' => json_encode($result, JSON_THROW_ON_ERROR),
                ]);
            }

            return $result;
        }, 3));
    }

    private function canonical(array $data): array
    {
        if (! array_is_list($data)) {
            ksort($data);
        }
        foreach ($data as &$value) {
            if (is_array($value)) {
                $value = $this->canonical($value);
            }
        }

        return $data;
    }
}
