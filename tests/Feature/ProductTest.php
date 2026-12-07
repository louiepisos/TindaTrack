<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\StoreTestCase;

class ProductTest extends StoreTestCase
{
    private function form(array $extra = []): array
    {
        return $extra + ['name' => 'Candy', 'unit_price' => 1, 'cost_price' => 0.9091, 'pieces_per_pack' => 1, 'stock_quantity' => 10];
    }

    public function test_a_new_product_gets_the_store_a_sku_and_the_next_quick_code(): void
    {
        $this->noodles();
        $this->actingAs($this->owner)->post('/products', $this->form(['tingi_price' => 5]))->assertSessionHasNoErrors();

        $p = Product::latest('id')->first();
        $this->assertSame($this->sari->id, $p->store_id);
        $this->assertSame(2, $p->quick_code);
        $this->assertStringStartsWith('PRD-', $p->sku);
        $this->assertSame('0.9091', $p->cost_price);
        $this->assertNull($p->tingi_price); // one item per pack = no tingi
    }

    public function test_codes_are_unique_per_store_only(): void
    {
        $codes = ['sku' => 'A1', 'barcode' => '4800000000001', 'quick_code' => 7];
        $this->actingAs($this->owner)->post('/products', $this->form($codes))->assertSessionHasNoErrors();
        $this->post('/products', $this->form($codes))->assertSessionHasErrors(['sku', 'barcode', 'quick_code']);

        $this->post("/stores/{$this->karinderya->id}/switch");
        $this->post('/products', $this->form($codes));
        $this->assertSame(1, Product::where('store_id', $this->karinderya->id)->count());
    }

    public function test_a_barcode_is_found_in_barcode_and_in_the_sku_of_old_products(): void
    {
        $new = $this->noodles(['barcode' => '4800000000001']);
        $old = $this->noodles(['sku' => '4800000000002']);
        $usa = $this->noodles(['barcode' => '012345678905']);

        $this->actingAs($this->tindera);
        $this->getJson('/products/barcode/4800000000001')->assertJsonPath('product.id', $new->id)->assertJsonMissingPath('product.cost_price');
        $this->getJson('/products/barcode/4800000000002')->assertJsonPath('product.id', $old->id);
        $this->getJson('/products/barcode/0012345678905')->assertJsonPath('product.id', $usa->id);
        $this->getJson('/products/barcode/999')->assertNotFound();

        // the same barcode can not be used again, also not when the other one is in sku
        $this->actingAs($this->owner)->post('/products', $this->form(['barcode' => '4800000000002']))->assertSessionHasErrors('barcode');
    }

    public function test_a_deleted_product_gives_its_codes_back(): void
    {
        $p = $this->noodles(['sku' => 'A1', 'barcode' => '4800000000001']);
        $this->actingAs($this->owner)->delete("/products/{$p->id}");
        $this->post('/products', $this->form(['sku' => 'A1', 'barcode' => '4800000000001', 'quick_code' => 1]))->assertSessionHasNoErrors();
        $this->assertSame(1, Product::count());
    }

    public function test_saving_the_form_keeps_what_was_sold_while_it_was_open(): void
    {
        $p = $this->noodles(); // 10 when the form was opened
        $this->sell($this->tindera, [['product_id' => $p->id, 'quantity' => 3]], 42);

        $this->actingAs($this->owner)->put("/products/{$p->id}", $this->form(['stock_quantity' => 10, 'stock_was' => 10]));
        $this->assertSame(7, $p->fresh()->stock_quantity);
        $this->put("/products/{$p->id}", $this->form(['stock_quantity' => 12, 'stock_was' => 7]));
        $this->assertSame(12, $p->fresh()->stock_quantity);

        $this->post("/products/{$p->id}/stock", ['pieces' => 5]);
        $this->assertSame(17, $p->fresh()->stock_quantity);
    }

    public function test_photo_upload(): void
    {
        Storage::fake('local');
        $this->actingAs($this->owner)->post('/products', $this->form(['photo' => UploadedFile::fake()->image('candy.jpg', 50, 50)]))->assertSessionHasNoErrors();
        $p = Product::first();
        Storage::disk('local')->assertExists($p->photo_path);
        $this->actingAs($this->tindera)->get($p->photo_url)->assertOk()->assertHeader('content-type', 'image/jpeg');

        $this->actingAs($this->owner)->put("/products/{$p->id}", $this->form(['remove_photo' => true]));
        Storage::disk('local')->assertMissing($p->photo_path);
        $this->get("/products/{$p->id}/photo")->assertNotFound();

        $this->post('/products', $this->form(['photo' => UploadedFile::fake()->create('x.svg', 1, 'image/svg+xml')]))->assertSessionHasErrors('photo');
    }

    public function test_seeding_again_changes_nothing(): void
    {
        User::query()->delete();
        $this->karinderya->delete();
        $this->seed(DatabaseSeeder::class);
        $this->assertSame(1, User::where('role', 'owner')->count());

        $p = Product::first();
        $p->update(['stock_quantity' => 1, 'unit_price' => 99]);
        $count = Product::count();
        $hash = User::first()->password;

        $this->seed(DatabaseSeeder::class);
        $this->assertSame([1, '99.00'], [$p->fresh()->stock_quantity, $p->fresh()->unit_price]);
        $this->assertSame($count, Product::count());
        $this->assertSame($hash, User::first()->password);
    }
}
