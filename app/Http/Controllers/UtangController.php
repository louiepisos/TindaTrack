<?php

namespace App\Http\Controllers;

use App\Models\Utang;
use App\Models\UtangPayment;
use App\Support\Cents;
use App\Support\CurrentStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

// UtangController - nag-manage sa customer credits/installments
// "Utang" = debt/credit in Filipino
// Tracks customer balances at payment history, per store

class UtangController extends Controller
{
    // every open utang of the store, plus the last 100 that are finished
    public function index()
    {
        $base = fn () => Utang::with(['items.product', 'payments.user'])->where('store_id', CurrentStore::id())->latest('id');

        $open = $base()->whereIn('status', ['unpaid', 'partial'])->get();
        $done = $base()->whereNotIn('status', ['unpaid', 'partial'])->limit(100)->get();

        return Inertia::render('Utang/Index', [
            'totalUnpaid' => round($open->sum('remaining'), 2),
            'utangs'      => $open->concat($done)->map(fn (Utang $u) => [
                'id'             => $u->id,
                'customer_name'  => $u->customer_name,
                'contact_number' => $u->contact_number,
                'total_amount'   => (float) $u->total_amount,  // Total amount owed
                'paid_amount'    => (float) $u->paid_amount,   // Amount already paid
                'remaining'      => $u->remaining,             // Amount still due
                'status'         => $u->status,
                'created_at'     => $u->created_at->format('M d, Y g:i A'),
                'items'          => $u->items->map(fn ($i) => [
                    'id'       => $i->id,
                    'name'     => $i->name ?? $i->product?->name ?? 'Deleted Product',
                    'emoji'    => $i->product?->emoji ?? '🧾',
                    'qty'      => $i->quantity,
                    'is_tingi' => $i->is_tingi,                // Per piece or per pack?
                    'total'    => (float) $i->total_price,
                ]),
                'payments'       => $u->payments->sortBy('id')->values()->map(fn ($p) => [
                    'id'     => $p->id,
                    'amount' => (float) $p->amount,
                    'by'     => $p->user?->name,
                    'note'   => $p->note,
                    'at'     => $p->created_at?->format('M d, Y g:i A'),
                ]),
            ])->values(),
        ]);
    }

    // Record ang payment para sa utang
    public function pay(Request $request, Utang $utang)
    {
        CurrentStore::guard($utang->store_id);
        $data = $request->validate([
            'amount' => 'required|numeric|decimal:0,2|min:0.01|max:9999999',
            'note'   => 'nullable|string|max:255',
        ]);

        $left = DB::transaction(function () use ($utang, $data, $request) {
            // lock it, so two payments at once can not go over the total
            $utang = Utang::whereKey($utang->id)->lockForUpdate()->firstOrFail();
            $amount = Cents::from($data['amount']);
            $left = Cents::from($utang->remaining);

            if ($left <= 0) {
                throw ValidationException::withMessages(['amount' => 'This utang is already closed.']);
            }
            if ($amount > $left) {
                throw ValidationException::withMessages(['amount' => 'Only ' . Cents::label($left) . ' is left to pay.']);
            }

            UtangPayment::create([
                'utang_id' => $utang->id,
                'amount'   => Cents::toPesos($amount),
                'user_id'  => $request->user()->id,
                'note'     => $data['note'] ?? null,
            ]);
            $utang->update([
                'paid_amount' => Cents::toPesos(Cents::from($utang->paid_amount) + $amount),
                'status'      => $amount === $left ? 'paid' : 'partial',
            ]);

            return $left - $amount;
        });

        return back()->with('success', $left > 0
            ? 'Payment saved. ' . Cents::label($left) . ' left.'
            : "Payment saved. {$utang->customer_name} is fully paid.");
    }
}
