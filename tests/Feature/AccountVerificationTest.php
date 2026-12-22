<?php

namespace Tests\Feature;

use App\Models\DeliveryZone;
use App\Models\RoleUpgradeRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_vendor_completion_keeps_optional_identity_private_and_notes_for_review(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $zone = DeliveryZone::create(['name' => 'الشمال']);
        $area = DeliveryZone::create(['name' => 'جباليا', 'parent_id' => $zone->id]);
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('profile.complete'), [
            'account_type' => 'vendor', 'store_name' => 'متجر', 'store_type' => 'bakery',
            'address' => 'شارع السوق', 'zone_id' => $zone->id, 'area_id' => $area->id,
            'notes' => 'ملاحظة', 'identity_document' => UploadedFile::fake()->create('id.pdf', 10, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $record = RoleUpgradeRequest::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('ملاحظة', $record->payload['notes']);
        $this->assertSame('local', $record->identity_document_disk);
        Storage::disk('local')->assertExists($record->identity_document);
        Storage::disk('public')->assertMissing($record->identity_document);
        $this->actingAs($user)->get(route('profile.show'))->assertOk()
            ->assertSee('صورة الهوية أو مستند التحقق')->assertDontSee('ترقية الحساب وطلبات التوثيق');
    }

    public function test_area_must_belong_to_selected_region(): void
    {
        $north = DeliveryZone::create(['name' => 'الشمال']);
        $south = DeliveryZone::create(['name' => 'الجنوب']);
        $area = DeliveryZone::create(['name' => 'رفح', 'parent_id' => $south->id]);
        $this->actingAs(User::factory()->create())->post(route('profile.complete'), [
            'account_type' => 'vendor', 'store_name' => 'متجر', 'store_type' => 'bakery',
            'address' => 'شارع السوق', 'zone_id' => $north->id, 'area_id' => $area->id,
        ])->assertSessionHasErrors('area_id');
    }
}
