<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Support\Cents;
use App\Support\CurrentStore;
use App\Support\SaleRecorder;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

// SaleController - sale history, saving a sale and voiding a mistake
// the computing is in App\Support\SaleRecorder

class SaleController extends Controller
{
    // owner: every sale of the store. tindera: only her own sales from today
    public function index(Request $request)
    {
        $user = $request->user();
        $filter = $request->validate([
            'from' => 'nullable|date_format:Y-m-d',
            'to'   => 'nullable|date_format:Y-m-d',
            'type' => 'nullable|in:all,paid,utang,voided',
            'q'    => 'nullable|string|max:100',
        ]);

        $from = $user->isOwner() && !empty($filter['from']) ? Carbon::parse($filter['from']) : today();
        $to = $user->isOwner() && !empty($filter['to']) ? Carbon::parse($filter['to']) : today();

        $inRange = Sale::where('sales.store_id', CurrentStore::id())
            ->where('sales.created_at', '>=', $from->copy()->startOfDay())
            ->where('sales.created_at', '<', $to->copy()->addDay()->startOfDay())
            ->when(!$user->isOwner(), fn ($q) => $q->where('sales.user_id', $user->id));

        $sums = (clone $inRange)->valid()->selectRaw("
            COUNT(*) as sales,
            COALESCE(SUM(CASE WHEN payment_type = 'paid' THEN total_amount ELSE 0 END), 0) as cash,
            COALESCE(SUM(CASE WHEN payment_type = 'utang' THEN total_amount ELSE 0 END), 0) as utang,
            COALESCE(SUM(total_amount - COALESCE(cost_total, 0)), 0) as profit
        ")->toBase()->first();

        $type = $filter['type'] ?? 'all';
        $search = trim($filter['q'] ?? '');
        $receipt = (int) preg_replace('/\D/', '', $search);

        $sales = (clone $inRange)
            ->with(['items.product', 'user', 'utang', 'voidedBy'])
            ->when($type === 'voided', fn ($q) => $q->whereNotNull('voided_at'))
            ->when(in_array($type, ['paid', 'utang']), fn ($q) => $q->valid()->where('payment_type', $type))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('id', $receipt)
                ->orWhereHas('utang', fn ($u) => $u->whereRaw('LOWER(customer_name) LIKE ?', ['%' . mb_strtolower($search) . '%']))))
            ->latest('id')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (Sale $s) => $this->payload($s, $user));

        return Inertia::render('Sales/Index', [
            'sales'   => $sales,
            'filter'  => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'type' => $type, 'q' => $search],
            'today'   => today()->toDateString(),
            'summary' => [
                'sales'  => (int) $sums->sales,
                'cash'   => (float) $sums->cash,
                'utang'  => (float) $sums->utang,
                'profit' => $user->isOwner() ? round((float) $sums->profit, 2) : null,
            ],
        ]);
    }

    private function payload(Sale $s, $user): array
    {
        return [
            'id'            => $s->id,
            'receipt_no'    => $s->receiptNo(),
            'payment_type'  => $s->payment_type,
            'total_amount'  => (float) $s->total_amount,
            'amount_given'  => (float) $s->amount_given,
            'change_amount' => (float) $s->change_amount,
            'profit'        => $user->isOwner() && $s->cost_total !== null ? round($s->total_amount - $s->cost_total, 2) : null,
            'customer'      => $s->utang?->customer_name,
            'utang_paid'    => (float) ($s->utang?->paid_amount ?? 0),
            'cashier'       => $s->user?->name ?? 'Unknown',
            'created_at'    => $s->created_at->format('M d, Y g:i A'),
            'items_count'   => (int) $s->items->sum('quantity'),
            'can_void'      => $user->canVoid($s),
            'voided'        => $s->voided_at ? [
                'at'     => $s->voided_at->format('M d, Y g:i A'),
                'by'     => $s->voidedBy?->name ?? 'Unknown',
                'reason' => $s->void_reason,
            ] : null,
            'items'         => $s->items->map(fn ($i) => [
                'id'         => $i->id,
                'name'       => $i->name ?? $i->product?->name ?? 'Deleted Product',
                'emoji'      => $i->product?->emoji ?? '🧾',
                'quantity'   => $i->quantity,
                'is_tingi'   => $i->is_tingi,
                'unit_price' => (float) $i->unit_price,
                'total'      => (float) $i->total_price,
            ]),
        ];
    }

    // Store ang bag ong sale transaction
    public function store(Request $request)
    {
        $data = $request->validate([
            'store_id'           => 'required|integer',
            'client_key'         => 'nullable|string|max:40',
            'items'              => 'required|array|min:1|max:200',
            'items.*.product_id' => 'nullable|integer',
            'items.*.name'       => 'required_without:items.*.product_id|nullable|string|max:100',
            'items.*.price'      => 'required_without:items.*.product_id|nullable|numeric|decimal:0,2|min:0.01|max:999999',
            'items.*.quantity'   => 'required|integer|min:1|max:9999',
            'items.*.is_tingi'   => 'boolean',
            'total_amount'       => 'required|numeric|min:0',
            'payment_type'       => 'required|in:paid,utang',
            'amount_given'       => 'required_if:payment_type,paid|nullable|numeric|decimal:0,2|min:0|max:9999999',
            'customer_name'      => 'required_if:payment_type,utang|nullable|string|max:255',
            'contact_number'     => 'nullable|string|max:50',
        ], [
            'amount_given.required_if'  => 'Type the cash the customer gave.',
            'customer_name.required_if' => 'Type the name of the customer.',
        ]);

        // the owner may have switched stores in another tab
        if ((int) $data['store_id'] !== CurrentStore::id()) {
            return back()->withErrors(['cart' => 'You are now in another store. Reload the page before selling.']);
        }

        $sale = SaleRecorder::record($request->user(), CurrentStore::id(), $data);

        return back()->with('sale', [
            'id'           => $sale->id,
            'receipt_no'   => $sale->receiptNo(),
            'payment_type' => $sale->payment_type,
            'total'        => (float) $sale->total_amount,
            'change'       => (float) $sale->change_amount,
            'customer'     => $sale->utang?->customer_name,
        ]);
    }

    // Cancel a mistaken sale and return its stock
    public function void(Request $request, Sale $sale)
    {
        CurrentStore::guard($sale->store_id);
        $data = $request->validate(['reason' => 'required|string|max:255']);

        if (!$sale->voided_at && !$request->user()->canVoid($sale)) {
            abort(403, 'Ask the owner to void this sale.');
        }

        $refund = SaleRecorder::void($sale, $request->user(), $data['reason']);

        return back()->with('success', $sale->receiptNo() . ' voided, stock returned. ' . ($refund > 0
            ? 'Give back ' . Cents::label($refund) . ' to the customer.'
            : 'No money to give back.'));
    }
}
