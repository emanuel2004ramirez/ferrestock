<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LocationUser extends ModelBase
{
    protected $table = 'location_users';

    protected $fillable = ['location_id', 'user_id'];

    protected const DELETABLE = true;

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
