<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use Illuminate\Database\Seeder;

// KarinderyaSeeder - the second store with sample foods
// rice is not counted (only a sold-out switch), ulam counts down by servings

class KarinderyaSeeder extends Seeder
{
    public function run(): void
    {
        $store = Store::create(['name' => 'Karinderya', 'emoji' => '🍲', 'color' => '#5aad7f', 'is_active' => true]);
        $cat = fn ($name) => Category::where('name', $name)->value('id');

        $foods = [
            ['name' => 'Kanin',         'emoji' => '🍚', 'category_id' => $cat('Kanin'), 'unit' => 'cup',     'unit_price' => 15, 'cost_price' => 8,  'track_stock' => false, 'is_favorite' => true, 'aliases' => 'rice'],
            ['name' => 'Adobong Manok', 'emoji' => '🍗', 'category_id' => $cat('Ulam'),  'unit' => 'serving', 'unit_price' => 60, 'cost_price' => 38, 'stock_quantity' => 20, 'restock_threshold' => 5, 'aliases' => 'adobo chicken'],
            ['name' => 'Sinigang',      'emoji' => '🍲', 'category_id' => $cat('Ulam'),  'unit' => 'serving', 'unit_price' => 65, 'cost_price' => 42, 'stock_quantity' => 15, 'restock_threshold' => 5, 'aliases' => 'sabaw baboy'],
        ];

        foreach ($foods as $food) {
            Product::create($food + ['store_id' => $store->id, 'is_active' => true]);
        }
    }
}
