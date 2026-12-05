<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Purchase extends Model
{
    protected $fillable = [
        'purchase_code',
        'supplier_name',
        'purchased_at',
        'total_cost',
        'notes',
    ];

    protected $casts = [
        'purchased_at' => 'datetime',
        'total_cost' => 'decimal:2',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }
}
