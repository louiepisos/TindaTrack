<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// for adding products fast:
// - the cost can be empty ("not known yet"), 0 would count the whole price as profit
// - low_at = someone marked it "almost out", so it is on the buying list
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('cost_price', 12, 4)->nullable()->default(null)->change();
        });
        Schema::table('products', function (Blueprint $table) {
            $table->timestamp('low_at')->nullable();
        });
    }

    public function down(): void
    {
        DB::table('products')->whereNull('cost_price')->update(['cost_price' => 0]);
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('low_at');
        });
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('cost_price', 12, 4)->default(0)->nullable(false)->change();
        });
    }
};
