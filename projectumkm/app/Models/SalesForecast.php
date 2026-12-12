<?php

namespace App\Models;

use Database\Factories\SalesForecastFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesForecast extends Model
{
    /** @use HasFactory<SalesForecastFactory> */
    use HasFactory;

    protected $fillable = [
        'business_id',
        'product_id',
        'period_start',
        'period_end',
        'projected_units',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'projected_units' => 'decimal:3',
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
