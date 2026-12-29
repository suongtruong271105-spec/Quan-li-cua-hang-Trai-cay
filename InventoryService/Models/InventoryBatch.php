<?php

namespace InventoryService\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InventoryBatch extends Model
{
    use HasFactory;

    protected $connection = 'inventory_sqlite';

    protected $table = 'inventory_batches';

    protected $fillable = [
        'fruit_id',
        'batch_code',
        'initial_quantity_kg',
        'quantity_kg',
        'unit_cost',
        'total_cost',
        'import_date',
        'expiry_date',
        'status',
        'promotion_id',
    ];

    protected $casts = [
        'fruit_id'            => 'integer',
        'initial_quantity_kg' => 'float',
        'quantity_kg'         => 'float',
        'unit_cost'           => 'float',
        'total_cost'          => 'float',
        'import_date'         => 'date:Y-m-d',
        'expiry_date'         => 'date:Y-m-d',
        'promotion_id'        => 'integer',
    ];

    public function disposals()
    {
        return $this->hasMany(InventoryDisposal::class, 'inventory_batch_id');
    }

    public function movements()
    {
        return $this->hasMany(InventoryMovement::class, 'inventory_batch_id');
    }
}
