<?php

namespace App\InventoryService\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryReservationItem extends Model
{
    protected $connection = 'inventory_sqlite';

    protected $fillable = [
        'reservation_id',
        'inventory_batch_id',
        'fruit_id',
        'quantity_kg',
        'unit_cost',
        'promotion_id',
    ];

    protected function casts(): array
    {
        return [
            'reservation_id' => 'integer',
            'inventory_batch_id' => 'integer',
            'fruit_id' => 'integer',
            'quantity_kg' => 'float',
            'unit_cost' => 'float',
            'promotion_id' => 'integer',
        ];
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(InventoryReservation::class, 'reservation_id');
    }
}
