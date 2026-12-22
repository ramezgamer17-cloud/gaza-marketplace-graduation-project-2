<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Support\Slug;
use Illuminate\Database\Seeder;

class DefaultCategoriesSeeder extends Seeder
{
    public function run(): void
    {
        $food = $this->category('مواد غذائية', null, 1);
        $this->category('معلبات', $food->id, 1);
        $this->category('مشروبات', $food->id, 2);
        foreach (['مطاعم', 'خضار وفواكه', 'أدوات منزلية'] as $index => $name) {
            $this->category($name, null, $index + 2);
        }
    }

    private function category(string $name, ?int $parent, int $order): Category
    {
        return Category::firstOrCreate(['slug' => Slug::make($name, unique: false)], [
            'name' => $name, 'parent_id' => $parent, 'sort_order' => $order,
        ]);
    }
}
