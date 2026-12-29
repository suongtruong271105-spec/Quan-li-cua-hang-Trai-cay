<?php

namespace InventoryService\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InventoryMovement extends Model
{
    use HasFactory;

    protected $connection = 'inventory_sqlite';
    protected $table = 'inventory_movements';

    protected $fillable = [
        'inventory_batch_id',
        'fruit_id',
        'type',
        'quantity_change',
        'quantity_before',
        'quantity_after',
        'unit_cost',
        'reference_type',
        'reference_id',
        'note',
        'created_by',
    ];

    protected $casts = [
        'inventory_batch_id' => 'integer',
        'fruit_id'           => 'integer',
        'quantity_change'    => 'float',
        'quantity_before'    => 'float',
        'quantity_after'     => 'float',
        'unit_cost'          => 'float',
        'reference_id'       => 'integer',
        'created_by'         => 'integer',
    ];

    public function batch()
    {
        return $this->belongsTo(InventoryBatch::class, 'inventory_batch_id');
    }
}
