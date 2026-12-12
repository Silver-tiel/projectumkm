<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    protected $fillable = [
        'business_id',
        'name',
        'unit',
        'cost_price',
        'selling_price',
        'opening_stock',
        'in_transit_quantity',
        'in_transit_days',
        'lead_time_days',
        'safety_stock',
        'order_interval_days',
        'pack_size',
        'prices_as_of',
    ];

    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:2',
            'selling_price' => 'decimal:2',
            'opening_stock' => 'decimal:3',
            'in_transit_quantity' => 'decimal:3',
            'in_transit_days' => 'integer',
            'lead_time_days' => 'integer',
            'safety_stock' => 'decimal:3',
            'order_interval_days' => 'integer',
            'pack_size' => 'decimal:3',
            'prices_as_of' => 'date',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function salesRecords(): HasMany
    {
        return $this->hasMany(SalesRecord::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function stockCounts(): HasMany
    {
        return $this->hasMany(StockCount::class);
    }

    public function inventoryBatches(): HasMany
    {
        return $this->hasMany(InventoryBatch::class);
    }

    public function salesForecasts(): HasMany
    {
        return $this->hasMany(SalesForecast::class);
    }
}
