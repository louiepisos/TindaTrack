<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

// Product Model - represent ang inventory items/products
// naay pricing info, stock levels, og relationships sa category og supplier
//
// how tingi works (pieces_per_pack > 1, e.g. cigarettes 20 sticks):
//   unit_price  = price of a whole pack       tingi_price = price of 1 piece
//   cost_price  = what one pack costs you     stock_quantity = counted in PIECES
//   selling a pack takes pieces_per_pack pieces, selling tingi takes 1 piece
// products with pieces_per_pack = 1 are sold as one item at unit_price.
// karinderya food like rice can turn track_stock off (no counting at all).
// cost_price can be empty (not known yet), then a sale adds no profit.

class Product extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'store_id', 'name', 'sku', 'quick_code', 'emoji', 'photo_path', 'description', 'aliases',
        'category_id', 'supplier_id',
        'unit_price', 'cost_price', 'tingi_price', 'pieces_per_pack',
        'stock_quantity', 'restock_threshold', 'max_stock',
        'unit', 'pack_unit', 'scan_as', 'barcode',
        'is_active', 'is_favorite', 'is_available', 'track_stock', 'low_at',
    ];

    protected $casts = [
        'unit_price'        => 'decimal:2',
        'cost_price'        => 'decimal:4',
        'store_id'          => 'integer',
        'tingi_price'       => 'decimal:2',
        'pieces_per_pack'   => 'integer',
        'stock_quantity'    => 'integer',
        'restock_threshold' => 'integer',
        'quick_code'        => 'integer',
        'is_active'         => 'boolean',
        'is_favorite'       => 'boolean',
        'is_available'      => 'boolean',
        'track_stock'       => 'boolean',
        'low_at'            => 'datetime',
    ];

    protected $appends = ['status'];

    // new products get a store, a sku and the next free quick code by themselves
    protected static function booted(): void
    {
        static::creating(function (Product $p) {
            $p->store_id ??= Store::orderBy('id')->value('id');
            if (empty($p->sku)) {
                $p->sku = 'PRD-' . strtoupper(Str::random(6));
            }
            if (empty($p->quick_code)) {
                $p->quick_code = (int) static::where('store_id', $p->store_id)->max('quick_code') + 1;
            }
        });

        // a deleted product gives its codes back, so the same item can be added again
        static::deleted(function (Product $p) {
            $p->forceFill(['sku' => $p->sku . '-DEL' . $p->id, 'barcode' => null, 'quick_code' => null])->saveQuietly();
        });
    }

    // ── Relationships ──

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    // ── tingi helpers ──

    public function hasTingi(): bool
    {
        return $this->pieces_per_pack > 1 && (float) $this->tingi_price > 0;
    }

    // how many stock units one sold item takes
    public function piecesFor(bool $isTingi): int
    {
        return $isTingi ? 1 : max(1, (int) $this->pieces_per_pack);
    }

    // what one sold item cost you (a piece costs pack cost / pieces per pack), null = not known yet
    public function costFor(bool $isTingi): ?float
    {
        if ($this->cost_price === null) return null;
        $pack = (float) $this->cost_price;
        return $isTingi && $this->pieces_per_pack > 1 ? round($pack / $this->pieces_per_pack, 4) : $pack;
    }

    public function priceFor(bool $isTingi): float
    {
        return $isTingi && $this->hasTingi() ? (float) $this->tingi_price : (float) $this->unit_price;
    }

    // "3 packs + 4 sticks" / "12 pcs"
    public function stockLabel(): string
    {
        if (!$this->is_available) return 'Sold out';
        if (!$this->track_stock) return $this->low_at ? 'Almost out' : 'Available';
        $qty = (int) $this->stock_quantity;
        if ($this->pieces_per_pack > 1) {
            $packs = intdiv(max(0, $qty), $this->pieces_per_pack);
            $loose = max(0, $qty) % $this->pieces_per_pack;
            $parts = [];
            if ($packs) $parts[] = $packs . ' ' . Str::plural($this->pack_unit ?: 'pack', $packs);
            if ($loose || !$packs) $parts[] = $loose . ' ' . ($this->unit ?: 'pcs');
            return implode(' + ', $parts);
        }
        return $qty . ' ' . ($this->unit ?: 'pcs');
    }

    // critical / low / active, used for colours and the low stock list
    public function getStatusAttribute(): string
    {
        if (!$this->is_available) return 'critical';
        if ($this->track_stock) {
            if ($this->stock_quantity <= 0) return 'critical';
            if ($this->stock_quantity <= ($this->restock_threshold * 0.5)) return 'critical';
            if ($this->stock_quantity <= $this->restock_threshold) return 'low';
        }
        return $this->low_at ? 'low' : 'active'; // low_at = marked "almost out" by hand
    }

    // what to buy: sold out, marked "almost out", or counted and running low
    public function scopeToBuy(Builder $query): void
    {
        $query->where(fn ($q) => $q
            ->where('is_available', false)
            ->orWhereNotNull('low_at')
            ->orWhere(fn ($w) => $w->where('track_stock', true)->whereColumn('stock_quantity', '<=', 'restock_threshold')));
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo_path ? route('products.photo', ['product' => $this->id, 'v' => substr(md5($this->photo_path), 0, 8)]) : null;
    }
}
