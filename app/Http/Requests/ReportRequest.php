<?php

namespace App\Http\Requests;

use App\FerreStock\Queries;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class ReportRequest extends FormRequest
{
    /**
     * Ventas y productos más vendidos son de administración y caja. Las existencias también las consulta
     * bodega, limitada a sus ubicaciones asignadas por Queries.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user?->active) {
            return false;
        }

        return $user->hasRole(...($this->routeIs('*reports.stock') ? ['admin', 'cashier', 'warehouse'] : ['admin', 'cashier']));
    }

    /**
     * @return array{0: string, 1: string}
     */
    public function period(): array
    {
        $today = CarbonImmutable::now(Queries::REPORT_TIMEZONE)->toDateString();

        return [
            $this->validated('from') ?? CarbonImmutable::now(Queries::REPORT_TIMEZONE)->subDays(29)->toDateString(),
            $this->validated('to') ?? $today,
        ];
    }

    public function messages(): array
    {
        return [
            'from.date_format' => 'Usa una fecha inicial con formato año-mes-día.',
            'to.date_format' => 'Usa una fecha final con formato año-mes-día.',
            'to.after_or_equal' => 'La fecha final no puede ser anterior a la inicial.',
            'order.in' => 'Ordena por unidades netas o por importe neto.',
            'limit.in' => 'Elige mostrar 5, 10, 20, 50 o 100 productos.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $period = [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from', function ($attribute, $value, $fail): void {
                $from = $this->input('from');
                if ($from && $value && CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($value)) > 366) {
                    $fail('El rango no puede superar 366 días.');
                }
            }],
        ];

        return ['export' => ['nullable', 'in:csv,xlsx']] + match (true) {
            $this->routeIs('*reports.top-products') => $period + [
                'order' => ['nullable', 'in:units,amount'],
                'limit' => ['nullable', 'in:5,10,20,50,100'],
                'q' => ['nullable', 'string', 'max:60'],
            ],
            $this->routeIs('*reports.stock') => [
                'location_id' => ['nullable', 'integer', 'min:1'],
                'below_minimum' => ['nullable', 'boolean'],
                'q' => ['nullable', 'string', 'max:60'],
                'page' => ['sometimes', 'integer', 'min:1'],
            ],
            default => $period,
        };
    }
}
