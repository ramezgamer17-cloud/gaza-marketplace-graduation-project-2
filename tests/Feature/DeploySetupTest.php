<?php

namespace Tests\Feature;

use App\Models\DeliveryZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
