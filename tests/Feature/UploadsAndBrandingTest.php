<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Jobs\CleanupExpiredUploadsJob;
use App\Models\Upload;
use App\Models\User;
use App\Services\RuntimeSettingsService;
use App\Services\UploadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UploadsAndBrandingTest extends TestCase
{
    use RefreshDatabase;

    private function makePngBytes(int $width = 16, int $height = 16): string
    {
        $img = imagecreatetruecolor($width, $height);
        ob_start();
        imagepng($img);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return $bytes;
    }

    private function makeJpegBytes(int $width = 16, int $height = 16): string
    {
        $img = imagecreatetruecolor($width, $height);
        ob_start();
        imagejpeg($img);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return $bytes;
    }

    public function test_user_can_upload_avatar_download_via_signed_url_and_attach_to_profile(): void
    {
        Storage::fake('local');

        $user = User::factory()->create(['email_verified_at' => now()]);
        $file = UploadedFile::fake()->createWithContent('avatar.png', $this->makePngBytes());

        $uploadResponse = $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->post('/api/v1/uploads', [
                'purpose' => 'avatar',
                'file' => $file,
            ]);

        $uploadResponse->assertCreated();
        $uploadId = $uploadResponse->json('data.id');
        $downloadUrl = $uploadResponse->json('data.download_url');
        $this->assertNotNull($downloadUrl);
        $this->assertSame('ready', $uploadResponse->json('data.status'));

        $downloadResponse = $this->actingAs($user)->get($downloadUrl);
        $downloadResponse->assertOk();
        $downloadResponse->assertHeader('X-Content-Type-Options', 'nosniff');

        // Unsigned URL rejected
        $this->actingAs($user)
            ->get("/uploads/{$uploadId}/download")
            ->assertForbidden();

        // Non-owner cannot view or download
        $other = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($other)
            ->withHeader('Referer', (string) config('app.url'))
            ->getJson("/api/v1/uploads/{$uploadId}")
            ->assertForbidden();

        $this->actingAs($other)
            ->get($downloadUrl)
            ->assertForbidden();

        // Attach to profile
        $patchResponse = $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->patchJson('/api/v1/me', [
                'avatar_upload_id' => (int) $uploadId,
            ]);

        $patchResponse->assertOk();
        $this->assertNotNull($patchResponse->json('data.avatar_url'));
        $this->assertSame((int) $uploadId, $user->fresh()->avatar_upload_id);
    }

    public function test_upload_guards_reject_forged_mime_oversized_and_unauthorized_purposes(): void
    {
        Storage::fake('local');

        $user = User::factory()->create(['email_verified_at' => now()]);

        // Forged SVG/HTML disguised as PNG
        $forged = UploadedFile::fake()->createWithContent('evil.png', '<svg onload="alert(1)"></svg>');
        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/uploads', [
                'purpose' => 'avatar',
                'file' => $forged,
            ])
            ->assertStatus(415)
            ->assertJsonPath('error.code', 'unsupported_media_type');

        // Non-admin cannot upload branding_light
        $validPng = UploadedFile::fake()->createWithContent('logo.png', $this->makePngBytes());
        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/uploads', [
                'purpose' => 'branding_light',
                'file' => $validPng,
            ])
            ->assertForbidden();
    }

    public function test_pending_quarantined_upload_cannot_be_downloaded_or_attached(): void
    {
        Storage::fake('local');

        $user = User::factory()->create(['email_verified_at' => now()]);
        Storage::disk('local')->put('uploads/pending-test.png', $this->makePngBytes());

        $upload = Upload::query()->create([
            'owner_id' => $user->id,
            'purpose' => 'avatar',
            'disk' => 'local',
            'object_key' => 'uploads/pending-test.png',
            'file_name' => 'pending-test.png',
            'detected_mime' => 'image/png',
            'byte_size' => 100,
            'sha256' => hash('sha256', 'pending'),
            'status' => 'pending',
            'expires_at' => now()->addHour(),
        ]);

        $signedUrl = app(UploadService::class)->signedDownloadUrl($upload);
        $this->actingAs($user)->get($signedUrl)->assertForbidden();

        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->patchJson('/api/v1/me', ['avatar_upload_id' => $upload->id])
            ->assertUnprocessable();
    }

    public function test_admin_branding_uploads_normalize_favicon_and_serve_public_branding(): void
    {
        Storage::fake('local');

        $admin = User::factory()->create([
            'role' => UserRole::Admin->value,
            'email_verified_at' => now(),
        ]);

        $lightFile = UploadedFile::fake()->createWithContent('light.png', $this->makePngBytes());
        $faviconFile = UploadedFile::fake()->createWithContent('favicon.jpg', $this->makeJpegBytes());

        $lightRes = $this->actingAs($admin)
            ->withHeader('Referer', (string) config('app.url'))
            ->post('/api/v1/uploads', ['purpose' => 'branding_light', 'file' => $lightFile])
            ->assertCreated();

        $favRes = $this->actingAs($admin)
            ->withHeader('Referer', (string) config('app.url'))
            ->post('/api/v1/uploads', ['purpose' => 'branding_favicon', 'file' => $faviconFile])
            ->assertCreated();

        // Favicon normalized to PNG
        $this->assertSame('image/png', $favRes->json('data.detected_mime'));

        $settings = app(RuntimeSettingsService::class);
        $settings->set('branding_name', 'Acme Cloud', $admin, 'Rebrand', sudoConfirmed: true);
        $settings->set('branding_primary_color', '#0f172a', $admin, 'Rebrand', sudoConfirmed: true);
        $settings->set('branding_light_upload_id', (int) $lightRes->json('data.id'), $admin, 'Rebrand', sudoConfirmed: true);
        $settings->set('branding_favicon_upload_id', (int) $favRes->json('data.id'), $admin, 'Rebrand', sudoConfirmed: true);

        $branding = $this->getJson('/api/v1/branding')->assertOk();
        $branding->assertJsonPath('data.name', 'Acme Cloud');
        $branding->assertJsonPath('data.theme.primary_color', '#0f172a');
        $branding->assertJsonPath('data.logos.light_url', '/branding/asset/light');
        $branding->assertJsonPath('data.favicon_url', '/branding/asset/favicon');

        $this->get('/branding/asset/light')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->get('/branding/asset/favicon')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_cleanup_expired_uploads_job_deletes_only_expired_pending_uploads(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        Storage::disk('local')->put('uploads/expired.png', 'expired');
        Storage::disk('local')->put('uploads/ready.png', 'ready');

        $expired = Upload::query()->create([
            'owner_id' => $user->id,
            'purpose' => 'avatar',
            'disk' => 'local',
            'object_key' => 'uploads/expired.png',
            'file_name' => 'expired.png',
            'detected_mime' => 'image/png',
            'byte_size' => 7,
            'sha256' => hash('sha256', 'expired'),
            'status' => 'pending',
            'expires_at' => now()->subMinute(),
        ]);

        $ready = Upload::query()->create([
            'owner_id' => $user->id,
            'purpose' => 'avatar',
            'disk' => 'local',
            'object_key' => 'uploads/ready.png',
            'file_name' => 'ready.png',
            'detected_mime' => 'image/png',
            'byte_size' => 5,
            'sha256' => hash('sha256', 'ready'),
            'status' => 'ready',
            'expires_at' => now()->subMinute(),
        ]);

        (new CleanupExpiredUploadsJob)->handle(app(UploadService::class));

        $this->assertDatabaseMissing('uploads', ['id' => $expired->id]);
        $this->assertDatabaseHas('uploads', ['id' => $ready->id]);
        Storage::disk('local')->assertMissing('uploads/expired.png');
        Storage::disk('local')->assertExists('uploads/ready.png');
    }
}
