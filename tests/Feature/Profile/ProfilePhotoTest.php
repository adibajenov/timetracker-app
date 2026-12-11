<?php

namespace Tests\Feature\Profile;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfilePhotoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(User::PROFILE_PHOTO_DISK);
    }

    /**
     * A tiny real PNG, so the tests do not need the GD extension.
     */
    private function pngUpload(string $name): File
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');

        return UploadedFile::fake()->createWithContent($name, $png);
    }

    public function test_a_picture_can_be_uploaded()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('profile.photo.store'), ['photo' => $this->pngUpload('me.png')])
            ->assertSessionHasNoErrors();

        $user->refresh();

        $this->assertNotNull($user->profile_photo_path);
        $this->assertNotNull($user->profile_photo_url);
        Storage::disk(User::PROFILE_PHOTO_DISK)->assertExists($user->profile_photo_path);
    }

    public function test_replacing_the_picture_removes_the_old_file()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->post(route('profile.photo.store'), ['photo' => $this->pngUpload('one.png')]);
        $first = $user->refresh()->profile_photo_path;

        $this->post(route('profile.photo.store'), ['photo' => $this->pngUpload('two.png')]);
        $second = $user->refresh()->profile_photo_path;

        $this->assertNotSame($first, $second);
        Storage::disk(User::PROFILE_PHOTO_DISK)->assertMissing($first);
        Storage::disk(User::PROFILE_PHOTO_DISK)->assertExists($second);
    }

    public function test_the_picture_can_be_removed()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->post(route('profile.photo.store'), ['photo' => $this->pngUpload('me.png')]);
        $path = $user->refresh()->profile_photo_path;

        $this->delete(route('profile.photo.destroy'))->assertSessionHasNoErrors();

        $this->assertNull($user->refresh()->profile_photo_path);
        $this->assertNull($user->profile_photo_url);
        Storage::disk(User::PROFILE_PHOTO_DISK)->assertMissing($path);
    }

    public function test_only_jpg_png_and_webp_images_are_accepted()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->post(route('profile.photo.store'), ['photo' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('photo');

        $this->post(route('profile.photo.store'), ['photo' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml')])
            ->assertSessionHasErrors('photo');

        $this->assertNull($user->refresh()->profile_photo_path);
    }

    public function test_pictures_larger_than_2_mb_are_rejected()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->post(route('profile.photo.store'), ['photo' => $this->pngUpload('big.png')->size(2049)])
            ->assertSessionHasErrors('photo');

        $this->assertNull($user->refresh()->profile_photo_path);
    }

    public function test_guests_cannot_upload_a_picture()
    {
        $this->post(route('profile.photo.store'), ['photo' => $this->pngUpload('me.png')])
            ->assertRedirect(route('login'));
    }
}
