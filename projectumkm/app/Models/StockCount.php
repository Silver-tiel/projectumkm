<?php

namespace App\Models;

use Database\Factories\StockCountFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockCount extends Model
{
    /** @use HasFactory<StockCountFactory> */
    use HasFactory;

    protected $fillable = [
        'business_id',
        'product_id',
        'counted_on',
        'quantity',
    ];

    protected function casts(): array
    {
        return [
            'counted_on' => 'date',
            'quantity' => 'decimal:3',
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
