<?php

namespace App\Http\Controllers;

use App\Models\Store;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

// StoreController - the owner's stores. a store is never deleted, only deactivated,
// because its products, sales and utang belong to it
class StoreController extends Controller
{
    public function index()
    {
        return Inertia::render('Stores/Index', [
            'allStores' => Store::withCount([
                'products' => fn ($q) => $q->where('is_active', true),
                'staff'    => fn ($q) => $q->where('role', 'tindera')->where('is_active', true),
            ])->orderByDesc('is_active')->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $store = Store::create($this->validated($request));

        return back()->with('success', "{$store->name} added.");
    }

    public function update(Request $request, Store $store)
    {
        $data = $this->validated($request);
        $closing = $store->is_active && !$data['is_active'];
        if ($closing && !Store::where('is_active', true)->whereKeyNot($store->id)->exists()) {
            throw ValidationException::withMessages(['is_active' => 'You need at least one active store.']);
        }
        $store->update($data);

        return back()->with('success', "{$store->name} saved.");
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name'      => 'required|string|max:100',
            'emoji'     => 'required|string|max:10',
            'address'   => 'nullable|string|max:255',
            'color'     => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'is_active' => 'required|boolean',
        ]);
    }

    // the owner picks which store the screens show
    public function switch(Request $request, Store $store)
    {
        if (!$store->is_active) {
            return back()->with('error', "{$store->name} is not active.");
        }
        $request->session()->put('store_id', $store->id);

        return back();
    }
}
