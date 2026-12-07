<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

// DatabaseSeeder - ang main seeder na nag-call sa tanan nga sub-seeders
// Docker runs this on every start, so it only fills an EMPTY database.
// otherwise each restart would reset stock, prices and passwords

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (User::exists() || Product::withTrashed()->exists()) {
            $this->command?->info('The database already has data, nothing was seeded.');
            return;
        }

        // all or nothing, so a half filled database is never left behind
        DB::transaction(fn () => $this->call([
            UserSeeder::class,       // Create the owner first
            CategorySeeder::class,   // Then categories
            SupplierSeeder::class,   // Then suppliers
            ProductSeeder::class,    // Then products (depends on categories at suppliers)
            KarinderyaSeeder::class, // The second store with a few foods
        ]));
    }
}
