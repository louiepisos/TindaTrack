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
return new class extends Migration
{
    public function up(): void
    {
        $firstStore = DB::table('stores')->orderBy('id')->value('id');

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('store_id')->nullable()->after('id')->constrained('stores')->cascadeOnDelete();
            $table->unsignedInteger('quick_code')->nullable()->after('sku');
            $table->boolean('is_favorite')->default(false)->after('is_active');
            $table->boolean('is_available')->default(true)->after('is_favorite');
            $table->boolean('track_stock')->default(true)->after('is_available');
            $table->string('photo_path')->nullable()->after('emoji');
            $table->string('aliases')->nullable()->after('description');
            $table->string('pack_unit', 30)->default('pack')->after('unit');
            $table->string('scan_as', 10)->default('ask')->after('pack_unit');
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
        foreach (DB::table('products')->orderBy('id')->pluck('id') as $id) {
            DB::table('products')->where('id', $id)->update(['store_id' => $firstStore, 'quick_code' => ++$code]);
        }

        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('store_id')->nullable()->after('id')->constrained('stores')->cascadeOnDelete();
            $table->decimal('cost_total', 12, 2)->nullable()->after('total_amount');
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason')->nullable();
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable()->change();
            $table->string('name')->nullable()->after('product_id');
            $table->integer('base_qty')->nullable()->after('quantity');
            $table->decimal('cost_price', 10, 2)->nullable()->after('unit_price');
        });

        Schema::table('utang', function (Blueprint $table) {
            $table->foreignId('store_id')->nullable()->after('id')->constrained('stores')->cascadeOnDelete();
        });

        Schema::table('utang_items', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable()->change();
            $table->string('name')->nullable()->after('product_id');
        });

        Schema::create('utang_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('utang_id')->constrained('utang')->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamps();
        });

        DB::table('sales')->update(['store_id' => $firstStore]);
        DB::table('utang')->update(['store_id' => $firstStore]);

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

    public function down(): void
    {
        Schema::dropIfExists('utang_payments');
        Schema::table('utang_items', fn (Blueprint $t) => $t->dropColumn('name'));
        Schema::table('utang', fn (Blueprint $t) => $t->dropConstrainedForeignId('store_id'));
        Schema::table('sale_items', fn (Blueprint $t) => $t->dropColumn(['name', 'base_qty', 'cost_price']));
        Schema::table('sales', function (Blueprint $t) {
            $t->dropConstrainedForeignId('store_id');
            $t->dropColumn(['cost_total', 'voided_at', 'void_reason']);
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
