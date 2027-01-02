<?php

namespace OrderService\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Expense extends Model
{
    use HasFactory;

    protected $connection = 'order_sqlite';

    protected $table = 'expenses';

    public const CATEGORIES = [
        'procurement',
        'shipping',
        'marketing',
        'packaging',
        'operating',
        'other',
    ];

    protected $fillable = [
        'title',
        'category',
        'amount',
        'expense_date',
        'note',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'expense_date' => 'date:Y-m-d',
            'created_by' => 'integer',
        ];
    }
}
