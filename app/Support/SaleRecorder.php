<?php

namespace App\Support;

use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Models\Utang;
use App\Models\UtangPayment;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// saves and cancels sales. prices, totals, stock and cost are all worked out here,
// the numbers sent by the phone are only used to check that the cashier saw the same total
class SaleRecorder
{
    public static function record(User $user, int $storeId, array $data): Sale
    {
        $key = $data['client_key'] ?? null;

        try {
            return DB::transaction(function () use ($user, $storeId, $data, $key) {
                return self::alreadySaved($storeId, $key, $data) ?? self::save($user, $storeId, $data, $key);
            });
        } catch (UniqueConstraintViolationException $e) {
            // the same cart arrived twice at the same moment
            return self::alreadySaved($storeId, $key, $data) ?? throw $e;
        }
    }

    // the cart was saved but the answer never reached the phone, so it was sent again
    private static function alreadySaved(int $storeId, ?string $key, array $data): ?Sale
    {
        $sale = $key ? Sale::where('store_id', $storeId)->where('client_key', $key)->first() : null;
        $changed = $sale && (Cents::from($sale->total_amount) !== Cents::from($data['total_amount'])
            || $sale->payment_type !== $data['payment_type']);
        if ($changed) {
            self::fail('This cart was already saved as ' . $sale->receiptNo() . ' (' . Cents::label(Cents::from($sale->total_amount))
                . '). Clear the cart and sell only what was added after that.');
        }

        return $sale;
    }

    private static function save(User $user, int $storeId, array $data, ?string $key): Sale
    {
        // lock the products (always in the same order) so two phones can not sell the last piece twice
        $ids = collect($data['items'])->pluck('product_id')->filter()->unique()->all();
        $products = Product::whereIn('id', $ids)
            ->where('store_id', $storeId)
            ->where('is_active', true)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        // look again: the same cart may have been saved while this one waited for the lock
        if ($saved = self::alreadySaved($storeId, $key, $data)) {
            return $saved;
        }

        $lines = [];
        $pieces = [];
        $total = 0;
        $cost = 0.0;

        foreach ($data['items'] as $item) {
            $line = empty($item['product_id'])
                ? self::miscLine($item)
                : self::productLine($user, $products->get($item['product_id']), $item);

            $total += Cents::from($line['total_price']);
            $cost += $line['cost_price'] * $line['quantity'];
            if ($line['base_qty'] > 0) {
                $pieces[$line['product_id']] = ($pieces[$line['product_id']] ?? 0) + $line['base_qty'];
            }
            $lines[] = $line;
        }

        foreach ($pieces as $id => $count) {
            $product = $products[$id];
            if ($product->stock_quantity < $count) {
                self::fail("Not enough stock for {$product->name}. Left: {$product->stockLabel()}.");
            }
        }

        if ($total > 999999999) {
            self::fail('That total is too big. Check the quantities.');
        }
        if ($total !== Cents::from($data['total_amount'])) {
            self::fail('A price changed. The total is now ' . Cents::label($total) . '. Check it, then press again.');
        }

        $isUtang = $data['payment_type'] === 'utang';
        $given = $isUtang ? 0 : Cents::from($data['amount_given'] ?? 0);
        if (!$isUtang && $given < $total) {
            throw ValidationException::withMessages(['amount_given' => 'The cash is less than the total.']);
        }

        $sale = Sale::create([
            'store_id'      => $storeId,
            'user_id'       => $user->id,
            'total_amount'  => Cents::toPesos($total),
            'amount_given'  => Cents::toPesos($given),
            'change_amount' => Cents::toPesos($isUtang ? 0 : $given - $total),
            'payment_type'  => $isUtang ? 'utang' : 'paid',
            'utang_id'      => $isUtang ? self::makeUtang($user, $storeId, $data, $lines, $total)->id : null,
            'cost_total'    => round($cost, 4),
            'client_key'    => $key,
        ]);
        $sale->items()->createMany($lines);

        foreach ($pieces as $id => $count) {
            $products[$id]->decrement('stock_quantity', $count);
        }

        return $sale;
    }

    private static function productLine(User $user, ?Product $product, array $item): array
    {
        if (!$product) {
            self::fail('An item in the cart is not sold in this store anymore. Remove it and try again.');
        }

        $tingi = (bool) ($item['is_tingi'] ?? false);
        if ($tingi && !$product->hasTingi()) {
            self::fail("{$product->name} is not sold by tingi.");
        }
        if (!$product->is_available) {
            self::fail("{$product->name} is sold out.");
        }

        // only the owner may sell at another price
        $price = $user->isOwner() && isset($item['price']) ? $item['price'] : $product->priceFor($tingi);
        $qty = (int) $item['quantity'];

        return [
            'product_id'  => $product->id,
            'name'        => $product->name,
            'quantity'    => $qty,
            'base_qty'    => $product->track_stock ? $product->piecesFor($tingi) * $qty : 0,
            'is_tingi'    => $tingi,
            'unit_price'  => Cents::toPesos(Cents::from($price)),
            // cost not known yet = no profit, the same as misc items
            'cost_price'  => $product->costFor($tingi) ?? Cents::from($price) / 100,
            'total_price' => Cents::toPesos(Cents::from($price) * $qty),
        ];
    }

    // "load 50": no product and no known cost, so it adds to sales but not to profit
    private static function miscLine(array $item): array
    {
        $price = Cents::from($item['price']);
        $qty = (int) $item['quantity'];

        return [
            'product_id'  => null,
            'name'        => trim($item['name']),
            'quantity'    => $qty,
            'base_qty'    => 0,
            'is_tingi'    => false,
            'unit_price'  => Cents::toPesos($price),
            'cost_price'  => $price / 100,
            'total_price' => Cents::toPesos($price * $qty),
        ];
    }

    private static function makeUtang(User $user, int $storeId, array $data, array $lines, int $total): Utang
    {
        $utang = Utang::create([
            'store_id'       => $storeId,
            'customer_name'  => trim($data['customer_name']),
            'contact_number' => $data['contact_number'] ?? null,
            'total_amount'   => Cents::toPesos($total),
            'paid_amount'    => 0,
            'status'         => 'unpaid',
            'user_id'        => $user->id,
        ]);
        $utang->items()->createMany(array_map(
            fn ($l) => collect($l)->only(['product_id', 'name', 'quantity', 'is_tingi', 'unit_price', 'total_price'])->all(),
            $lines
        ));

        return $utang;
    }

    // cancel a sale: stock goes back, the utang is closed.
    // returns the centavos to give back to the customer
    public static function void(Sale $sale, User $user, string $reason): int
    {
        return DB::transaction(function () use ($sale, $user, $reason) {
            $sale = Sale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if ($sale->voided_at) {
                throw ValidationException::withMessages(['reason' => 'This sale was already voided.']);
            }

            $back = $sale->items()->whereNotNull('product_id')->get()->groupBy('product_id')->sortKeys();
            foreach ($back as $productId => $items) {
                if ($pieces = (int) $items->sum('base_qty')) {
                    Product::withTrashed()->whereKey($productId)->increment('stock_quantity', $pieces);
                }
            }

            $refund = $sale->payment_type === 'utang'
                ? self::closeUtang($sale, $user)
                : Cents::from($sale->total_amount);

            $sale->update(['voided_at' => now(), 'voided_by' => $user->id, 'void_reason' => $reason]);

            return $refund;
        });
    }

    // what she already paid is written as money given back, so the history adds up to zero
    private static function closeUtang(Sale $sale, User $user): int
    {
        $utang = Utang::whereKey($sale->utang_id)->lockForUpdate()->first();
        if (!$utang) {
            return 0;
        }

        $paid = Cents::from($utang->paid_amount);
        if ($paid > 0) {
            UtangPayment::create([
                'utang_id' => $utang->id,
                'amount'   => Cents::toPesos(-$paid),
                'user_id'  => $user->id,
                'note'     => 'Given back, sale voided',
            ]);
        }
        $utang->update(['paid_amount' => 0, 'status' => 'voided']);

        return $paid;
    }

    private static function fail(string $message): never
    {
        throw ValidationException::withMessages(['cart' => $message]);
    }
}
