<?php

namespace OrderService\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    use HasFactory;

    protected $connection = 'order_sqlite';

    protected $table = 'orders';

    protected $fillable = [
        'user_id',
        'subtotal_amount',
        'discount_amount',
        'total_amount',
        'total_cost_amount',
        'status',
        'payment_status',
        'recipient_name',
        'recipient_phone',
        'shipping_address',
        'customer_note',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'subtotal_amount' => 'float',
            'discount_amount' => 'float',
            'total_amount' => 'float',
            'total_cost_amount' => 'float',
        ];
    }

    /**
     * Danh sách các mặt hàng trong đơn.
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'order_id');
    }
}
