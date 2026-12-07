<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\Utang;
use Tests\StoreTestCase;

class UtangTest extends StoreTestCase
{
    private function utangSale(): Utang
    {
        $p = $this->cigarettes();
        $this->sell($this->tindera, [
            ['product_id' => $p->id, 'quantity' => 1],
            ['name' => 'load 50', 'price' => 50, 'quantity' => 1],
        ], 200, ['payment_type' => 'utang', 'amount_given' => null, 'customer_name' => 'Aling Nena'])->assertSessionHasNoErrors();

        return Utang::firstOrFail();
    }

    private function pay(Utang $utang, $amount)
    {
        return $this->from('/utang')->post("/utang/{$utang->id}/pay", ['amount' => $amount]);
    }

    public function test_an_utang_sale_needs_a_name_and_saves_the_items(): void
    {
        $this->sell($this->tindera, [['name' => 'load', 'price' => 50, 'quantity' => 1]], 50, ['payment_type' => 'utang'])->assertSessionHasErrors('customer_name');

        $this->flushSession();
        $utang = $this->utangSale();
        $this->assertSame('200.00', $utang->total_amount);
        $this->assertSame('unpaid', $utang->status);
        $this->assertSame($this->sari->id, $utang->store_id);
        $this->assertSame(['Cigarettes', 'load 50'], $utang->items->pluck('name')->all());
        $this->assertSame('0.00', Sale::first()->change_amount);
    }

    public function test_payments_are_kept_as_history(): void
    {
        $utang = $this->utangSale();

        $this->pay($utang, 50.25)->assertSessionHasNoErrors();
        $this->assertSame('partial', $utang->fresh()->status);
        $this->assertSame(149.75, $utang->fresh()->remaining);

        $this->pay($utang, 149.76)->assertSessionHasErrors('amount'); // more than what is left
        $this->pay($utang, 0)->assertSessionHasErrors('amount');
        $this->pay($utang, -5)->assertSessionHasErrors('amount');

        $this->pay($utang, 149.75);
        $this->assertSame('paid', $utang->fresh()->status);
        $this->pay($utang, 1)->assertSessionHasErrors('amount');

        $this->assertSame(['50.25', '149.75'], $utang->payments()->orderBy('id')->get()->pluck('amount')->all());
        $this->get('/utang')->assertInertia(fn ($page) => $page
            ->where('totalUnpaid', 0)->has('utangs.0.payments', 2)->where('utangs.0.payments.0.by', 'Ana'));
    }

    public function test_voiding_an_utang_sale_closes_the_utang_and_gives_the_payments_back(): void
    {
        $utang = $this->utangSale();
        $this->pay($utang, 80);

        $this->post('/sales/' . Sale::first()->id . '/void', ['reason' => 'returned'])
            ->assertSessionHas('success', fn ($message) => str_contains($message, '₱80.00'));

        $utang->refresh();
        $this->assertSame('voided', $utang->status);
        $this->assertSame('0.00', $utang->paid_amount);
        $this->assertEquals(0, $utang->remaining);
        $this->assertEquals(0, $utang->payments()->sum('amount')); // +80 and -80
        $this->assertSame(60, $utang->items[0]->product->stock_quantity);

        $this->pay($utang, 10)->assertSessionHasErrors('amount');
        $this->get('/utang')->assertInertia(fn ($page) => $page->where('totalUnpaid', 0));
    }
}
