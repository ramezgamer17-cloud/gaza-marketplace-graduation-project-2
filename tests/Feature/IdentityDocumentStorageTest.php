<?php

namespace Tests\Feature;

use App\Models\RoleUpgradeRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class IdentityDocumentStorageTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_documents_are_private_and_only_admins_can_download(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('profile.role-requests.store'), [
            'requested_role' => 'delivery',
            'identity_document' => UploadedFile::fake()->create('identity.pdf', 10, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $record = RoleUpgradeRequest::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('local', $record->identity_document_disk);
        Storage::disk('local')->assertExists($record->identity_document);
        Storage::disk('public')->assertMissing($record->identity_document);
        $url = route('admin.role-requests.document', $record);
        $this->get($url)->assertForbidden();
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('admin', 'web'));
        $this->actingAs($admin)->get($url)->assertOk();
    }

    public function test_legacy_documents_are_copied_and_verified_before_removal(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $path = 'verification-docs/legacy.pdf';
        Storage::disk('public')->put($path, 'private test document');
        $record = RoleUpgradeRequest::create([
            'user_id' => User::factory()->create()->id,
            'requested_role' => 'delivery',
            'identity_document' => $path,
        ]);
        $this->artisan('media:secure-documents')->assertSuccessful();
        Storage::disk('public')->assertExists($path);
        $this->artisan('media:secure-documents', ['--apply' => true])->assertSuccessful();
        $this->assertSame('local', $record->refresh()->identity_document_disk);
        $this->assertSame('private test document', Storage::disk('local')->get($path));
        Storage::disk('public')->assertMissing($path);
    }
}
