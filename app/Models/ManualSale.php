<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ManualSale extends Model
{
    protected $fillable = [
        'sale_code',
        'customer_name',
        'sold_at',
        'payment_method',
        'total_amount',
        'notes',
    ];

    protected $casts = [
        'sold_at' => 'datetime',
        'total_amount' => 'decimal:2',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(ManualSaleItem::class);
    }
}
