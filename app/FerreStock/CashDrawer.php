<?php

namespace App\FerreStock;

use App\Models\CashShift;
use App\Models\Location;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;

class CashDrawer
{
    public function __construct(private Operation $operations) {}

    public function active(User $user): ?CashShift
    {
        return CashShift::where('created_by', $user->id)->whereNull('closed_at')->first();
    }

    /**
     * Turno del que sale un reembolso en efectivo: el que está abierto en la caja donde se cobró,
     * aunque sea de otra persona. Si esa caja está cerrada, el turno propio de quien reembolsa.
     */
    public function forRefund(?int $collectedShift, User $user): ?CashShift
    {
        $collected = $collectedShift === null ? null : CashShift::find($collectedShift);
        $sameRegister = $collected === null ? null : CashShift::where('location_id', $collected->location_id)
            ->where('register', $collected->register)->whereNull('closed_at')->first();

        return $sameRegister ?? $this->active($user);
    }

    public function open(int $location, string $register, string $fund, string $key): int
    {
        $register = strtoupper(trim($register));
        $fund = Decimal::money($fund);

        return $this->operations->run('cash.open', ['admin', 'cashier'], function (User $user) use ($location, $register, $fund): int {
            $place = Catalog::active(Location::class, $location);
            RuleViolation::ensure($place->kind === 'store', 'Elegí una tienda para abrir caja.');
            RuleViolation::ensure($this->active($user) === null, 'Ya tenés un turno abierto.');
            RuleViolation::ensure(! CashShift::where('location_id', $location)->where('register', $register)->whereNull('closed_at')->exists(),
                'Esa caja ya tiene un turno abierto.');

            return CashShift::create(['location_id' => $location, 'register' => $register, 'opening_cash' => $fund])->id;
        }, $key, [$location, $register, $fund]);
    }

    public function close(int $id, string $counted, string $key): void
    {
        $counted = Decimal::money($counted);
        $this->operations->run('cash.close', ['admin', 'cashier'], function (User $user) use ($id, $counted): int {
            $shift = CashShift::findOrFail($id);
            abort_unless($user->isAdmin() || $shift->created_by === $user->id, 403);
            RuleViolation::ensure($shift->closed_at === null, 'El turno ya está cerrado.');
            $expected = $this->totals($shift)['expected'];
            $shift->update([
                'closed_at' => now(), 'closed_by' => $user->id, 'expected_cash' => $expected,
                'counted_cash' => $counted, 'difference' => bcsub($counted, $expected, 2),
            ]);

            return $shift->id;
        }, $key, [$id, $counted]);
    }

    /** @return array{payments: array<string, string>, refunds: string, expected: string} */
    public function totals(CashShift $shift): array
    {
        $payments = Payment::where('cash_shift_id', $shift->id)->selectRaw('method, SUM(applied) AS total')
            ->groupBy('method')->pluck('total', 'method')->map(fn ($amount) => bcadd((string) $amount, '0', 2))->all();
        $refunds = bcadd((string) Refund::where('cash_shift_id', $shift->id)->sum('amount'), '0', 2);

        return [
            'payments' => $payments,
            'refunds' => $refunds,
            'expected' => bcsub(bcadd($shift->opening_cash, $payments['cash'] ?? '0', 2), $refunds, 2),
        ];
    }
}
