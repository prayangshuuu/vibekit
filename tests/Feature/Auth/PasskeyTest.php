<?php

namespace Tests\Feature\Auth;

use App\Models\Passkey;
use App\Models\User;
use App\Services\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class PasskeyTest extends TestCase
{
    use RefreshDatabase;

    public function test_passkey_registration_authentication_mfa_continuation_and_replay_rejection(): void
    {
        $user = User::factory()->create();
        $authenticator = $this->createVirtualAuthenticator();

        // Begin registration (requires sudo)
        $this->actingAs($user)
            ->withSession(['sudo_at' => now()->toIso8601String()])
            ->postJson('/security/passkeys/options')
            ->assertOk();

        $optionsRes = $this->actingAs($user)
            ->withSession(['sudo_at' => now()->toIso8601String()])
            ->postJson('/security/passkeys/options')
            ->assertOk()
            ->json('data');

        $challengeId = (string) $optionsRes['challenge_id'];
        $challengeB64 = (string) $optionsRes['options']['challenge'];
        $origin = (string) config('vibekit.webauthn.origins.0');
        $rpId = (string) config('vibekit.webauthn.rp_id');

        $attestationJson = $this->buildAttestationCredential($authenticator, $challengeB64, $origin, $rpId);

        $this->actingAs($user)
            ->withSession(['sudo_at' => now()->toIso8601String()])
            ->postJson('/security/passkeys', [
                'challenge_id' => $challengeId,
                'name' => 'MacBook Touch ID',
                'credential' => $attestationJson,
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'MacBook Touch ID');

        $passkey = Passkey::query()->where('user_id', $user->id)->first();
        $this->assertNotNull($passkey);
        $this->assertNotNull($user->fresh()->webauthn_user_handle);

        // The browser is told about existing passkeys, so a device cannot be registered twice
        $this->actingAs($user)
            ->withSession(['sudo_at' => now()->toIso8601String()])
            ->postJson('/security/passkeys/options')
            ->assertJsonPath('data.options.excludeCredentials.0.id', $passkey->credential_id);

        // Replay of registration challenge fails
        $this->actingAs($user)
            ->withSession(['sudo_at' => now()->toIso8601String()])
            ->postJson('/security/passkeys', [
                'challenge_id' => $challengeId,
                'name' => 'Replay Key',
                'credential' => $attestationJson,
            ])
            ->assertStatus(422);

        // Sign out and test passkey authentication
        $this->post('/logout');
        $authOptions = $this->postJson('/login/passkey/options')->assertOk()->json('data');
        $authChallengeId = (string) $authOptions['challenge_id'];
        $authChallengeB64 = (string) $authOptions['options']['challenge'];

        // Invalid origin rejected
        $badOriginAssertion = $this->buildAssertionCredential(
            $authenticator,
            $authChallengeB64,
            'https://evil.example',
            $rpId,
            (string) $user->fresh()->webauthn_user_handle,
            1,
        );
        $this->post('/login/passkey/verify', [
            'challenge_id' => $authChallengeId,
            'credential' => $badOriginAssertion,
        ])->assertSessionHasErrors(['credential']);
        $this->assertGuest();

        // Valid origin succeeds (new challenge because previous was consumed)
        $authOptions2 = $this->postJson('/login/passkey/options')->assertOk()->json('data');
        $goodAssertion = $this->buildAssertionCredential(
            $authenticator,
            (string) $authOptions2['options']['challenge'],
            $origin,
            $rpId,
            (string) $user->fresh()->webauthn_user_handle,
            1,
        );

        $this->post('/login/passkey/verify', [
            'challenge_id' => $authOptions2['challenge_id'],
            'credential' => $goodAssertion,
        ])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);

        // Enroll TOTP -> passkey login preserves MFA continuation
        $totp = app(TotpService::class);
        $enrollment = $totp->beginEnrollment($user);
        $totp->confirmEnrollment($user, (new Google2FA)->getCurrentOtp($enrollment['secret']));

        $this->post('/logout');
        $authOptions3 = $this->postJson('/login/passkey/options')->assertOk()->json('data');
        $mfaAssertion = $this->buildAssertionCredential(
            $authenticator,
            (string) $authOptions3['options']['challenge'],
            $origin,
            $rpId,
            (string) $user->fresh()->webauthn_user_handle,
            2,
        );

        $this->post('/login/passkey/verify', [
            'challenge_id' => $authOptions3['challenge_id'],
            'credential' => $mfaAssertion,
        ])->assertRedirect('/two-factor-challenge');
        $this->assertGuest();
    }

    public function test_passkey_management_and_last_primary_credential_protection(): void
    {
        $user = User::factory()->create(['password' => null]);
        $authenticator = $this->createVirtualAuthenticator();
        $origin = (string) config('vibekit.webauthn.origins.0');
        $rpId = (string) config('vibekit.webauthn.rp_id');

        $options = $this->actingAs($user)
            ->withSession(['sudo_at' => now()->toIso8601String()])
            ->postJson('/security/passkeys/options')
            ->assertOk()
            ->json('data');

        $attestation = $this->buildAttestationCredential($authenticator, (string) $options['options']['challenge'], $origin, $rpId);

        $created = $this->actingAs($user)
            ->withSession(['sudo_at' => now()->toIso8601String()])
            ->postJson('/security/passkeys', [
                'challenge_id' => $options['challenge_id'],
                'name' => 'Only Key',
                'credential' => $attestation,
            ])
            ->assertCreated()
            ->json('data');

        $passkeyId = $created['id'];

        // Rename via v1 API (stateful first-party SPA request)
        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->withSession(['sudo_at' => now()->toIso8601String()])
            ->patchJson("/api/v1/me/passkeys/{$passkeyId}", ['name' => 'Renamed Key'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed Key');

        // Cannot revoke last usable primary credential when password is empty
        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->withSession(['sudo_at' => now()->toIso8601String()])
            ->deleteJson("/api/v1/me/passkeys/{$passkeyId}")
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'state_conflict');

        // Passkey works as sudo primary factor
        $sudoOpts = $this->actingAs($user)->postJson('/sudo/passkey/options')->assertOk()->json('data');
        $sudoAssertion = $this->buildAssertionCredential(
            $authenticator,
            (string) $sudoOpts['options']['challenge'],
            $origin,
            $rpId,
            (string) $user->fresh()->webauthn_user_handle,
            1,
        );

        $this->actingAs($user)
            ->post('/sudo/passkey/verify', [
                'challenge_id' => $sudoOpts['challenge_id'],
                'credential' => $sudoAssertion,
            ])
            ->assertRedirect('/dashboard');
    }

    /**
     * @return array{privateKey: \OpenSSLAsymmetricKey, credentialId: string, x: string, y: string}
     */
    private function createVirtualAuthenticator(): array
    {
        $privateKey = openssl_pkey_new([
            'curve_name' => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ]);
        $details = openssl_pkey_get_details($privateKey);

        return [
            'privateKey' => $privateKey,
            'credentialId' => random_bytes(32),
            'x' => str_pad((string) $details['ec']['x'], 32, "\x00", STR_PAD_LEFT),
            'y' => str_pad((string) $details['ec']['y'], 32, "\x00", STR_PAD_LEFT),
        ];
    }

    /**
     * @param  array{privateKey: \OpenSSLAsymmetricKey, credentialId: string, x: string, y: string}  $auth
     */
    private function buildAttestationCredential(array $auth, string $challengeB64, string $origin, string $rpId): string
    {
        $clientDataJson = json_encode([
            'type' => 'webauthn.create',
            'challenge' => $challengeB64,
            'origin' => $origin,
            'crossOrigin' => false,
        ], JSON_THROW_ON_ERROR);

        // COSE EC2 ES256 key map: {1: 2, 3: -7, -1: 1, -2: x, -3: y}
        $coseKey = "\xA5\x01\x02\x03\x26\x20\x01\x21\x58\x20".$auth['x']."\x22\x58\x20".$auth['y'];

        $rpIdHash = hash('sha256', $rpId, true);
        $flags = chr(0x01 | 0x04 | 0x40); // UP | UV | AT
        $signCount = pack('N', 0);
        $aaguid = str_repeat("\x00", 16);
        $credLen = pack('n', strlen($auth['credentialId']));

        $authData = $rpIdHash.$flags.$signCount.$aaguid.$credLen.$auth['credentialId'].$coseKey;

        // CBOR map: {"fmt": "none", "attStmt": {}, "authData": bstr}
        $authDataLen = strlen($authData);
        $bstrHeader = $authDataLen < 256 ? "\x58".chr($authDataLen) : "\x59".pack('n', $authDataLen);
        $attestationObject = "\xA3\x63fmt\x64none\x67attStmt\xA0\x68authData".$bstrHeader.$authData;

        $credIdB64 = $this->b64u($auth['credentialId']);

        return json_encode([
            'id' => $credIdB64,
            'rawId' => $credIdB64,
            'type' => 'public-key',
            'response' => [
                'clientDataJSON' => $this->b64u($clientDataJson),
                'attestationObject' => $this->b64u($attestationObject),
                'transports' => ['internal'],
            ],
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array{privateKey: \OpenSSLAsymmetricKey, credentialId: string, x: string, y: string}  $auth
     */
    private function buildAssertionCredential(
        array $auth,
        string $challengeB64,
        string $origin,
        string $rpId,
        string $userHandleB64,
        int $counter,
    ): string {
        $clientDataJson = json_encode([
            'type' => 'webauthn.get',
            'challenge' => $challengeB64,
            'origin' => $origin,
            'crossOrigin' => false,
        ], JSON_THROW_ON_ERROR);

        $rpIdHash = hash('sha256', $rpId, true);
        $flags = chr(0x01 | 0x04); // UP | UV
        $signCount = pack('N', $counter);
        $authData = $rpIdHash.$flags.$signCount;

        $signedData = $authData.hash('sha256', $clientDataJson, true);
        openssl_sign($signedData, $signature, $auth['privateKey'], OPENSSL_ALGO_SHA256);

        $credIdB64 = $this->b64u($auth['credentialId']);

        return json_encode([
            'id' => $credIdB64,
            'rawId' => $credIdB64,
            'type' => 'public-key',
            'response' => [
                'clientDataJSON' => $this->b64u($clientDataJson),
                'authenticatorData' => $this->b64u($authData),
                'signature' => $this->b64u($signature),
                'userHandle' => $this->b64u($userHandleB64),
            ],
        ], JSON_THROW_ON_ERROR);
    }

    private function b64u(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
