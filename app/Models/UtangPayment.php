<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// one payment a customer made on their utang (so there is a history, not just a total)
class UtangPayment extends Model
{
    protected $fillable = ['utang_id', 'amount', 'user_id', 'note'];

    protected $casts = ['amount' => 'decimal:2'];

    public function utang(): BelongsTo
    {
        return $this->belongsTo(Utang::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
