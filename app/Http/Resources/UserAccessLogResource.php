<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

class UserAccessLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action,
            'actor' => $this->actor->only(['id', 'name']),
            'source' => $this->source,
            'occurred_at' => $this->occurred_at->toIso8601String(),
            'before' => Arr::only($this->before, ['role', 'active']),
            'after' => Arr::only($this->after, ['role', 'active']),
        ];
    }
}
