<?php

namespace Tests\Feature;

use App\Models\DeliveryZone;
use App\Models\DeliveryRate;
use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DeploySetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_deploy_initializes_regions_and_areas_without_overwriting_existing_data(): void
    {
        $this->artisan('app:deploy-setup')->assertSuccessful();

        $this->assertSame(['الشمال', 'الوسطى', 'الجنوب'], DeliveryZone::regions()->pluck('name')->all());
        $north = DeliveryZone::where('name', 'الشمال')->firstOrFail();
        $this->assertTrue($north->children()->where('name', 'جباليا')->exists());
        $north->update(['sort_order' => 9]);
        $count = DeliveryZone::count();

        $this->artisan('app:deploy-setup')->assertSuccessful();

        $this->assertSame($count, DeliveryZone::count());
        $this->assertSame(9, $north->fresh()->sort_order);
    }

    public function test_deploy_initializes_only_reference_data_and_preserves_custom_rates(): void
    {
        $this->artisan('app:deploy-setup')->assertSuccessful();
        $this->assertSame(5, Role::where('guard_name', 'web')->count());
        $this->assertSame(6, Category::count());
        $this->assertSame(9, DeliveryRate::count());
        $this->assertDatabaseCount('users', 0);
        $rate = DeliveryRate::firstOrFail();
        $rate->update(['fee' => 42]);
        $this->artisan('app:deploy-setup')->assertSuccessful();
        $this->assertSame(42.0, (float) $rate->fresh()->fee);
        $this->assertSame(6, Category::count());
    }
}
