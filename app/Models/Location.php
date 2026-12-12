<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Location extends ModelBase
{
    protected $table = 'locations';

    protected $fillable = ['code', 'name', 'kind', 'address', 'active'];

    protected const DELETABLE = true;

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function locationUsers(): HasMany
    {
        return $this->hasMany(LocationUser::class, 'location_id');
    }

    public function storageBins(): HasMany
    {
        return $this->hasMany(StorageBin::class);
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(Stock::class, 'location_id');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class, 'location_id');
    }

    public function dispatches(): HasMany
    {
        return $this->hasMany(Dispatch::class, 'location_id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class, 'location_id');
    }

    public function transfersFrom(): HasMany
    {
        return $this->hasMany(Transfer::class, 'origin_id');
    }

    public function transfersTo(): HasMany
    {
        return $this->hasMany(Transfer::class, 'destination_id');
    }

    public function transferReceipts(): HasMany
    {
        return $this->hasMany(TransferReceipt::class, 'location_id');
    }

    public function salesReturns(): HasMany
    {
        return $this->hasMany(SalesReturn::class, 'location_id');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(Adjustment::class, 'location_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(Movement::class, 'location_id');
    }

    public function users(): HasManyThrough
    {
        return $this->hasManyThrough(User::class, LocationUser::class, 'location_id', 'id', 'id', 'user_id');
    }
}
