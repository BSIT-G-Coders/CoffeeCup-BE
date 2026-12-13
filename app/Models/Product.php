<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    //
    protected $fillable = [
        'name',
        'description',
        'price',
        'coffee_shop_id',
        'image_url',
    ];

    public function coffeeShop(): BelongsTo
    {
        return $this->belongsTo(CoffeeShops::class, 'coffee_shop_id');
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }
}
