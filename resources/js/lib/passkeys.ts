import { ApiRequestError, apiRequest } from '@/lib/api';

interface Ceremony<T> {
    challenge_id: string;
    options: T;
}

type Descriptor = { id: string; type: 'public-key'; transports?: AuthenticatorTransport[] };

type CreationOptions = Omit<PublicKeyCredentialCreationOptions, 'challenge' | 'user' | 'excludeCredentials'> & {
    challenge: string;
    user: { id: string; name: string; displayName: string };
    excludeCredentials?: Descriptor[];
};

type RequestOptions = Omit<PublicKeyCredentialRequestOptions, 'challenge' | 'allowCredentials'> & {
    challenge: string;
    allowCredentials?: Descriptor[];
};

export interface PasskeyProof {
    challenge_id: string;
    credential: string;
}

const IP_ADDRESS = /^(\d{1,3}(\.\d{1,3}){3}|\[.*\])$/;

/** Browsers refuse passkeys on IP addresses, so 127.0.0.1 does not work but localhost does. */
export function passkeyProblem(): string | null {
    if (IP_ADDRESS.test(window.location.hostname)) {
        return `Passkeys do not work on an IP address. Open this app at http://localhost${window.location.port ? `:${window.location.port}` : ''} instead.`;
    }

    return typeof window.PublicKeyCredential === 'undefined' ? 'This browser does not support passkeys.' : null;
}

export function fromBase64Url(value: string): Uint8Array<ArrayBuffer> {
    const binary = atob(value.replaceAll('-', '+').replaceAll('_', '/'));
    return Uint8Array.from(binary, (character) => character.charCodeAt(0));
}

export function toBase64Url(buffer: ArrayBuffer): string {
    const binary = Array.from(new Uint8Array(buffer), (byte) => String.fromCharCode(byte)).join('');
    return btoa(binary).replaceAll('+', '-').replaceAll('/', '_').replaceAll('=', '');
}

const toDescriptors = (list: Descriptor[] = []): PublicKeyCredentialDescriptor[] => list.map((item) => ({ ...item, id: fromBase64Url(item.id) }));

/** Turns the browser's terse errors into something the user can act on. */
async function prompt(open: () => Promise<Credential | null>): Promise<PublicKeyCredential> {
    const problem = passkeyProblem();
    if (problem) {
        throw new ApiRequestError(0, 'passkey_unavailable', problem);
    }

    try {
        const credential = await open();
        if (credential) {
            return credential as PublicKeyCredential;
        }
    } catch (cause) {
        const name = cause instanceof Error ? cause.name : '';
        if (name === 'InvalidStateError') {
            throw new ApiRequestError(0, 'passkey_exists', 'This device already has a passkey for your account.');
        }
        if (name === 'SecurityError') {
            throw new ApiRequestError(0, 'passkey_domain', 'Passkeys are not set up for this web address.');
        }
        if (name !== 'NotAllowedError' && name !== 'AbortError') {
            throw new ApiRequestError(0, 'passkey_failed', 'Your device could not complete the passkey request.');
        }
    }

    throw new ApiRequestError(0, 'passkey_cancelled', 'The passkey request was cancelled or timed out.');
}

export async function createPasskey(name: string): Promise<void> {
    const { data } = await apiRequest<Ceremony<CreationOptions>>('/security/passkeys/options', { method: 'POST' });
    const { options } = data;

    const credential = await prompt(() =>
        navigator.credentials.create({
            publicKey: {
                ...options,
                challenge: fromBase64Url(options.challenge),
                user: { ...options.user, id: fromBase64Url(options.user.id) },
                excludeCredentials: toDescriptors(options.excludeCredentials),
            },
        }),
    );
    const response = credential.response as AuthenticatorAttestationResponse;

    await apiRequest('/security/passkeys', {
        method: 'POST',
        body: {
            challenge_id: data.challenge_id,
            name,
            credential: JSON.stringify({
                id: credential.id,
                rawId: toBase64Url(credential.rawId),
                type: credential.type,
                response: {
                    clientDataJSON: toBase64Url(response.clientDataJSON),
                    attestationObject: toBase64Url(response.attestationObject),
                    transports: response.getTransports?.() ?? [],
                },
            }),
        },
    });
}

/** Asks the device to sign a challenge. The caller sends the proof to the matching verify route. */
export async function provePasskey(optionsPath: '/login/passkey/options' | '/sudo/passkey/options'): Promise<PasskeyProof> {
    const { data } = await apiRequest<Ceremony<RequestOptions>>(optionsPath, { method: 'POST' });
    const { options } = data;

    const credential = await prompt(() =>
        navigator.credentials.get({
            publicKey: {
                ...options,
                challenge: fromBase64Url(options.challenge),
                allowCredentials: toDescriptors(options.allowCredentials),
            },
        }),
    );
    const response = credential.response as AuthenticatorAssertionResponse;

    return {
        challenge_id: data.challenge_id,
        credential: JSON.stringify({
            id: credential.id,
            rawId: toBase64Url(credential.rawId),
            type: credential.type,
            response: {
                clientDataJSON: toBase64Url(response.clientDataJSON),
                authenticatorData: toBase64Url(response.authenticatorData),
                signature: toBase64Url(response.signature),
                userHandle: response.userHandle ? toBase64Url(response.userHandle) : null,
            },
        }),
    };
}
