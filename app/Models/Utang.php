<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Utang Model - customer credit/installment records
// "Utang" = debt/credit sa Filipino
// Tracks kung pila ang utang sa customer og kung pila na ang nabayaran

class Utang extends Model
{
    // Table name kay different from convention - 'utang' instead of 'utangs'
    protected $table = 'utang';

    // Mass assignable attributes
    protected $fillable = [
        'store_id',       // Which store
        'customer_name',  // Name of customer
        'contact_number', // Phone number para sa follow-up
        'total_amount',   // Total amount of credit extended
        'paid_amount',    // Amount already paid
        'status',         // unpaid, partial, paid, or voided (the sale was cancelled)
        'user_id',        // Who created ang utang record
        'notes',          // Additional notes
    ];

    // Type casting
    protected $casts = [
        'total_amount' => 'decimal:2',
        'paid_amount'  => 'decimal:2',
        'store_id'     => 'integer',
    ];

    // ── Relationships ──

    // An utang kay naay daghan line items (products)
    public function items(): HasMany
    {
        return $this->hasMany(UtangItem::class);
    }

    // Payments made on this utang (history)
    public function payments(): HasMany
    {
        return $this->hasMany(UtangPayment::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    // An utang kay belongs to a user (who recorded it)
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // ── Computed Attributes ──

    // Get ang remaining balance (still owed)
    public function getRemainingAttribute(): float
    {
        if ($this->status === 'voided') return 0;
        return round($this->total_amount - $this->paid_amount, 2);
    }
}
