<?php

namespace App\Models;

use Database\Factories\CapitalEntryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CapitalEntry extends Model
{
    /** @use HasFactory<CapitalEntryFactory> */
    use HasFactory;

    protected $fillable = [
        'business_id',
        'occurred_on',
        'entry_type',
        'amount',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'occurred_on' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
