<?php

namespace OrderService\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    use HasFactory;

    protected $connection = 'order_sqlite';

    protected $table = 'order_items';

    protected $fillable = [
        'order_id',
        'fruit_id',
        'product_name',
        'category_name',
        'quantity_kg',
        'original_unit_price',
        'unit_price',
        'discount_amount',
        'cost_price_per_kg',
        'total_cost_amount',
        'line_total',
        'is_promotion',
        'promotion_id',
        'promotion_batch_id',
        'reserved_batches',
    ];

    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'fruit_id' => 'integer',
            'quantity_kg' => 'float',
            'original_unit_price' => 'float',
            'unit_price' => 'float',
            'discount_amount' => 'float',
            'cost_price_per_kg' => 'float',
            'total_cost_amount' => 'float',
            'line_total' => 'float',
            'is_promotion' => 'boolean',
            'promotion_id' => 'integer',
            'promotion_batch_id' => 'integer',
            'reserved_batches' => 'array',
        ];
    }

    /**
     * Đơn hàng chứa sản phẩm này.
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }
}
