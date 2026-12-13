<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CoffeeShops extends Model
{
    //
    protected $fillable = [
        'user_id',
        'name',
        'description',
        'phone',
        'email',
        'website',
        'image_url',
        'city',
        'address',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'coffee_shop_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'coffee_shop_id');
    }
}
