<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use App\Models\Category;

// CategorySeeder - nag-create sa product categories
// Categories kay ginagamit para mag-organize sa products sa catalog

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        // Define ang list ng categories para sa sari-sari store
        // May name, emoji, color, at description para sa tanan category
        $categories = [
            // Beverages category - drinks like juice, coffee, water
            ['name' => 'Beverages',     'emoji' => '🧃', 'color' => 'blue',   'description' => 'Juice drinks, coffee, softdrinks, and water.'],
            // Snacks - chips, candies, crackers, etc.
            ['name' => 'Snacks',        'emoji' => '🍫', 'color' => 'gold',   'description' => 'Chips, wafers, candies, and crackers.'],
            // Noodles - instant noodles at pancit canton
            ['name' => 'Noodles',       'emoji' => '🍜', 'color' => 'purple', 'description' => 'Instant noodles and pancit canton.'],
            // Dairy - milk, cheese, yogurt
            ['name' => 'Dairy',         'emoji' => '🥛', 'color' => 'green',  'description' => 'Milk, cheese, and dairy products.'],
            // Personal Care - soaps, shampoo, toothpaste
            ['name' => 'Personal Care', 'emoji' => '🧴', 'color' => 'red',    'description' => 'Soaps, shampoos, toothpaste, and hygiene items.'],
            // Canned Goods - canned meat, fish, vegetables
            ['name' => 'Canned Goods',  'emoji' => '🥫', 'color' => 'orange', 'description' => 'Canned meat, fish, fruits, and sauces.'],
            // Condiments - soy sauce, vinegar, cooking oil
            ['name' => 'Condiments',    'emoji' => '🧂', 'color' => 'muted',  'description' => 'Soy sauce, vinegar, cooking oil, and seasonings.'],
            // Household - tissue, detergent, cleaning supplies
            ['name' => 'Household',     'emoji' => '🧻', 'color' => 'blue',   'description' => 'Tissue, detergent, and cleaning supplies.'],
            // Karinderya food
            ['name' => 'Ulam',          'emoji' => '🍲', 'color' => 'green',  'description' => 'Cooked dishes, counted by serving.'],
            ['name' => 'Kanin',         'emoji' => '🍚', 'color' => 'muted',  'description' => 'Rice and extra rice.'],
        ];

        // Loop through each category and mag-create sa database
        foreach ($categories as $cat) {
            Category::updateOrCreate(
                ['slug' => Str::slug($cat['name'])],
                [
                    'name'        => $cat['name'],
                    'emoji'       => $cat['emoji'],
                    'color'       => $cat['color'],
                    'description' => $cat['description'],
                    'is_active'   => true,
                ]
            );
        }
    }
}
