<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

final readonly class PickupChanged implements ShouldDispatchAfterCommit
{
    public function __construct(public int $number, public string $status, public string $location) {}
}
