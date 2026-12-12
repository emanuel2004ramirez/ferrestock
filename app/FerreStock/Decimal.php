<?php

namespace App\FerreStock;

final class Decimal
{
    public const ZERO = '0.0000';

    public static function parse(mixed $value, int $scale = 4, bool $signed = false): string
    {
        RuleViolation::ensure(is_string($value) || is_int($value), 'Usa un entero o una cadena decimal.');
        $pattern = '/^'.($signed ? '-?' : '').'\d{1,'.(18 - $scale).'}(?:\.\d{1,'.$scale.'})?$/D';
        RuleViolation::ensure((bool) preg_match($pattern, (string) $value), 'Precisión decimal fuera del rango permitido.');

        return bcadd((string) $value, '0', $scale);
    }

    public static function money(mixed $value): string
    {
        return self::parse($value, 2);
    }

    public static function roundMoney(string $value): string
    {
        return self::money(bcadd($value, '0.005', 2));
    }

    public static function quantity(mixed $value, bool $fractional = true): string
    {
        $quantity = self::parse($value);
        RuleViolation::ensure(bccomp($quantity, '0', 4) > 0, 'La cantidad debe ser positiva.');
        RuleViolation::ensure($fractional || bccomp($quantity, bcadd($quantity, '0', 0), 4) === 0, 'La unidad no permite fracciones.');

        return $quantity;
    }

    public static function add(string $left, string $right): string
    {
        return bcadd($left, $right, 4);
    }

    public static function sub(string $left, string $right): string
    {
        return bcsub($left, $right, 4);
    }

    public static function atLeast(string $left, string $right): bool
    {
        return bccomp($left, $right, 4) >= 0;
    }
}
