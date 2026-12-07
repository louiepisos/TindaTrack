<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\User;
use App\Models\Utang;
use App\Support\SaleRecorder;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\StoreTestCase;

class SaleTest extends StoreTestCase
{
    public function test_a_pack_takes_all_its_pieces_and_tingi_takes_one(): void
    {
        $p = $this->cigarettes();

        $this->sell($this->tindera, [
            ['product_id' => $p->id, 'quantity' => 2, 'is_tingi' => false],
            ['product_id' => $p->id, 'quantity' => 3, 'is_tingi' => true],
        ], 327, ['amount_given' => 500])->assertSessionHasNoErrors()->assertSessionHas('sale.change', 173.0);

        $this->assertSame(60 - 43, $p->fresh()->stock_quantity);

        $sale = Sale::with('items')->first();
        $this->assertSame('327.00', $sale->total_amount);
        $this->assertSame('173.00', $sale->change_amount);
        $this->assertSame('279.5000', $sale->cost_total); // 2 x 130 + 3 x 6.50
        $this->assertSame($this->sari->id, $sale->store_id);
        $this->assertSame([40, 3], $sale->items->pluck('base_qty')->all());
        $this->assertSame(['Cigarettes', 'Cigarettes'], $sale->items->pluck('name')->all());
    }

    public function test_pack_and_tingi_together_can_not_take_more_than_the_stock(): void
    {
        $p = $this->cigarettes(['stock_quantity' => 22]);

        $this->sell($this->tindera, [
            ['product_id' => $p->id, 'quantity' => 1, 'is_tingi' => false],
            ['product_id' => $p->id, 'quantity' => 3, 'is_tingi' => true],
        ], 177)->assertSessionHasErrors('cart');

        $this->assertSame(22, $p->fresh()->stock_quantity);
        $this->assertSame(0, Sale::count());
    }

    public function test_tingi_is_refused_for_a_product_without_tingi(): void
    {
        $p = $this->noodles();
        $noTingiPrice = $this->cigarettes(['tingi_price' => null]);

        $this->sell($this->tindera, [['product_id' => $p->id, 'quantity' => 1, 'is_tingi' => true]], 14)->assertSessionHasErrors('cart');
        $this->sell($this->tindera, [['product_id' => $noTingiPrice->id, 'quantity' => 1, 'is_tingi' => true]], 150)->assertSessionHasErrors('cart');
        $this->assertSame(0, Sale::count());
    }

    public function test_a_tindera_can_not_change_a_price_but_the_owner_can(): void
    {
        $p = $this->noodles();
        $cheap = [['product_id' => $p->id, 'quantity' => 1, 'price' => 1]];

        $this->sell($this->tindera, $cheap, 1)->assertSessionHasErrors('cart');
        // her price is also ignored when the total is right
        $this->sell($this->tindera, $cheap, 14)->assertSessionHasNoErrors();
        $this->assertSame('14.00', Sale::latest('id')->first()->items[0]->unit_price);

        $this->sell($this->owner, [['product_id' => $p->id, 'quantity' => 2, 'price' => 12.5]], 25)->assertSessionHasNoErrors();
        $this->assertSame('25.00', Sale::latest('id')->first()->total_amount);
    }

    public function test_totals_are_exact_to_the_centavo(): void
    {
        $a = $this->noodles(['unit_price' => 0.1]);
        $b = $this->noodles(['unit_price' => 0.2]);

        $this->sell($this->tindera, [
            ['product_id' => $a->id, 'quantity' => 1],
            ['product_id' => $b->id, 'quantity' => 1],
        ], 0.3, ['amount_given' => 1])->assertSessionHasNoErrors();
        $this->assertSame('0.70', Sale::first()->change_amount);
    }

    public function test_cash_less_than_the_total_is_refused(): void
    {
        $p = $this->noodles();
        $this->sell($this->tindera, [['product_id' => $p->id, 'quantity' => 2]], 28, ['amount_given' => 27.99])->assertSessionHasErrors('amount_given');
        $this->assertSame(0, Sale::count());
        $this->assertSame(10, $p->fresh()->stock_quantity);
    }

    public function test_the_same_cart_sent_twice_is_saved_once(): void
    {
        $p = $this->noodles();
        for ($i = 0; $i < 2; $i++) {
            $this->sell($this->tindera, [['product_id' => $p->id, 'quantity' => 1]], 14, ['client_key' => 'abc'])->assertSessionHas('sale');
        }
        $this->assertSame(1, Sale::count());
        $this->assertSame(9, $p->fresh()->stock_quantity);

        // a changed cart with the same key is not silently dropped
        $this->sell($this->tindera, [['product_id' => $p->id, 'quantity' => 2]], 28, ['client_key' => 'abc'])->assertSessionHasErrors('cart');
    }

    public function test_the_last_piece_sent_twice_at_the_same_moment_is_one_sale(): void
    {
        $p = $this->noodles(['stock_quantity' => 1]);
        $cart = [
            'items' => [['product_id' => $p->id, 'quantity' => 1]], 'total_amount' => 14,
            'amount_given' => 20, 'payment_type' => 'paid', 'client_key' => 'abc',
        ];

        // the copy is saved right after the first one looked for it
        $copy = null;
        DB::listen(function ($query) use (&$copy, $cart, $p) {
            if ($copy === null && str_contains($query->sql, 'client_key')) {
                $copy = false;
                $copy = SaleRecorder::record($this->tindera, $p->store_id, $cart);
            }
        });
        $sale = SaleRecorder::record($this->tindera, $p->store_id, $cart);

        $this->assertSame($copy->id, $sale->id);
        $this->assertSame(1, Sale::count());
        $this->assertSame(0, $p->fresh()->stock_quantity);
    }

    public function test_misc_items_need_no_product_and_add_no_profit(): void
    {
        $this->sell($this->tindera, [['name' => 'load 50', 'price' => 50, 'quantity' => 1]], 50)->assertSessionHasNoErrors();

        $sale = Sale::with('items')->first();
        $this->assertNull($sale->items[0]->product_id);
        $this->assertSame('load 50', $sale->items[0]->name);
        $this->assertSame('50.0000', $sale->cost_total);

        $this->sell($this->tindera, [['quantity' => 1]], 0)->assertSessionHasErrors(['items.0.name', 'items.0.price']);
    }

    public function test_food_that_is_not_counted_only_has_a_sold_out_switch(): void
    {
        $rice = $this->noodles(['name' => 'Kanin', 'track_stock' => false, 'stock_quantity' => 0]);
        $this->sell($this->tindera, [['product_id' => $rice->id, 'quantity' => 5]], 70)->assertSessionHasNoErrors();
        $this->assertSame(0, $rice->fresh()->stock_quantity);

        $this->post("/products/{$rice->id}/available", ['is_available' => false])->assertSessionHasNoErrors();
        $this->sell($this->tindera, [['product_id' => $rice->id, 'quantity' => 1]], 14)->assertSessionHasErrors('cart');
    }

    public function test_tingi_profit_does_not_drift(): void
    {
        // a 100 peso bag of 110 candies sold one by one at 1.50
        $p = $this->cigarettes(['name' => 'Candy', 'unit_price' => 140, 'tingi_price' => 1.5, 'cost_price' => 100, 'pieces_per_pack' => 110, 'stock_quantity' => 110]);
        for ($i = 0; $i < 110; $i++) {
            $this->sell($this->tindera, [['product_id' => $p->id, 'quantity' => 1, 'is_tingi' => true]], 1.5)->assertSessionHasNoErrors();
        }

        $this->assertSame(0, $p->fresh()->stock_quantity);
        $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn ($page) => $page
            ->where('all.total', 165)->where('all.profit', 65)); // 165 - 100
    }

    public function test_void_returns_the_stock_and_does_not_count_in_sales_or_profit(): void
    {
        $p = $this->cigarettes();
        $this->sell($this->tindera, [
            ['product_id' => $p->id, 'quantity' => 1, 'is_tingi' => false],
            ['product_id' => $p->id, 'quantity' => 2, 'is_tingi' => true],
        ], 168);
        $this->sell($this->tindera, [['product_id' => $p->id, 'quantity' => 1, 'is_tingi' => true]], 9);
        $sale = Sale::first();

        // the pack size changed after the sale, the same pieces must still come back
        $p->fresh()->update(['pieces_per_pack' => 10]);

        $this->post("/sales/{$sale->id}/void", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post("/sales/{$sale->id}/void", ['reason' => 'wrong item'])->assertSessionHasNoErrors();
        $this->assertSame(59, $p->fresh()->stock_quantity);

        // a second void does not add the stock again
        $this->post("/sales/{$sale->id}/void", ['reason' => 'again'])->assertSessionHasErrors('reason');
        $this->assertSame(59, $p->fresh()->stock_quantity);

        $sale->refresh();
        $this->assertSame('wrong item', $sale->void_reason);
        $this->assertSame($this->tindera->id, (int) $sale->voided_by);

        $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn ($page) => $page
            ->where('all.sales', 1)->where('all.total', 9)->where('all.profit', 2.5)->where('staff.0.sales', 1));
        $this->get('/sales')->assertInertia(fn ($page) => $page
            ->has('sales.data', 2)->where('summary.sales', 1)->where('summary.cash', 9)->where('summary.profit', 2.5));
    }

    public function test_a_tindera_voids_only_her_own_sales_from_today(): void
    {
        $p = $this->noodles();
        $item = [['product_id' => $p->id, 'quantity' => 1]];
        $void = fn () => $this->post('/sales/' . Sale::max('id') . '/void', ['reason' => 'x']);

        $this->sell($this->owner, $item, 14);
        $this->actingAs($this->tindera);
        $void()->assertForbidden();

        $this->sell($this->tindera, $item, 14);
        $this->travel(1)->days();
        $void()->assertForbidden();
        $this->actingAs($this->owner);
        $void()->assertSessionHasNoErrors();

        // turned off by the owner
        config(['tindatrack.tindera_can_void' => false]);
        $this->sell($this->tindera, $item, 14);
        $void()->assertForbidden();
    }

    public function test_a_tindera_sees_only_her_own_sales_from_today_and_no_profit(): void
    {
        $p = $this->noodles();
        $item = [['product_id' => $p->id, 'quantity' => 1]];
        $this->travel(-1)->days();
        $this->sell($this->tindera, $item, 14);
        $this->travelBack();
        $this->sell($this->owner, $item, 14);
        $this->sell($this->tindera, $item, 14);

        $this->get('/sales?from=2000-01-01')->assertInertia(fn ($page) => $page
            ->has('sales.data', 1)->where('sales.data.0.id', Sale::max('id'))
            ->where('sales.data.0.profit', null)->where('summary.profit', null));
        $this->actingAs($this->owner)->get('/sales?from=2000-01-01')->assertInertia(fn ($page) => $page->has('sales.data', 3));
    }

    public function test_today_starts_at_midnight_in_the_philippines(): void
    {
        $p = $this->noodles();
        $this->travelTo(Carbon::parse('2026-12-07 23:30', 'Asia/Manila'));
        $this->sell($this->tindera, [['product_id' => $p->id, 'quantity' => 1]], 14);

        $this->travelTo(Carbon::parse('2026-12-08 00:30', 'Asia/Manila'));
        $this->sell($this->tindera, [['product_id' => $p->id, 'quantity' => 2]], 28);

        $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn ($page) => $page->where('all.total', 28));
    }

    public function test_dashboard_is_per_store_and_for_all_stores(): void
    {
        $a = $this->noodles(); // 10 left, the restock level is 10
        $b = $this->noodles(['store_id' => $this->karinderya->id, 'unit_price' => 60, 'cost_price' => 40, 'stock_quantity' => 6, 'restock_threshold' => 5]);
        $cook = User::factory()->tindera($this->karinderya->id)->create();

        $this->sell($this->tindera, [['product_id' => $a->id, 'quantity' => 1]], 14);
        $this->sell($cook, [['product_id' => $b->id, 'quantity' => 2]], 120, [
            'store_id' => $this->karinderya->id, 'payment_type' => 'utang', 'customer_name' => 'Ben',
        ]);
        $this->post('/utang/' . Utang::first()->id . '/pay', ['amount' => 20]);

        $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn ($page) => $page
            ->where('stores_today.0.total', 14)->where('stores_today.0.profit', 4)
            ->where('stores_today.1.total', 120)->where('stores_today.1.profit', 40)
            ->where('stores_today.1.utang', 120)->where('stores_today.1.utang_paid', 20)
            ->where('all.total', 134)->where('all.profit', 44)
            ->where('lowCount', 2)
            ->has('staff', 2)->where('staff.0.online', true));
    }
}
