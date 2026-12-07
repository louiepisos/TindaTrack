<?php

namespace Tests;

use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

// two stores, the owner and one tindera in the first store
abstract class StoreTestCase extends TestCase
{
    use RefreshDatabase;

    protected Store $sari;
    protected Store $karinderya;
    protected User $owner;
    protected User $tindera;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sari = Store::firstOrFail(); // made by the migration
        $this->karinderya = Store::create(['name' => 'Karinderya', 'emoji' => '🍲', 'color' => '#5aad7f']);
        $this->owner = User::factory()->create();
        $this->tindera = User::factory()->tindera($this->sari->id)->create(['name' => 'Ana']);
    }

    // 1 pack = 20 sticks, 150 a pack, 9 a stick, a pack costs 130
    protected function cigarettes(array $extra = []): Product
    {
        return Product::create($extra + [
            'store_id' => $this->sari->id, 'name' => 'Cigarettes', 'unit_price' => 150, 'tingi_price' => 9,
            'cost_price' => 130, 'pieces_per_pack' => 20, 'stock_quantity' => 60, 'unit' => 'sticks', 'is_active' => true,
        ]);
    }

    protected function noodles(array $extra = []): Product
    {
        return Product::create($extra + [
            'store_id' => $this->sari->id, 'name' => 'Noodles', 'unit_price' => 14, 'cost_price' => 10,
            'pieces_per_pack' => 1, 'stock_quantity' => 10, 'is_active' => true,
        ]);
    }

    // send a cart the way the POS does
    protected function sell(User $user, array $items, float $total, array $extra = [])
    {
        return $this->actingAs($user)->from('/pos')->post('/sales', $extra + [
            'store_id' => $this->sari->id,
            'items' => $items,
            'total_amount' => $total,
            'payment_type' => 'paid',
            'amount_given' => $total,
        ]);
    }
}
