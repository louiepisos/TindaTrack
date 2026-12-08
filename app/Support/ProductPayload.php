<?php

namespace App\Support;

use App\Models\Product;
use App\Models\SaleItem;
use Illuminate\Support\Collection;

// the product fields the screens get. costs are only sent to the owner.
class ProductPayload
{
    public static function make(Product $p, bool $owner, array $sold = []): array
    {
        $data = [
            'id'              => $p->id,
            'store_id'        => $p->store_id,
            'name'            => $p->name,
            'sku'             => $p->sku,
            'barcode'         => $p->barcode,
            'quick_code'      => $p->quick_code,
            'emoji'           => $p->emoji ?: '📦',
            'photo_url'       => $p->photo_url,
            'aliases'         => $p->aliases,
            'category_id'     => $p->category_id,
            'category'        => optional($p->category)->name,
            'unit_price'      => (float) $p->unit_price,
            'tingi_price'     => $p->tingi_price !== null ? (float) $p->tingi_price : null,
            'pieces_per_pack' => (int) $p->pieces_per_pack,
            'has_tingi'       => $p->hasTingi(),
            'stock'           => (int) $p->stock_quantity,
            'stock_label'     => $p->stockLabel(),
            'threshold'       => (int) $p->restock_threshold,
            'unit'            => $p->unit ?: 'pcs',
            'pack_unit'       => $p->pack_unit ?: 'pack',
            'scan_as'         => $p->scan_as ?: 'ask',
            'is_favorite'     => (bool) $p->is_favorite,
            'is_available'    => (bool) $p->is_available,
            'track_stock'     => (bool) $p->track_stock,
            'is_low'          => (bool) $p->low_at,
            'status'          => $p->status,
            'sold_7d'         => (int) ($sold[$p->id] ?? 0),
        ];

        if ($owner) {
            $data['cost_price'] = $p->cost_price !== null ? (float) $p->cost_price : null;
            $data['supplier_id'] = $p->supplier_id;
            $data['supplier'] = optional($p->supplier)->name;
            $data['description'] = $p->description;
        }

        return $data;
    }

    // how often each product was sold this week in a store (for "best sellers first")
    public static function soldLastWeek(int $storeId): array
    {
        return SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.store_id', $storeId)
            ->whereNull('sales.voided_at')
            ->where('sales.created_at', '>=', now()->subDays(7))
            ->whereNotNull('sale_items.product_id')
            ->groupBy('sale_items.product_id')
            ->selectRaw('sale_items.product_id, SUM(sale_items.quantity) as sold')
            ->pluck('sold', 'product_id')
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    public static function forStore(int $storeId, bool $owner): Collection
    {
        $sold = self::soldLastWeek($storeId);

        return Product::with(['category', 'supplier'])
            ->where('store_id', $storeId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn ($p) => self::make($p, $owner, $sold))
            ->values();
    }
}
