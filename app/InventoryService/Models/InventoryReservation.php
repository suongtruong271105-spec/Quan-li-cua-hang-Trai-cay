<?php

namespace App\InventoryService\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryReservation extends Model
{
    protected $connection = 'inventory_sqlite';

    protected $fillable = [
        'order_id',
        'status',
        'expires_at',
        'confirmed_at',
        'released_at',
    ];

    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'expires_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventoryReservationItem::class, 'reservation_id');
    }
}
