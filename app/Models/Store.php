<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Store - one branch of the family business (sari-sari store, karinderya, ...)
// each store has its own products, stock, sales and utang
class Store extends Model
{
    protected $fillable = ['name', 'emoji', 'address', 'color', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function staff(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
