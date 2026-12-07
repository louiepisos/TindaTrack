<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// more than one store (the sari-sari store and the karinderya),
// and staff: the owner sees every store, a tindera only hers and logs in with a pin
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('emoji', 10)->default('🏪');
            $table->string('address')->nullable();
            $table->string('color', 20)->default('#e8a236');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // a tindera only has a pin, no email or password
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('password')->nullable()->change();
        });

        // the default role is the one that can do less
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('tindera')->after('email');
            $table->foreignId('store_id')->nullable()->after('role')->constrained('stores')->nullOnDelete();
            $table->string('pin')->nullable()->after('password');
            $table->boolean('is_active')->default(true)->after('pin');
            $table->timestamp('last_seen_at')->nullable();
        });

        // accounts from before this were all owners, but the demo login is public so turn it off
        DB::table('users')->where('email', '!=', 'demo@tindatrack.ph')->update(['role' => 'owner']);
        DB::table('users')->where('email', 'demo@tindatrack.ph')->update(['is_active' => false]);

        // everything that already exists belongs to the first store
        DB::table('stores')->insert([
            'name'       => 'Sari-sari Store',
            'emoji'      => '🏪',
            'color'      => '#e8a236',
            'is_active'  => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // email and password stay nullable, staff without them may exist
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('store_id');
            $table->dropColumn(['role', 'pin', 'is_active', 'last_seen_at']);
        });
        Schema::dropIfExists('stores');
    }
};
