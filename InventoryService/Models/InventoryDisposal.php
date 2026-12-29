<?php

namespace InventoryService\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InventoryDisposal extends Model
{
    use HasFactory;

    protected $connection = 'inventory_sqlite';
    protected $table = 'inventory_disposals';

    protected $fillable = [
        'inventory_batch_id',
        'fruit_id',
        'quantity_kg',
        'unit_cost',
        'loss_value',
        'reason',
        'note',
        'disposed_by',
        'disposed_at',
    ];

    protected $casts = [
        'inventory_batch_id' => 'integer',
        'fruit_id'           => 'integer',
        'quantity_kg'        => 'float',
        'unit_cost'          => 'float',
        'loss_value'         => 'float',
        'disposed_by'        => 'integer',
        'disposed_at'        => 'datetime',
    ];

    public function batch()
    {
        return $this->belongsTo(InventoryBatch::class, 'inventory_batch_id');
    }
}
