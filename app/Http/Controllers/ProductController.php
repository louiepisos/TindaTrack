<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Category;
use App\Models\Supplier;
use App\Support\CurrentStore;
use App\Support\ProductNames;
use App\Support\ProductPayload;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

// ProductController - Ga manage sa inventory products sa current store
// adding and editing is owner only (see routes), a tindera can look up and mark sold out or almost out

class ProductController extends Controller
{
    // Ga pakita sa tanan active products sa store
    public function index()
    {
        return Inertia::render('Products/Index', [
            'products'   => ProductPayload::forStore(CurrentStore::id(), true),
            'categories' => Category::where('is_active', true)->orderBy('name')->get(['id', 'name', 'emoji']),
            'suppliers'  => Supplier::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    // find a scanned barcode. older products have their barcode saved in sku
    public function lookupByBarcode(string $barcode)
    {
        $codes = ProductNames::same($barcode);
        $found = Product::with(['category', 'supplier'])
            ->where('store_id', CurrentStore::id())
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereIn('barcode', $codes)->orWhereIn('sku', $codes))
            ->get();
        $product = $found->first(fn ($p) => in_array($p->barcode, $codes, true)) ?? $found->first();

        if (!$product) {
            return response()->json(['message' => 'No product found for barcode ' . $barcode], 404);
        }

        return response()->json(['product' => ProductPayload::make($product, auth()->user()->isOwner())]);
    }

    // quick add: the name of a barcode that is not in this store yet
    public function findName(string $barcode)
    {
        return response()->json(['found' => ProductNames::find(trim($barcode))]);
    }

    // Mag-add og bag ong product sa database
    public function store(Request $request)
    {
        $data = $this->validated($request);
        unset($data['stock_was']);

        $product = new Product($data);
        $product->store_id = CurrentStore::id();
        $product->emoji = $data['emoji'] ?? '📦';
        $product->is_active = true;
        $this->savePhoto($request, $product);
        $product->save();

        // quick add shows its own message
        return back()->with('product', $product->id)
            ->with($request->boolean('quick') ? [] : ['success' => "{$product->name} added. Quick code: {$product->quick_code}."]);
    }

    // Update existing product
    public function update(Request $request, Product $product)
    {
        $data = $this->validated($request, $product);

        DB::transaction(function () use ($request, $product, $data) {
            // only add the difference, something may have been sold while the form was open
            $now = (int) Product::whereKey($product->id)->lockForUpdate()->value('stock_quantity');
            $was = $data['stock_was'] ?? $now;
            $data['stock_quantity'] = max(0, $now + ($data['stock_quantity'] ?? $was) - $was);
            unset($data['stock_was']);
            if ($data['stock_quantity'] > $now) $data['low_at'] = null; // refilled

            $product->fill($data);
            $this->savePhoto($request, $product);
            $product->save();
        });

        return back()->with('success', "{$product->name} updated.");
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $storeId = $product?->store_id ?? CurrentStore::id();
        $oncePerStore = fn ($column) => Rule::unique('products', $column)->where('store_id', $storeId)->ignore($product?->id);

        // a barcode may also be saved in the sku of an older product
        $notTheOther = fn ($column) => function (string $field, $value, Closure $fail) use ($column, $storeId, $product) {
            $other = Product::where('store_id', $storeId)->where($column, $value)->whereKeyNot($product?->id ?? 0)->first();
            if ($other) $fail("{$other->name} already uses this code.");
        };

        $data = $request->validate([
            'name'              => 'required|string|max:255',
            'sku'               => ['nullable', 'string', 'max:100', $oncePerStore('sku'), $notTheOther('barcode')],
            'barcode'           => ['nullable', 'string', 'max:100', $oncePerStore('barcode'), $notTheOther('sku')],
            'quick_code'        => ['nullable', 'integer', 'min:1', 'max:99999', $oncePerStore('quick_code')],
            'emoji'             => 'nullable|string|max:10',
            'description'       => 'nullable|string|max:1000',
            'aliases'           => 'nullable|string|max:255',           // other words to search, like "yosi"
            'category_id'       => 'nullable|exists:categories,id',
            'supplier_id'       => 'nullable|exists:suppliers,id',
            'cost_price'        => 'nullable|numeric|min:0|max:999999', // what one pack (or one item) costs you, empty = not known yet
            'unit_price'        => 'required|numeric|decimal:0,2|gt:0|max:999999',
            'tingi_price'       => 'nullable|numeric|decimal:0,2|gt:0|max:999999',
            'pieces_per_pack'   => 'required|integer|min:1|max:10000',
            'stock_quantity'    => 'nullable|integer|min:0|max:1000000', // in pieces
            'stock_was'         => 'nullable|integer|min:0',             // stock when the form was opened
            'restock_threshold' => 'nullable|integer|min:0|max:1000000',
            'unit'              => 'nullable|string|max:30',
            'pack_unit'         => 'nullable|string|max:30',
            'scan_as'           => 'nullable|in:ask,pack,tingi',
            'is_favorite'       => 'boolean',
            'is_available'      => 'boolean',
            'track_stock'       => 'boolean',
            'photo'             => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'remove_photo'      => 'boolean',
        ], [
            'sku.unique'        => 'Another product in this store has this SKU.',
            'barcode.unique'    => 'Another product in this store has this barcode.',
            'quick_code.unique' => 'Another product in this store has this quick code.',
        ]);
        unset($data['photo'], $data['remove_photo']);

        // no pack = no tingi
        if ((int) $data['pieces_per_pack'] === 1) {
            $data['tingi_price'] = null;
        }

        // these columns can not be empty: keep the old value, or let the default / next code fill it in
        foreach (['sku', 'quick_code', 'emoji', 'stock_quantity', 'restock_threshold', 'unit', 'pack_unit', 'scan_as'] as $field) {
            if (($data[$field] ?? null) === null) unset($data[$field]);
        }

        return $data;
    }

    private function savePhoto(Request $request, Product $product): void
    {
        $old = $product->photo_path;
        if ($request->hasFile('photo')) {
            $product->photo_path = $request->file('photo')->store('products', 'local');
        } elseif ($request->boolean('remove_photo')) {
            $product->photo_path = null;
        } else {
            return;
        }
        if ($old) {
            Storage::disk('local')->delete($old);
        }
    }

    // product photos are private files, so only people of the store see them
    public function photo(Product $product)
    {
        CurrentStore::guard($product->store_id);
        abort_unless($product->photo_path && Storage::disk('local')->exists($product->photo_path), 404);

        // the url changes when the photo changes, so the phone may keep it
        return Storage::disk('local')->response($product->photo_path, null, ['Cache-Control' => 'private, max-age=2592000']);
    }

    // new delivery or newly cooked servings.
    // a product that was not counted starts counting here: what was left + what arrived
    public function addStock(Request $request, Product $product)
    {
        $data = $request->validate([
            'pieces'            => 'required|integer|min:0|max:1000000',
            'left'              => 'nullable|integer|min:0|max:1000000',
            'restock_threshold' => 'nullable|integer|min:0|max:1000000',
        ]);

        DB::transaction(function () use ($product, $data) {
            $now = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
            $starts = !$now->track_stock;
            if ($starts && !isset($data['left'])) {
                throw ValidationException::withMessages(['left' => 'How many are still on the shelf? Type 0 if none.']);
            }
            // when another phone already started counting, only the delivery is added
            $added = $data['pieces'] + ($starts ? $data['left'] : 0);
            if ($added < 1) {
                throw ValidationException::withMessages(['pieces' => 'Type how many arrived.']);
            }

            $now->update([
                'stock_quantity' => $added + ($starts ? 0 : $now->stock_quantity),
                'track_stock'    => true,
                'is_available'   => true,
                'low_at'         => null,
            ] + ($starts && isset($data['restock_threshold']) ? ['restock_threshold' => $data['restock_threshold']] : []));
        });

        return back()->with('success', "{$product->name}: now {$product->refresh()->stockLabel()}.");
    }

    // sold-out switch, also for the tindera ("wala nang kanin")
    public function setAvailable(Request $request, Product $product)
    {
        CurrentStore::guard($product->store_id);
        $data = $request->validate(['is_available' => 'required|boolean']);
        $product->update($data + ($request->boolean('is_available') ? ['low_at' => null] : [])); // available again = refilled

        return back()->with('success', $product->name . ($product->is_available ? ' is available again.' : ' is marked sold out.'));
    }

    // "almost out" button, also for the tindera. puts it on the owner's buying list
    public function setLow(Request $request, Product $product)
    {
        CurrentStore::guard($product->store_id);
        $request->validate(['is_low' => 'required|boolean']);
        $low = $request->boolean('is_low');
        $product->update(['low_at' => $low ? ($product->low_at ?? now()) : null]);

        return back()->with('success', $product->name . ($low ? ' is on the buying list.' : ' is off the buying list.'));
    }

    // Delete (soft delete) ang product, old sales still show it
    public function destroy(Product $product)
    {
        $product->delete();
        return back()->with('success', 'Product removed.');
    }
}
