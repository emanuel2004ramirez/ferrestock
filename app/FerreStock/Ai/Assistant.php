<?php

namespace App\FerreStock\Ai;

use App\FerreStock\Actor;
use App\FerreStock\Decimal;
use App\FerreStock\DispatchService;
use App\FerreStock\Queries;
use App\FerreStock\QuoteService;
use App\FerreStock\RuleViolation;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

class Assistant
{
    private const TOOLS = ['availability', 'pending', 'below_minimum', 'sales_summary', 'propose_transfer', 'quote_draft'];

    public function __construct(private Actor $actor, private Queries $queries, private QuoteService $quotes) {}

    public function ask(string $message): array
    {
        $this->actor->authorize(['admin', 'cashier', 'warehouse']);
        $class = config('assistant.providers.'.config('assistant.provider'));
        RuleViolation::ensure(is_string($class) && is_subclass_of($class, Provider::class), 'El proveedor de IA no está habilitado.');
        $plan = app($class)->plan($message, config('assistant.model'), self::TOOLS);
        $arguments = $plan['arguments'] ?? [];

        return match ($plan['tool'] ?? null) {
            'availability' => $this->availability($arguments),
            'pending' => $this->pending($arguments),
            'below_minimum' => $this->queries->stock(location: $this->optionalLocation($arguments), belowMinimum: true)->toArray(),
            'sales_summary' => $this->queries->salesSummary($this->date($arguments, 'start'), $this->date($arguments, 'end')),
            'propose_transfer' => $this->queries->proposeTransfer($this->id($arguments, 'product_id'), $this->id($arguments, 'destination_id')),
            'quote_draft' => $this->quote($arguments),
            default => throw new RuleViolation('Herramienta de IA no permitida.'),
        };
    }

    private function availability(array $arguments): array
    {
        $quantity = $arguments['quantity'] ?? null;
        if (isset($arguments['product_id'])) {
            return $this->queries->availability($this->id($arguments, 'product_id'), $quantity);
        }
        $matches = $this->products($arguments['product'] ?? null);
        if ($matches->count() !== 1) {
            return $this->clarifyProduct($matches);
        }

        return $this->queries->availability($matches->sole()->id, $quantity);
    }

    private function pending(array $arguments): array
    {
        return $this->queries->pending(location: $this->optionalLocation($arguments))->through(fn ($dispatch) => [
            'reference' => $dispatch->reference,
            'status' => $dispatch->status,
            'location_id' => $dispatch->location_id,
            'items' => $dispatch->dispatchLines->map(fn ($line) => [
                'product_id' => $line->reservation->product_id,
                'pending' => DispatchService::pending($line->reservation),
            ])->filter(fn ($item) => $item['pending'] !== Decimal::ZERO)->values()->all(),
        ])->toArray();
    }

    private function quote(array $arguments): array
    {
        $this->actor->authorize(['admin', 'cashier']);
        $items = $arguments['items'] ?? [];
        RuleViolation::ensure(is_array($items) && $items !== [] && count($items) <= 50, 'Indica entre uno y cincuenta productos.');
        $lines = [];
        foreach ($items as $item) {
            $matches = $this->products($item['product'] ?? null);
            if ($matches->count() !== 1) {
                return $this->clarifyProduct($matches);
            }
            $product = $matches->sole();
            $presentations = $product->presentations()->where('active', true)->orderBy('id')->get(['id', 'code', 'name']);
            if ($presentations->isNotEmpty() && ! array_key_exists('presentation', $item)) {
                return ['clarification' => 'Selecciona la unidad base o una presentación.', 'sku' => $product->sku,
                    'options' => [['code' => 'base', 'name' => 'Unidad base'], ...$presentations->toArray()]];
            }
            $code = $item['presentation'] ?? 'base';
            $presentation = $code === 'base' ? null : $presentations->firstWhere('code', $code);
            RuleViolation::ensure($code === 'base' || $presentation, 'Presentación inválida para este producto.');
            $lines[] = ['product_id' => $product->id, 'presentation_id' => $presentation?->id, 'quantity' => $item['quantity'] ?? null];
        }
        $id = $this->quotes->draft($this->id($arguments, 'customer_id'), $this->date($arguments, 'valid_until')->format('Y-m-d'), $lines);

        return ['quote_id' => $id, 'status' => 'draft'];
    }

    private function products(mixed $term): Collection
    {
        RuleViolation::ensure(is_string($term) && trim($term) !== '' && mb_strlen($term) <= 190, 'Indica el nombre o SKU.');
        $term = trim($term);
        $active = Product::where('active', true);
        $columns = ['id', 'sku', 'name'];
        $exact = (clone $active)->where('sku', $term)->get($columns);

        return $exact->isNotEmpty() ? $exact : $active->where('name', 'like', '%'.$term.'%')->orderBy('id')->limit(10)->get($columns);
    }

    private function clarifyProduct(Collection $matches): array
    {
        return ['clarification' => 'Selecciona un SKU o precisa el producto.', 'options' => $matches->toArray()];
    }

    private function id(array $arguments, string $field): int
    {
        $id = filter_var($arguments[$field] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        RuleViolation::ensure($id !== false, "Identificador inválido para $field.");

        return $id;
    }

    private function optionalLocation(array $arguments): ?int
    {
        return isset($arguments['location_id']) ? $this->id($arguments, 'location_id') : null;
    }

    private function date(array $arguments, string $field): CarbonImmutable
    {
        $value = $arguments[$field] ?? '';
        RuleViolation::ensure(is_string($value) && (bool) preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts)
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]), "Fecha inválida para $field.");

        return CarbonImmutable::createFromFormat('!Y-m-d', $value);
    }
}
