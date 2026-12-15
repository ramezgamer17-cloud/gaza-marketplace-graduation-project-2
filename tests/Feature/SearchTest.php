<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\VendorProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_page_renders_and_returns_matching_products(): void
    {
        $vendorUser = User::factory()->create();
        VendorProfile::create([
            'user_id' => $vendorUser->id,
            'store_name' => 'متجر غزة للخضار',
            'store_type' => 'vegetables',
            'is_active' => true,
        ]);

        Product::create([
            'user_id' => $vendorUser->id,
            'name' => 'خيار بلدي طازج',
            'slug' => 'fresh-cucumber',
            'price' => 4.00,
            'stock' => 10,
            'is_active' => true,
        ]);

        $response = $this->get('/search?q=خيار');

        $response->assertStatus(200);
        $response->assertSee('خيار بلدي طازج');
    }

    public function test_search_suggestions_api_returns_json(): void
    {
        $vendorUser = User::factory()->create();
        VendorProfile::create([
            'user_id' => $vendorUser->id,
            'store_name' => 'شاورما غزة',
            'store_type' => 'restaurant',
            'is_active' => true,
        ]);

        Product::create([
            'user_id' => $vendorUser->id,
            'name' => 'شاورما دجاج مميزة',
            'slug' => 'special-chicken-shawarma',
            'price' => 15.00,
            'stock' => 10,
            'is_active' => true,
        ]);

        $response = $this->getJson('/api/search/suggestions?q=شاورما');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'products' => [
                '*' => ['id', 'name', 'price', 'store', 'thumbnail', 'url']
            ],
            'stores' => [
                '*' => ['id', 'name', 'logo', 'url']
            ]
        ]);
        $response->assertJsonPath('products.0.name', 'شاورما دجاج مميزة');
    }
}
