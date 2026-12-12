<?php

namespace App\FerreStock;

use DomainException;

class RuleViolation extends DomainException
{
    public static function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new self($message);
        }
    }
}
