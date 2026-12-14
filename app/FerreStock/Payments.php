<?php

namespace App\FerreStock;

use App\Models\Cancellation;
use App\Models\Location;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Sale;
use App\Models\SalesReturn;

class Payments
{
    public function __construct(private CashDrawer $drawer, private Actor $actor) {}

    public function tender(string $total, array $amounts): array
    {
        $remaining = $total;
        $payments = [];
        foreach (['card', 'transfer', 'other', 'cash'] as $method) {
            $received = Decimal::money($amounts[$method] ?? '0');
            if (bccomp($received, '0', 2) === 0) {
                continue;
            }
            $applied = $method === 'cash' ? $remaining : $received;
            RuleViolation::ensure(bccomp($applied, '0', 2) > 0 && Decimal::atLeast($remaining, $applied), 'Los pagos sin efectivo exceden el saldo o ya cubren el total.');
            RuleViolation::ensure(Decimal::atLeast($received, $applied), 'El efectivo recibido es insuficiente.');
            $payments[] = compact('method', 'received', 'applied');
            $remaining = bcsub($remaining, $applied, 2);
        }
        RuleViolation::ensure($remaining === '0.00', 'Faltan L '.$remaining.' para completar el pago.');

        return $payments;
    }

    public function record(Sale $sale, array $payments, bool $requireCashShift = false): string
    {
        $shift = $this->drawer->active($this->actor->user());
        RuleViolation::ensure(! $requireCashShift || $shift !== null, 'Abrí un turno de caja antes de cobrar.');
        if ($requireCashShift) {
            Catalog::active(Location::class, $shift->location_id);
        }
        $change = '0.00';
        $sum = '0.00';
        foreach ($payments as $input) {
            $method = $input['method'] ?? '';
            RuleViolation::ensure(in_array($method, ['cash', 'card', 'transfer', 'other'], true), 'Método de pago inválido.');
            $applied = Decimal::money($input['applied'] ?? null);
            $received = Decimal::money($input['received'] ?? $applied);
            RuleViolation::ensure(bccomp($applied, '0', 2) > 0 && Decimal::atLeast($received, $applied), 'Importe aplicado inválido.');
            RuleViolation::ensure($method === 'cash' || $received === $applied, 'Solo el efectivo permite cambio.');
            $payment = Payment::create([
                'cash_shift_id' => $shift?->id, 'sale_id' => $sale->id, 'method' => $method, 'applied' => $applied,
                'received' => $received, 'change' => bcsub($received, $applied, 2),
            ]);
            $sum = bcadd($sum, $applied, 2);
            $change = bcadd($change, $payment->change, 2);
        }
        RuleViolation::ensure(bccomp($sum, $sale->total, 2) === 0, 'Los pagos aplicados deben cubrir exactamente el total.');

        return $change;
    }

    public function refund(Sale $sale, SalesReturn|Cancellation $document, string $amount): void
    {
        foreach ($sale->payments()->orderBy('id')->get() as $payment) {
            $already = $this->sumRefunds($payment);
            $available = bcsub($payment->applied, $already, 2);
            $portion = Decimal::atLeast($available, $amount) ? $amount : $available;
            if (bccomp($portion, '0', 2) > 0) {
                $shift = null;
                if ($payment->method === 'cash') {
                    $shift = $this->drawer->forRefund($payment->cash_shift_id, $this->actor->user());
                    RuleViolation::ensure($payment->cash_shift_id === null || $shift !== null,
                        'La caja donde se cobró está cerrada. Abrí esa caja o un turno propio para registrar el reembolso en efectivo.');
                }
                Refund::create([
                    'cash_shift_id' => $shift?->id,
                    'payment_id' => $payment->id, 'amount' => $portion,
                    'sales_return_id' => $document instanceof SalesReturn ? $document->id : null,
                    'cancellation_id' => $document instanceof Cancellation ? $document->id : null,
                ]);
                $amount = bcsub($amount, $portion, 2);
            }
        }
        RuleViolation::ensure(bccomp($amount, '0', 2) === 0, 'El reembolso excede los pagos que siguen disponibles.');
    }

    public function credit(string $subtotal, string $sold, string $previous, string $quantity): string
    {
        $new = Decimal::roundMoney(bcdiv(bcmul($subtotal, Decimal::add($previous, $quantity), 6), $sold, 8));
        $old = Decimal::roundMoney(bcdiv(bcmul($subtotal, $previous, 6), $sold, 8));

        return bcsub($new, $old, 2);
    }

    private function sumRefunds(Payment $payment): string
    {
        $sum = '0.00';
        foreach ($payment->refunds()->pluck('amount') as $value) {
            $sum = bcadd($sum, (string) $value, 2);
        }

        return $sum;
    }
}
