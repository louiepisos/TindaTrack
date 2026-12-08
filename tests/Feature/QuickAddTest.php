<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Page;
use Tests\StoreTestCase;

// adding products fast, start counting at a delivery, and the buying list
class QuickAddTest extends StoreTestCase
{
    private function quick(array $extra = [])
    {
        return $this->actingAs($this->owner)->from('/pos')
            ->post('/products', $extra + ['quick' => true, 'name' => 'Itlog', 'unit_price' => 9, 'pieces_per_pack' => 1, 'track_stock' => false]);
    }

    public function test_a_name_and_a_price_are_enough_to_sell_it(): void
    {
        $this->quick()->assertSessionHasNoErrors()->assertSessionHas('product')->assertSessionMissing('success');

        $p = Product::first();
        $this->assertSame(session('product'), $p->id);
        $this->assertSame([1, false, null], [$p->quick_code, $p->track_stock, $p->cost_price]);

        $this->sell($this->tindera, [['product_id' => $p->id, 'quantity' => 30]], 270)->assertSessionHasNoErrors();
        $this->assertSame(0, $p->fresh()->stock_quantity);
    }

    public function test_no_cost_yet_adds_no_profit_until_the_cost_is_known(): void
    {
        $this->quick();
        $p = Product::first();
        $profit = fn () => $this->actingAs($this->owner)->get('/dashboard')->viewData('page')['props']['all']['profit'];

        $this->sell($this->tindera, [['product_id' => $p->id, 'quantity' => 2]], 18);
        $this->assertSame('18.0000', Sale::latest('id')->first()->cost_total);
        $this->assertEquals(0, $profit());

        // also when the owner sells it at another price
        $this->sell($this->owner, [['product_id' => $p->id, 'quantity' => 1, 'price' => 8]], 8);
        $this->assertEquals(0, $profit());

        $this->put("/products/{$p->id}", ['name' => 'Itlog', 'unit_price' => 9, 'cost_price' => 7.5, 'pieces_per_pack' => 1])->assertSessionHasNoErrors();
        $this->sell($this->tindera, [['product_id' => $p->id, 'quantity' => 2]], 18);
        $this->assertEquals(3, $profit());

        // free is not the same as not known
        $p->update(['cost_price' => 0]);
        $this->sell($this->tindera, [['product_id' => $p->id, 'quantity' => 1]], 9);
        $this->assertEquals(12, $profit());
    }

    public function test_the_name_of_a_barcode_comes_from_the_other_store_or_the_online_list(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            '*/4800000000001.json*' => Http::response(['product' => ['product_name' => 'bear brand (w) milk', 'brands' => 'Bear Brand,Nestle', 'quantity' => '33 g']]),
            '*/4800000000002.json*' => Http::response(['product' => ['product_name' => 'Choco &amp; Milk <b>60g</b>', 'brands' => 'Rebisco', 'quantity' => '3l']]),
            '*/4800000000003.json*' => Http::response(['status' => 0], 404),
            '*/4800000000004.json*' => Http::response('busy', 503),
            '*/4800000000005.json*' => Http::failedConnection(),
            '*/4800000000006.json*' => Http::sequence()->pushFailedConnection()->push(['product' => ['product_name' => 'Second Try 10g']]),
        ]);
        $this->noodles(['store_id' => $this->karinderya->id, 'name' => 'Coke Mismo', 'barcode' => '4800000000009', 'unit_price' => 20]);
        $find = fn ($code) => $this->actingAs($this->owner)->getJson("/products/name/$code")->assertOk()->json('found');

        $this->assertSame('Bear Brand Milk 33g', $find('4800000000001')['name']);
        $this->assertSame('Rebisco Choco & Milk 60g', $find('4800000000002')['name']);
        $this->assertNull($find('4800000000003'));
        $this->assertNull($find('4800000000004'));
        $this->assertNull($find('4800000000005'));
        $this->assertSame('Second Try 10g', $find('4800000000006')['name']);
        $this->assertEquals(['name' => 'Coke Mismo', 'price' => 20, 'source' => 'store'], $find('4800000000009'));
        $this->assertNull($find('MY-CODE')); // never sent out

        // answers are remembered, a busy server is asked again next time
        $sent = Http::recorded()->count();
        $find('4800000000001');
        $find('4800000000003');
        Http::assertSentCount($sent);
        $find('4800000000004');
        Http::assertSentCount($sent + 1);
    }

    public function test_counting_starts_at_a_delivery(): void
    {
        $p = $this->noodles(['track_stock' => false, 'stock_quantity' => 99, 'low_at' => now(), 'is_available' => false]); // 99 = old number, not true anymore
        $url = "/products/{$p->id}/stock";
        $this->actingAs($this->owner);

        $this->post($url, ['pieces' => 24])->assertSessionHasErrors('left');
        $this->post($url, ['pieces' => 0, 'left' => 0])->assertSessionHasErrors('pieces');
        $this->assertFalse($p->fresh()->track_stock);

        $this->post($url, ['pieces' => 24, 'left' => 3, 'restock_threshold' => 5])->assertSessionHasNoErrors();
        $p->refresh();
        $this->assertSame([27, true, true, null, 5], [$p->stock_quantity, $p->track_stock, $p->is_available, $p->low_at, $p->restock_threshold]);

        // already counted: only what arrived is added, also when an old screen still sends "left"
        $this->post($url, ['pieces' => 10, 'left' => 3, 'restock_threshold' => 1]);
        $this->assertSame([37, 5], [$p->fresh()->stock_quantity, $p->fresh()->restock_threshold]);

        $this->sell($this->tindera, [['product_id' => $p->id, 'quantity' => 2]], 28);
        $this->assertSame(35, $p->fresh()->stock_quantity);
    }

    public function test_voiding_a_sale_from_before_counting_adds_no_stock(): void
    {
        $p = $this->noodles(['track_stock' => false, 'stock_quantity' => 0]);
        $this->sell($this->tindera, [['product_id' => $p->id, 'quantity' => 4]], 56);
        $this->actingAs($this->owner)->post("/products/{$p->id}/stock", ['pieces' => 20, 'left' => 0]);
        $this->post('/sales/' . Sale::first()->id . '/void', ['reason' => 'test'])->assertSessionHasNoErrors();
        $this->assertSame(20, $p->fresh()->stock_quantity);
    }

    public function test_almost_out_puts_it_on_the_buying_list(): void
    {
        $egg = $this->noodles(['name' => 'Itlog', 'track_stock' => false]);
        $many = $this->noodles(['name' => 'Many', 'stock_quantity' => 500]);
        $food = $this->noodles(['name' => 'Food', 'store_id' => $this->karinderya->id, 'track_stock' => false]);
        $list = fn () => collect($this->actingAs($this->owner)->get('/dashboard')->viewData('page')['props']['buyList'])->pluck('name')->all();
        $this->assertSame([], $list());

        $this->actingAs($this->tindera)->post("/products/{$egg->id}/low", ['is_low' => true])->assertSessionHasNoErrors();
        $this->post("/products/{$many->id}/low", ['is_low' => true]);
        $this->post("/products/{$food->id}/low", ['is_low' => true])->assertForbidden();
        $this->assertSame(['Itlog', 'Many'], collect($list())->sort()->values()->all());
        $this->assertSame(['Almost out', 'low'], [$egg->fresh()->stockLabel(), $egg->fresh()->status]);

        // it can still be sold
        $this->sell($this->tindera, [['product_id' => $egg->id, 'quantity' => 1]], 14)->assertSessionHasNoErrors();

        // off the list: tapped again, refilled without counting, or new stock
        $this->post("/products/{$egg->id}/low", ['is_low' => false]);
        $this->assertSame(['Many'], $list());
        $egg->update(['low_at' => now()]);
        $this->post("/products/{$egg->id}/available", ['is_available' => true]);
        $this->post("/products/{$many->id}/stock", ['pieces' => 1]);
        $this->assertSame([], $list());
        $this->assertFalse($egg->fresh()->track_stock);
    }

    public function test_a_tindera_can_not_add_products_or_look_up_names(): void
    {
        Http::preventStrayRequests();
        $this->actingAs($this->tindera)->post('/products', ['quick' => true, 'name' => 'X', 'unit_price' => 1, 'pieces_per_pack' => 1])->assertRedirect('/pos');
        $this->get('/products/name/4800000000001')->assertRedirect('/pos');
        $this->assertSame(0, Product::count());
    }

    public function test_the_dashboard_counts_products_without_a_cost(): void
    {
        $this->quick();
        $this->noodles();
        $this->get('/dashboard')->assertInertia(fn (Page $page) => $page->where('stores_today.0.no_cost', 1)->where('stores_today.1.no_cost', 0));
    }
}
