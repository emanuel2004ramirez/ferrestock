<?php

namespace App\FerreStock\Ai;

interface Provider
{
    /** Return a structured tool request with the tool name and arguments. */
    public function plan(string $message, ?string $model, array $tools): array;
}
