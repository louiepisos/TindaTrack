<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

// User Model - represent ang app users
// role 'owner': sees every store, prices, costs and profit (logs in with email + password)
// role 'tindera': works in one store, logs in with a 4 digit pin, only sells/records utang

#[Fillable(['name', 'email', 'password', 'role', 'store_id', 'pin', 'is_active', 'last_seen_at'])]
#[Hidden(['password', 'remember_token', 'pin'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_seen_at'      => 'datetime',
            'password'          => 'hashed',
            'pin'               => 'hashed',
            'is_active'         => 'boolean',
            'store_id'          => 'integer',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    // anything that is not exactly 'owner' gets no owner access
    public function isOwner(): bool
    {
        return $this->role === 'owner';
    }

    // the first page after login
    public function homeRoute(): string
    {
        return $this->isOwner() ? 'dashboard' : 'pos';
    }

    // the owner can cancel any sale, a tindera only her own from today
    public function canVoid(Sale $sale): bool
    {
        if ($sale->voided_at) return false;
        if ($this->isOwner()) return true;

        return config('tindatrack.tindera_can_void')
            && $sale->user_id === $this->id
            && $sale->store_id === $this->store_id
            && $sale->created_at->isToday();
    }
}
