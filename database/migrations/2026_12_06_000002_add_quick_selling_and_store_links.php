<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// makes the counter faster and links everything to a store:
// - products, sales and utang belong to a store (same product can be in both stores)
// - quick codes (type 12 instead of the name), favorites, photos, search words
// - pack unit name so stock reads "3 packs + 4 sticks", and what a pack barcode scan adds
// - track_stock off for karinderya food like rice; servings count down for ulam
// - sales keep cost and pieces taken, so profit and voids are exact
// - misc items ("load 50") with no product, and utang payment history
// a store with records can not be deleted, only deactivated
return new class extends Migration
{
    public function up(): void
    {
        $firstStore = DB::table('stores')->orderBy('id')->value('id');

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('store_id')->nullable()->after('id')->constrained('stores')->restrictOnDelete();
            $table->unsignedInteger('quick_code')->nullable()->after('sku');
            $table->boolean('is_favorite')->default(false)->after('is_active');
            $table->boolean('is_available')->default(true)->after('is_favorite');
            $table->boolean('track_stock')->default(true)->after('is_available');
            $table->string('photo_path')->nullable()->after('emoji');
            $table->string('aliases')->nullable()->after('description');
            $table->string('pack_unit', 30)->default('pack')->after('unit');
            $table->string('scan_as', 10)->default('ask')->after('pack_unit');
        });

        // 4 decimals: one candy from a 100 peso bag of 110 costs 0.9091
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('cost_price', 12, 4)->default(0)->change();
        });

        // the same barcode / sku / quick code can exist once per store
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['sku']);
            $table->dropUnique(['barcode']);
        });
        Schema::table('products', function (Blueprint $table) {
            $table->unique(['store_id', 'sku']);
            $table->unique(['store_id', 'barcode']);
            $table->unique(['store_id', 'quick_code']);
        });

        $code = 0;
        foreach (DB::table('products')->orderBy('id')->get(['id', 'sku', 'deleted_at']) as $p) {
            DB::table('products')->where('id', $p->id)->update($p->deleted_at
                // deleted products give their codes back
                ? ['store_id' => $firstStore, 'sku' => $p->sku . '-DEL' . $p->id, 'barcode' => null]
                : ['store_id' => $firstStore, 'quick_code' => ++$code]);
        }

        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('store_id')->nullable()->after('id')->constrained('stores')->restrictOnDelete();
            $table->decimal('cost_total', 14, 4)->nullable()->after('total_amount');
            $table->string('client_key', 40)->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason')->nullable();
            $table->index(['store_id', 'created_at']);
            $table->unique(['store_id', 'client_key']);
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable()->change();
            $table->string('name')->nullable()->after('product_id');
            $table->integer('base_qty')->nullable()->after('quantity');
            $table->decimal('cost_price', 12, 4)->nullable()->after('unit_price');
        });

        Schema::table('utang', function (Blueprint $table) {
            $table->foreignId('store_id')->nullable()->after('id')->constrained('stores')->restrictOnDelete();
        });

        Schema::table('utang_items', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable()->change();
            $table->string('name')->nullable()->after('product_id');
        });

        Schema::create('utang_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('utang_id')->constrained('utang')->cascadeOnDelete();
            $table->decimal('amount', 10, 2); // below zero = money given back
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamps();
        });

        DB::table('sales')->update(['store_id' => $firstStore]);
        DB::table('utang')->update(['store_id' => $firstStore]);
        $this->fillOldItems();

        // paid amounts that already exist become one payment each, so the history is complete
        foreach (DB::table('utang')->where('paid_amount', '>', 0)->get() as $u) {
            DB::table('utang_payments')->insert([
                'utang_id'   => $u->id,
                'amount'     => $u->paid_amount,
                'note'       => 'Before payment history',
                'created_at' => $u->updated_at,
                'updated_at' => $u->updated_at,
            ]);
        }
    }

    // old sales get a name, the stock they really took, and today's cost (the old cost was not saved)
    private function fillOldItems(): void
    {
        $products = DB::table('products')->get(['id', 'name', 'cost_price', 'pieces_per_pack'])->keyBy('id');

        $costs = [];
        foreach (DB::table('sale_items')->get() as $i) {
            $p = $products[$i->product_id] ?? null;
            if (!$p) continue;
            $cost = round($i->is_tingi ? $p->cost_price / max(1, $p->pieces_per_pack) : $p->cost_price, 4);
            $costs[$i->sale_id] = ($costs[$i->sale_id] ?? 0) + $cost * $i->quantity;
            DB::table('sale_items')->where('id', $i->id)->update([
                'name' => $p->name, 'base_qty' => $i->quantity, 'cost_price' => $cost,
            ]);
        }
        foreach ($costs as $saleId => $cost) {
            DB::table('sales')->where('id', $saleId)->update(['cost_total' => round($cost, 4)]);
        }
        foreach ($products as $p) {
            DB::table('utang_items')->where('product_id', $p->id)->update(['name' => $p->name]);
        }
    }

    // misc items have no product, so product_id stays nullable
    public function down(): void
    {
        Schema::dropIfExists('utang_payments');
        Schema::table('utang_items', fn (Blueprint $t) => $t->dropColumn('name'));
        Schema::table('utang', fn (Blueprint $t) => $t->dropConstrainedForeignId('store_id'));
        Schema::table('sale_items', fn (Blueprint $t) => $t->dropColumn(['name', 'base_qty', 'cost_price']));
        Schema::table('sales', function (Blueprint $t) {
            $t->dropIndex(['store_id', 'created_at']);
            $t->dropUnique(['store_id', 'client_key']);
        });
        Schema::table('sales', function (Blueprint $t) {
            $t->dropConstrainedForeignId('store_id');
            $t->dropConstrainedForeignId('voided_by');
            $t->dropColumn(['cost_total', 'client_key', 'voided_at', 'void_reason']);
        });
        Schema::table('products', function (Blueprint $t) {
            $t->dropUnique(['store_id', 'sku']);
            $t->dropUnique(['store_id', 'barcode']);
            $t->dropUnique(['store_id', 'quick_code']);
        });
        Schema::table('products', function (Blueprint $t) {
            $t->dropConstrainedForeignId('store_id');
            $t->dropColumn(['quick_code', 'is_favorite', 'is_available', 'track_stock', 'photo_path', 'aliases', 'pack_unit', 'scan_as']);
            $t->unique('sku');
            $t->unique('barcode');
        });
    }
};
