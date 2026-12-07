<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Models\Utang;
use Illuminate\Database\QueryException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\StoreTestCase;

// what a tindera may not reach
class AccessTest extends StoreTestCase
{
    public static function ownerPages(): array
    {
        return [['/dashboard'], ['/products'], ['/stores'], ['/staff'], ['/suppliers']];
    }

    #[DataProvider('ownerPages')]
    public function test_owner_pages(string $page): void
    {
        $this->get($page)->assertRedirect('/login');
        $this->actingAs($this->tindera)->get($page)->assertRedirect('/pos');
        $this->actingAs($this->owner)->get($page)->assertOk();
    }

    public function test_tindera_can_not_change_owner_things(): void
    {
        $product = $this->noodles();
        $form = ['name' => 'X', 'unit_price' => 1, 'cost_price' => 1, 'pieces_per_pack' => 1];
        $this->actingAs($this->tindera);

        $this->post('/products', $form)->assertRedirect('/pos');
        $this->put("/products/{$product->id}", $form)->assertRedirect('/pos');
        $this->post("/products/{$product->id}/stock", ['pieces' => 5])->assertRedirect('/pos');
        $this->delete("/products/{$product->id}")->assertRedirect('/pos');
        $this->post('/staff', ['name' => 'X', 'pin' => '1111', 'is_active' => true])->assertRedirect('/pos');
        $this->put("/staff/{$this->tindera->id}", ['name' => 'X', 'is_active' => true, 'store_id' => $this->karinderya->id])->assertRedirect('/pos');
        $this->put('/account', ['name' => 'X'])->assertRedirect('/pos');
        $this->post("/stores/{$this->karinderya->id}/switch")->assertRedirect('/pos');

        $this->assertSame(1, Product::count());
        $this->assertSame('14.00', $product->fresh()->unit_price);
        $this->assertSame(10, $product->fresh()->stock_quantity);
        $this->assertSame(2, User::count());
        $this->assertSame($this->sari->id, $this->tindera->fresh()->store_id);
    }

    public function test_tindera_can_not_reach_another_store_by_changing_an_id(): void
    {
        $food = $this->noodles(['store_id' => $this->karinderya->id, 'barcode' => '4800000000001', 'photo_path' => 'products/x.jpg']);
        $utang = Utang::create(['store_id' => $this->karinderya->id, 'customer_name' => 'Ben', 'total_amount' => 50]);
        $sale = Sale::create(['store_id' => $this->karinderya->id, 'user_id' => $this->tindera->id, 'total_amount' => 50]);

        $this->actingAs($this->tindera);
        $this->post("/utang/{$utang->id}/pay", ['amount' => 10])->assertForbidden();
        $this->post("/sales/{$sale->id}/void", ['reason' => 'test'])->assertForbidden();
        $this->post("/products/{$food->id}/available", ['is_available' => false])->assertForbidden();
        $this->get("/products/{$food->id}/photo")->assertForbidden();
        $this->getJson('/products/barcode/4800000000001')->assertNotFound();

        // selling the other store's product, or into the other store
        $this->sell($this->tindera, [['product_id' => $food->id, 'quantity' => 1]], 14)->assertSessionHasErrors('cart');
        $this->sell($this->tindera, [['name' => 'load', 'price' => 50, 'quantity' => 1]], 50, ['store_id' => $this->karinderya->id])->assertSessionHasErrors('cart');

        $this->assertSame(1, Sale::count());
        $this->assertSame(10, $food->fresh()->stock_quantity);
        $this->assertNull($sale->fresh()->voided_at);
    }

    public function test_lists_only_show_the_current_store_and_no_costs_for_a_tindera(): void
    {
        $this->noodles();
        $this->noodles(['store_id' => $this->karinderya->id, 'name' => 'Pancit']);
        Utang::create(['store_id' => $this->karinderya->id, 'customer_name' => 'Ben', 'total_amount' => 50, 'status' => 'unpaid']);

        $this->actingAs($this->tindera)->get('/pos')->assertInertia(fn ($page) => $page
            ->component('Pos')->has('products', 1)->where('products.0.name', 'Noodles')
            ->missing('products.0.cost_price')->has('customers', 0)->has('stores', 0));
        $this->get('/utang')->assertInertia(fn ($page) => $page->has('utangs', 0));

        $this->actingAs($this->owner)->post("/stores/{$this->karinderya->id}/switch");
        $this->get('/pos')->assertInertia(fn ($page) => $page
            ->has('products', 1)->where('products.0.name', 'Pancit')->has('products.0.cost_price')->has('customers', 1));
        $this->get('/utang')->assertInertia(fn ($page) => $page->has('utangs', 1));
    }

    public function test_a_tindera_without_an_open_store_sees_a_message_and_can_not_sell(): void
    {
        $this->tindera->update(['store_id' => null]);
        $this->actingAs($this->tindera)->get('/pos')->assertInertia(fn ($page) => $page->component('NoStore'));
        $this->sell($this->tindera, [['name' => 'load', 'price' => 50, 'quantity' => 1]], 50)->assertRedirect('/pos');

        $this->tindera->update(['store_id' => $this->karinderya->id]);
        $this->karinderya->update(['is_active' => false]);
        $this->actingAs($this->tindera->fresh())->get('/utang')->assertInertia(fn ($page) => $page->component('NoStore'));

        $this->assertSame(0, Sale::count());
    }

    public function test_stores_are_deactivated_not_deleted(): void
    {
        $this->noodles();
        $this->actingAs($this->owner);
        $this->delete("/stores/{$this->sari->id}")->assertStatus(405);

        $form = fn ($s) => ['name' => $s->name, 'emoji' => $s->emoji, 'color' => $s->color, 'is_active' => false];
        $this->put("/stores/{$this->sari->id}", $form($this->sari))->assertSessionHasNoErrors();
        $this->put("/stores/{$this->karinderya->id}", $form($this->karinderya))->assertSessionHasErrors('is_active');

        // the database refuses too
        $this->expectException(QueryException::class);
        $this->sari->delete();
    }
}
