<?php

namespace App\Services;

use App\Models\AuthChallenge;
use App\Models\Passkey;
use App\Models\User;
use App\Support\Api\ApiException;
use Cose\Algorithms;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Serializer\SerializerInterface;
use Throwable;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AttestationStatement\NoneAttestationStatementSupport;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;

class PasskeyService
{
    public const PURPOSE_REGISTER = 'webauthn_register';

    public const PURPOSE_AUTH = 'webauthn_auth';

    public function __construct(
        private readonly AuditService $audit,
        private readonly EmailOtpService $otpService,
    ) {}

    /**
     * Begin a session-bound passkey registration ceremony.
     *
     * @return array{challenge_id: string, options: array<string, mixed>}
     */
    public function beginRegistration(Request $request, User $user): array
    {
        $handle = $user->ensureWebauthnHandle();
        $rpId = (string) config('vibekit.webauthn.rp_id');
        $rpName = (string) config('vibekit.webauthn.rp_name');

        $options = PublicKeyCredentialCreationOptions::create(
            rp: PublicKeyCredentialRpEntity::create($rpName, $rpId),
            user: PublicKeyCredentialUserEntity::create($user->email, $handle, $user->name),
            challenge: random_bytes(32),
            pubKeyCredParams: [
                PublicKeyCredentialParameters::create('public-key', Algorithms::COSE_ALGORITHM_ES256),
                PublicKeyCredentialParameters::create('public-key', Algorithms::COSE_ALGORITHM_RS256),
            ],
            authenticatorSelection: AuthenticatorSelectionCriteria::create(
                authenticatorAttachment: null,
                userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED,
                residentKey: AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_REQUIRED,
            ),
            // Registering a device twice would replace its key and leave a dead entry in the list.
            excludeCredentials: $user->passkeys()->get()->map(
                fn (Passkey $passkey): PublicKeyCredentialDescriptor => PublicKeyCredentialDescriptor::create(
                    'public-key',
                    (string) base64_decode(strtr($passkey->credential_id, '-_', '+/')),
                    $passkey->transports ?? [],
                ),
            )->values()->all(),
        );

        $serializer = $this->serializer();
        $optionsJson = $serializer->serialize($options, 'json');
        /** @var array<string, mixed> $optionsArray */
        $optionsArray = json_decode($optionsJson, true, 512, JSON_THROW_ON_ERROR);

        $challengeId = (string) Str::uuid();
        AuthChallenge::query()->create([
            'purpose' => self::PURPOSE_REGISTER,
            'challenge' => $challengeId,
            'user_id' => $user->id,
            'session_fingerprint' => $this->otpService->sessionFingerprint($request),
            'public_challenge' => $optionsArray,
            'attempts' => 0,
            'expires_at' => now()->addMinutes(5),
        ]);

        return [
            'challenge_id' => $challengeId,
            'options' => $optionsArray,
        ];
    }

    /**
     * Finish a passkey registration ceremony and persist public-key-only credential metadata.
     */
    public function finishRegistration(
        Request $request,
        User $user,
        string $challengeId,
        string $name,
        string $credentialJson,
    ): Passkey {
        $sessionFingerprint = $this->otpService->sessionFingerprint($request);

        /** @var AuthChallenge $challenge */
        $challenge = DB::transaction(function () use ($challengeId, $user, $sessionFingerprint): AuthChallenge {
            $row = AuthChallenge::query()
                ->where('challenge', $challengeId)
                ->where('purpose', self::PURPOSE_REGISTER)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (
                ! $row instanceof AuthChallenge
                || $row->consumed_at !== null
                || Carbon::parse($row->expires_at)->isPast()
                || ! hash_equals($row->session_fingerprint, $sessionFingerprint)
            ) {
                throw ValidationException::withMessages([
                    'challenge_id' => ['The passkey registration challenge is invalid or expired.'],
                ]);
            }

            $row->forceFill(['consumed_at' => now()])->save();

            return $row;
        });

        $serializer = $this->serializer();

        try {
            /** @var PublicKeyCredentialCreationOptions $options */
            $options = $serializer->deserialize(
                json_encode($challenge->public_challenge, JSON_THROW_ON_ERROR),
                PublicKeyCredentialCreationOptions::class,
                'json',
            );

            /** @var PublicKeyCredential $publicKeyCredential */
            $publicKeyCredential = $serializer->deserialize($credentialJson, PublicKeyCredential::class, 'json');

            $response = $publicKeyCredential->response;
            if (! $response instanceof AuthenticatorAttestationResponse) {
                throw ValidationException::withMessages(['credential' => ['Invalid attestation response.']]);
            }

            $validator = AuthenticatorAttestationResponseValidator::create($this->ceremonyFactory()->creationCeremony());
            $credentialRecord = $validator->check(
                $response,
                $options,
                (string) config('vibekit.webauthn.rp_id'),
            );
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw ValidationException::withMessages([
                'credential' => ['Passkey registration could not be verified: '.$e->getMessage()],
            ]);
        }

        $serializedRecord = json_decode($serializer->serialize($credentialRecord, 'json'), true, 512, JSON_THROW_ON_ERROR);
        $credentialIdEncoded = $this->base64UrlEncode($credentialRecord->publicKeyCredentialId);

        $passkey = Passkey::query()->create([
            'user_id' => $user->id,
            'name' => trim($name),
            'credential_id' => $credentialIdEncoded,
            'credential' => $serializedRecord,
            'public_key' => $this->base64UrlEncode((string) $credentialRecord->credentialPublicKey),
            'sign_count' => $credentialRecord->counter,
            'transports' => $credentialRecord->transports,
            'backup_eligible' => (bool) ($credentialRecord->backupEligible ?? false),
            'backup_state' => (bool) ($credentialRecord->backupStatus ?? false),
        ]);

        $this->audit->record(
            action: 'passkey.registered',
            outcome: 'success',
            actor: $user,
            subjectType: 'passkey',
            subjectId: (string) $passkey->id,
        );

        return $passkey;
    }

    /**
     * Begin a session-bound passkey authentication ceremony (discoverable UV).
     *
     * @return array{challenge_id: string, options: array<string, mixed>}
     */
    public function beginAuthentication(Request $request): array
    {
        $options = PublicKeyCredentialRequestOptions::create(
            challenge: random_bytes(32),
            rpId: (string) config('vibekit.webauthn.rp_id'),
            userVerification: PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED,
        );

        $serializer = $this->serializer();
        /** @var array<string, mixed> $optionsArray */
        $optionsArray = json_decode($serializer->serialize($options, 'json'), true, 512, JSON_THROW_ON_ERROR);

        $challengeId = (string) Str::uuid();
        AuthChallenge::query()->create([
            'purpose' => self::PURPOSE_AUTH,
            'challenge' => $challengeId,
            'session_fingerprint' => $this->otpService->sessionFingerprint($request),
            'public_challenge' => $optionsArray,
            'attempts' => 0,
            'expires_at' => now()->addMinutes(5),
        ]);

        return [
            'challenge_id' => $challengeId,
            'options' => $optionsArray,
        ];
    }

    /**
     * Finish a passkey authentication ceremony and return the authenticated user.
     */
    public function finishAuthentication(Request $request, string $challengeId, string $credentialJson): User
    {
        $sessionFingerprint = $this->otpService->sessionFingerprint($request);

        /** @var AuthChallenge $challenge */
        $challenge = DB::transaction(function () use ($challengeId, $sessionFingerprint): AuthChallenge {
            $row = AuthChallenge::query()
                ->where('challenge', $challengeId)
                ->where('purpose', self::PURPOSE_AUTH)
                ->lockForUpdate()
                ->first();

            if (
                ! $row instanceof AuthChallenge
                || $row->consumed_at !== null
                || Carbon::parse($row->expires_at)->isPast()
                || ! hash_equals($row->session_fingerprint, $sessionFingerprint)
            ) {
                throw ValidationException::withMessages([
                    'challenge_id' => ['The passkey authentication challenge is invalid or expired.'],
                ]);
            }

            $row->forceFill(['consumed_at' => now()])->save();

            return $row;
        });

        $serializer = $this->serializer();

        try {
            /** @var PublicKeyCredentialRequestOptions $options */
            $options = $serializer->deserialize(
                json_encode($challenge->public_challenge, JSON_THROW_ON_ERROR),
                PublicKeyCredentialRequestOptions::class,
                'json',
            );

            /** @var PublicKeyCredential $publicKeyCredential */
            $publicKeyCredential = $serializer->deserialize($credentialJson, PublicKeyCredential::class, 'json');

            $response = $publicKeyCredential->response;
            if (! $response instanceof AuthenticatorAssertionResponse) {
                throw ValidationException::withMessages(['credential' => ['Invalid assertion response.']]);
            }

            $credentialIdEncoded = $this->base64UrlEncode($publicKeyCredential->rawId);
            $passkey = Passkey::query()->with('user')->where('credential_id', $credentialIdEncoded)->first();

            if (! $passkey instanceof Passkey || ! $passkey->user instanceof User || ! $passkey->user->isActive()) {
                throw ValidationException::withMessages(['credential' => ['Passkey not recognized.']]);
            }

            /** @var CredentialRecord $credentialRecord */
            $credentialRecord = $serializer->deserialize(
                json_encode($passkey->credential, JSON_THROW_ON_ERROR),
                CredentialRecord::class,
                'json',
            );

            $validator = AuthenticatorAssertionResponseValidator::create($this->ceremonyFactory()->requestCeremony());
            $updatedRecord = $validator->check(
                $credentialRecord,
                $response,
                $options,
                (string) config('vibekit.webauthn.rp_id'),
                $passkey->user->webauthn_user_handle,
            );
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw ValidationException::withMessages([
                'credential' => ['Passkey authentication failed: '.$e->getMessage()],
            ]);
        }

        $serializedUpdated = json_decode($serializer->serialize($updatedRecord, 'json'), true, 512, JSON_THROW_ON_ERROR);

        $passkey->forceFill([
            'credential' => $serializedUpdated,
            'sign_count' => $updatedRecord->counter,
            'backup_state' => (bool) ($updatedRecord->backupStatus ?? false),
            'last_used_at' => now(),
        ])->save();

        $this->audit->record(
            action: 'passkey.authenticated',
            outcome: 'success',
            actor: $passkey->user,
            subjectType: 'passkey',
            subjectId: (string) $passkey->id,
        );

        return $passkey->user ?? throw ValidationException::withMessages([
            'credential' => ['Passkey authentication failed.'],
        ]);
    }

    public function rename(User $user, Passkey $passkey, string $name): Passkey
    {
        if ($passkey->user_id !== $user->id) {
            throw new ApiException(404, 'not_found', 'Passkey not found.');
        }

        $passkey->forceFill(['name' => trim($name)])->save();

        $this->audit->record(
            action: 'passkey.renamed',
            outcome: 'success',
            actor: $user,
            subjectType: 'passkey',
            subjectId: (string) $passkey->id,
        );

        return $passkey;
    }

    public function revoke(User $user, Passkey $passkey): void
    {
        if ($passkey->user_id !== $user->id) {
            throw new ApiException(404, 'not_found', 'Passkey not found.');
        }

        $hasPassword = is_string($user->password) && $user->password !== '';
        if (! $hasPassword && $user->passkeys()->count() <= 1) {
            throw new ApiException(409, 'state_conflict', 'Cannot revoke the last usable primary credential.');
        }

        $passkeyId = (string) $passkey->id;
        $passkey->delete();

        $this->audit->record(
            action: 'passkey.revoked',
            outcome: 'success',
            actor: $user,
            subjectType: 'passkey',
            subjectId: $passkeyId,
        );
    }

    private function ceremonyFactory(): CeremonyStepManagerFactory
    {
        $factory = new CeremonyStepManagerFactory;
        /** @var list<string> $origins */
        $origins = config('vibekit.webauthn.origins', ['http://127.0.0.1:8000']);
        $factory->setAllowedOrigins($origins);

        return $factory;
    }

    private function serializer(): SerializerInterface
    {
        $attestationManager = AttestationStatementSupportManager::create();
        $attestationManager->add(NoneAttestationStatementSupport::create());

        return (new WebauthnSerializerFactory($attestationManager))->create();
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
