<?php

namespace App\FerreStock;

use App\Models\Presentation;

final class Barcode
{
    public static function normalize(mixed $value): string
    {
        RuleViolation::ensure(is_string($value), 'El código de barras debe ser texto.');
        $code = strtoupper(trim($value));
        RuleViolation::ensure((bool) preg_match('/^[A-Z0-9][A-Z0-9._-]{0,63}$/D', $code), 'Código de barras inválido.');
        if (ctype_digit($code) && in_array(strlen($code), [8, 12, 13], true)) {
            $sum = 0;
            foreach (str_split(strrev($code)) as $index => $digit) {
                $sum += (int) $digit * ($index % 2 === 0 ? 1 : 3);
            }
            RuleViolation::ensure($sum % 10 === 0, 'Dígito de control inválido.');
        }

        return $code;
    }

    public static function assign(Presentation $record, mixed $value): void
    {
        $record->barcode = $value === null ? null : self::normalize($value);
        if ($record->barcode !== null) {
            RuleViolation::ensure(! Presentation::withTrashed()->where('barcode', $record->barcode)->when($record->exists, fn ($q) => $q->whereKeyNot($record->id))->exists(), 'Código de barras registrado, incluso en papelera.');
        }
    }

    public static function internal(): string
    {
        return 'FS-'.strtoupper(bin2hex(random_bytes(10)));
    }
}
