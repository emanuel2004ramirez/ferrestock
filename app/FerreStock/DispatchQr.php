<?php

namespace App\FerreStock;

use App\Models\Dispatch;
use App\Models\Location;

final class DispatchQr
{
    public function __construct(private Operation $operations, private Actor $actor, private DispatchService $service) {}

    public function issue(int $id): string
    {
        return $this->operations->run('qr.issue', ['admin', 'cashier', 'warehouse'], function () use ($id) {
            $dispatch = Dispatch::lockForUpdate()->findOrFail($id);
            $this->actor->authorize(['admin', 'cashier', 'warehouse'], $dispatch->location_id);
            Catalog::active(Location::class, $dispatch->location_id);
            RuleViolation::ensure($dispatch->sale->status === 'confirmed' && in_array($dispatch->status, ['pending', 'preparing', 'ready', 'partial'], true), 'Despacho cerrado.');
            $token = bin2hex(random_bytes(32));
            $dispatch->update(['qr_token_hash' => hash('sha256', $token), 'qr_expires_at' => now()->addDay(), 'qr_revoked_at' => null]);

            return $token;
        });
    }

    public function revoke(int $id): void
    {
        $this->operations->run('qr.revoke', ['admin', 'warehouse'], function () use ($id) {
            $dispatch = Dispatch::lockForUpdate()->findOrFail($id);
            $this->actor->authorize(['admin', 'warehouse'], $dispatch->location_id);
            $dispatch->update(['qr_revoked_at' => now()]);
        });
    }

    public function inspect(#[\SensitiveParameter] string $token): Dispatch
    {
        return $this->operations->run('qr.inspect', ['admin', 'warehouse'], fn () => $this->resolve($token));
    }

    private function resolve(#[\SensitiveParameter] string $token): Dispatch
    {
        $dispatch = Dispatch::where('qr_token_hash', hash('sha256', $token))->lockForUpdate()->first();
        RuleViolation::ensure($dispatch && ! $dispatch->qr_revoked_at && $dispatch->qr_expires_at?->isFuture(), 'Código inválido, vencido o revocado.');
        $this->actor->authorize(['admin', 'warehouse'], $dispatch->location_id);
        Catalog::active(Location::class, $dispatch->location_id);
        RuleViolation::ensure($dispatch->sale->status === 'confirmed' && in_array($dispatch->status, ['ready', 'partial'], true), 'El despacho no está listo.');

        return $dispatch;
    }

    public function confirm(#[\SensitiveParameter] string $token, array $quantities, string $key): int
    {
        return $this->operations->run('qr.confirm', ['admin', 'warehouse'], function () use ($token, $quantities, $key) {
            $dispatch = $this->resolve($token);
            RuleViolation::ensure(trim($key) !== '' && strlen($key) <= 128, 'Clave de confirmación inválida.');

            return $this->service->deliver($dispatch->id, $quantities, hash('sha256', 'qr:'.$dispatch->qr_token_hash.':'.$key));
        });
    }
}
