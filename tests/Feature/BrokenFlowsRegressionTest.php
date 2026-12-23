<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Jobs\ScanUploadJob;
use App\Models\ReferralCode;
use App\Models\ReferralConversion;
use App\Models\Upload;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Services\ReferralService;
use App\Services\RuntimeSettingsService;
use App\Services\SudoService;
use App\Services\TicketService;
use App\Services\UploadService;
use App\Services\WebhookService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BrokenFlowsRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_ticket_and_referral_domain_events_trigger_outbound_webhooks(): void
    {
        Http::fake([
            'https://hooks.example.test/*' => Http::response(['ok' => true], 200),
        ]);

        $owner = User::factory()->create(['role' => UserRole::User->value]);
        $admin = User::factory()->create(['role' => UserRole::Admin->value]);
        app(RuntimeSettingsService::class)->set('flag_referrals_enabled', true, $admin, 'Enable referrals', sudoConfirmed: true);

        /** @var WebhookService $webhooks */
        $webhooks = app(WebhookService::class);
        $webhooks->createEndpoint($owner, 'https://hooks.example.test/events', [
            'ticket.created',
            'ticket.replied',
            'ticket.closed',
            'referral.qualified',
            'referral.rewarded',
        ]);

        /** @var TicketService $tickets */
        $tickets = app(TicketService::class);
        $ticket = $tickets->create($owner, 'Webhook test', 'Body text');
        $tickets->reply($owner, $ticket, 'Follow-up reply');
        $tickets->close($owner, $ticket);

        $this->assertDatabaseHas('webhook_deliveries', [
            'user_id' => $owner->id,
            'event' => 'ticket.created',
            'status' => 'succeeded',
        ]);
        $this->assertDatabaseHas('webhook_deliveries', [
            'user_id' => $owner->id,
            'event' => 'ticket.replied',
            'status' => 'succeeded',
        ]);
        $this->assertDatabaseHas('webhook_deliveries', [
            'user_id' => $owner->id,
            'event' => 'ticket.closed',
            'status' => 'succeeded',
        ]);

        $referred = User::factory()->create([
            'role' => UserRole::User->value,
            'email_verified_at' => now(),
        ]);
        $code = ReferralCode::query()->create([
            'user_id' => $owner->id,
            'code' => 'HOOKREF1',
        ]);
        $conversion = ReferralConversion::query()->create([
            'referral_code_id' => $code->id,
            'referrer_id' => $owner->id,
            'referred_user_id' => $referred->id,
            'source' => 'link',
            'status' => 'signed_up',
            'attributed_at' => now(),
        ]);

        /** @var ReferralService $referrals */
        $referrals = app(ReferralService::class);
        $referrals->qualifyIfEligible($referred);
        $referrals->review($admin, $conversion->fresh(), 'reward', 'Approved reward');

        $this->assertSame(
            5,
            WebhookDelivery::query()->where('user_id', $owner->id)->where('status', 'succeeded')->count(),
        );
    }

    public function test_pending_upload_scan_transitions_valid_file_to_ready_and_tampered_to_quarantined(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        Storage::disk('local')->put('uploads/test/valid.png', $pngBytes);

        $validUpload = Upload::query()->create([
            'owner_id' => $user->id,
            'purpose' => 'avatar',
            'disk' => 'local',
            'object_key' => 'uploads/test/valid.png',
            'file_name' => 'valid.png',
            'detected_mime' => 'image/png',
            'byte_size' => strlen($pngBytes),
            'sha256' => hash('sha256', $pngBytes),
            'status' => 'pending',
            'expires_at' => now()->addHour(),
        ]);

        app()->call([new ScanUploadJob($validUpload->id), 'handle']);

        $validUpload->refresh();
        $this->assertSame('ready', $validUpload->status);
        $this->assertNotNull($validUpload->scan_completed_at);

        Storage::disk('local')->put('uploads/test/tampered.png', 'not-matching-hash');
        $tamperedUpload = Upload::query()->create([
            'owner_id' => $user->id,
            'purpose' => 'avatar',
            'disk' => 'local',
            'object_key' => 'uploads/test/tampered.png',
            'file_name' => 'tampered.png',
            'detected_mime' => 'image/png',
            'byte_size' => strlen($pngBytes),
            'sha256' => hash('sha256', $pngBytes),
            'status' => 'pending',
            'expires_at' => now()->addHour(),
        ]);

        /** @var UploadService $uploads */
        $uploads = app(UploadService::class);
        $result = $uploads->scanPendingUpload($tamperedUpload);

        $this->assertSame('quarantined', $result->status);
    }

    public function test_oauth_only_user_with_null_password_does_not_throw_type_error_on_login_or_sudo(): void
    {
        $oauthUser = User::factory()->create([
            'password' => null,
            'email_verified_at' => now(),
        ]);

        $this->post('/login', [
            'email' => $oauthUser->email,
            'password' => 'any-password',
        ])->assertSessionHasErrors('email');

        $request = Request::create('/sudo', 'POST');
        $request->setLaravelSession(app('session.store'));

        $this->expectException(ValidationException::class);
        app(SudoService::class)->confirmWithPassword($request, $oauthUser, 'any-password');
    }

    public function test_registered_event_attributes_referral_from_cookie(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin->value]);
        app(RuntimeSettingsService::class)->set('flag_referrals_enabled', true, $admin, 'Enable referrals', sudoConfirmed: true);

        $referrer = User::factory()->create();
        $code = ReferralCode::query()->create([
            'user_id' => $referrer->id,
            'code' => 'OAUTHREF',
        ]);
        $referred = User::factory()->create(['password' => null]);

        $request = Request::create('/oauth/google/callback', 'GET', [], [
            ReferralService::CODE_COOKIE => $code->code,
        ]);
        $this->app->instance('request', $request);

        event(new Registered($referred));

        $this->assertDatabaseHas('referral_conversions', [
            'referrer_id' => $referrer->id,
            'referred_user_id' => $referred->id,
            'status' => 'signed_up',
        ]);
    }
}
