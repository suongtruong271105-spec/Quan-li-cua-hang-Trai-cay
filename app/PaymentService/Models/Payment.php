<?php

namespace App\PaymentService\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $connection = 'payment_sqlite';

    protected $fillable = [
        'user_id',
        'order_id',
        'provider',
        'transaction_ref',
        'amount',
        'currency',
        'status',
        'provider_transaction_id',
        'provider_response_code',
        'payment_url',
        'gateway_response',
        'paid_at',
        'order_synced_at',
        'order_sync_error',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'order_id' => 'integer',
            'amount' => 'integer',
            'gateway_response' => 'array',
            'paid_at' => 'datetime',
            'order_synced_at' => 'datetime',
        ];
    }
}
