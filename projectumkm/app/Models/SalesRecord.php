<?php

namespace App\Models;

use Database\Factories\SalesRecordFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesRecord extends Model
{
    /** @use HasFactory<SalesRecordFactory> */
    use HasFactory;

    protected $fillable = [
        'business_id',
        'product_id',
        'sold_on',
        'quantity',
        'unit_price',
        'unit_cost',
        'is_paid',
    ];

    protected function casts(): array
    {
        return [
            'sold_on' => 'date',
            'quantity' => 'decimal:3',
            'unit_price' => 'decimal:2',
            'unit_cost' => 'decimal:2',
            'is_paid' => 'boolean',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
