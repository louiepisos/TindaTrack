<?php

namespace App\Http\Controllers;

use App\Models\Utang;
use App\Support\CurrentStore;
use App\Support\ProductPayload;
use Inertia\Inertia;

// PosController - the selling page
class PosController extends Controller
{
    public function index()
    {
        $storeId = CurrentStore::id();

        return Inertia::render('Pos', [
            'products'  => ProductPayload::forStore($storeId, auth()->user()->isOwner()),
            // names that already have utang, so the same person is not typed two ways
            'customers' => Utang::where('store_id', $storeId)
                ->whereIn('status', ['unpaid', 'partial'])
                ->distinct()
                ->orderBy('customer_name')
                ->pluck('customer_name'),
        ]);
    }
}
