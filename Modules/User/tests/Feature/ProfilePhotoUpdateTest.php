<?php

namespace Modules\User\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\User\Models\Role;
use Modules\User\Models\User;
use Tests\TestCase;

class ProfilePhotoUpdateTest extends TestCase
{
    use RefreshDatabase;

    private const PNG_1X1 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    public function test_authenticated_user_can_upload_and_remove_profile_photo(): void
    {
        $disk = (string) config('filesystems.default');
        Storage::fake($disk);

        $user = User::factory()->create([
            'username' => 'profile_owner',
            'is_active' => true,
        ]);
        $user->assignRole(Role::query()->create([
            'name' => 'super_admin',
            'display_name' => 'Admin',
            'guard_name' => 'api',
        ]));

        Sanctum::actingAs($user);

        $file = UploadedFile::fake()->createWithContent('avatar.png', base64_decode(self::PNG_1X1));

        $uploadResponse = $this->post('/api/v1/accounts/profile/update', [
            '_method' => 'PUT',
            'name' => $user->name,
            'email' => $user->email,
            'username' => $user->username,
            'profile_photo' => $file,
        ], ['Accept' => 'application/json']);

        $uploadResponse->assertOk();
        $user->refresh();

        $storedPath = $user->profile_photo_path['path'] ?? null;
        $this->assertNotNull($storedPath);
        Storage::disk($disk)->assertExists($storedPath);
        $this->assertStringContainsString($storedPath, (string) $uploadResponse->json('body.user.profile_photo_url'));

        $removeResponse = $this->post('/api/v1/accounts/profile/update', [
            '_method' => 'PUT',
            'name' => $user->name,
            'email' => $user->email,
            'username' => $user->username,
            'remove_profile_photo' => '1',
        ], ['Accept' => 'application/json']);

        $removeResponse->assertOk();
        $this->assertStringStartsWith(
            'https://ui-avatars.com/api/',
            (string) $removeResponse->json('body.user.profile_photo_url')
        );

        $user->refresh();
        $this->assertNull($user->profile_photo_path);
        Storage::disk($disk)->assertMissing($storedPath);
    }
}
