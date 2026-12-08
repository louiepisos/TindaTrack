<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use App\Models\UtangPayment;
use App\Support\ProductPayload;
use Inertia\Inertia;

// DashboardController - the owner's view of today: sales and profit per store,
// what is running low, and which staff were active. voided sales never count
class DashboardController extends Controller
{
    public function index()
    {
        $today = Sale::valid()
            ->where('created_at', '>=', today())
            ->groupBy('store_id')
            ->selectRaw("
                store_id,
                COUNT(*) as sales,
                SUM(total_amount) as total,
                SUM(CASE WHEN payment_type = 'utang' THEN total_amount ELSE 0 END) as utang,
                SUM(total_amount - COALESCE(cost_total, 0)) as profit
            ")
            ->toBase()->get()->keyBy('store_id');

        // money received today for old and new utang (money given back is below zero)
        $payments = UtangPayment::join('utang', 'utang.id', '=', 'utang_payments.utang_id')
            ->where('utang_payments.created_at', '>=', today())
            ->groupBy('utang.store_id')
            ->selectRaw('utang.store_id, SUM(utang_payments.amount) as paid')
            ->pluck('paid', 'store_id');

        $noCost = Product::where('is_active', true)->whereNull('cost_price')
            ->groupBy('store_id')->selectRaw('store_id, COUNT(*) as items')->pluck('items', 'store_id');

        // a deactivated store still shows on a day it sold something
        $stores = Store::orderBy('id')->get()
            ->filter(fn ($s) => $s->is_active || $today->has($s->id))
            ->map(fn ($s) => [
                'id'         => $s->id,
                'name'       => $s->name,
                'emoji'      => $s->emoji,
                'color'      => $s->color,
                'sales'      => (int) ($today[$s->id]->sales ?? 0),
                'total'      => round((float) ($today[$s->id]->total ?? 0), 2),
                'utang'      => round((float) ($today[$s->id]->utang ?? 0), 2),
                'profit'     => round((float) ($today[$s->id]->profit ?? 0), 2),
                'utang_paid' => round((float) ($payments[$s->id] ?? 0), 2),
                'no_cost'    => (int) ($noCost[$s->id] ?? 0),
            ])->values();

        $toBuy = Product::with(['store', 'category', 'supplier'])
            ->where('is_active', true)
            ->whereHas('store', fn ($q) => $q->where('is_active', true))
            ->toBuy();

        return Inertia::render('Dashboard', [
            'date'         => now()->format('l, F j'),
            'stores_today' => $stores,
            'all'          => [
                'sales'      => $stores->sum('sales'),
                'total'      => round($stores->sum('total'), 2),
                'utang'      => round($stores->sum('utang'), 2),
                'profit'     => round($stores->sum('profit'), 2),
                'utang_paid' => round($stores->sum('utang_paid'), 2),
            ],
            // sold out first, then what the staff marked, then the lowest stock
            'buyCount'     => (clone $toBuy)->count(),
            'buyList'      => $toBuy
                ->orderByRaw('CASE WHEN is_available THEN 1 ELSE 0 END')
                ->orderByRaw('CASE WHEN low_at IS NULL THEN 1 ELSE 0 END')
                ->orderBy('stock_quantity')->orderBy('name')->limit(100)->get()
                ->map(fn ($p) => ProductPayload::make($p, true) + [
                    'store'  => $p->store->emoji . ' ' . $p->store->name,
                    'marked' => $p->low_at?->diffForHumans(),
                ]),
            'staff'        => User::with('store')
                ->where('role', 'tindera')
                ->where('is_active', true)
                ->withCount(['sales as sales_today' => fn ($q) => $q->valid()->where('created_at', '>=', today())])
                ->withSum(['sales as total_today' => fn ($q) => $q->valid()->where('created_at', '>=', today())], 'total_amount')
                ->get()
                ->sortByDesc(fn ($u) => $u->last_seen_at?->timestamp ?? 0)
                ->values()
                ->map(fn ($u) => [
                    'id'        => $u->id,
                    'name'      => $u->name,
                    'store'     => $u->store ? $u->store->emoji . ' ' . $u->store->name : 'No store yet',
                    'online'    => (bool) $u->last_seen_at?->gt(now()->subMinutes(5)),
                    'last_seen' => $u->last_seen_at?->diffForHumans() ?? 'Never logged in',
                    'sales'     => (int) $u->sales_today,
                    'total'     => round((float) $u->total_today, 2),
                ]),
        ]);
    }
}
