import http from '@/api/http';

type Descriptor = Omit<PublicKeyCredentialDescriptor, 'id'> & { id: string };
type CreationOptions = Omit<PublicKeyCredentialCreationOptions, 'challenge' | 'user' | 'excludeCredentials'> & {
    challenge: string;
    user: Omit<PublicKeyCredentialUserEntity, 'id'> & { id: string };
    excludeCredentials?: Descriptor[];
};
type RequestOptions = Omit<PublicKeyCredentialRequestOptions, 'challenge' | 'allowCredentials'> & {
    challenge: string;
    allowCredentials?: Descriptor[];
};

const decode = (value: string): ArrayBuffer => {
    if (!/^[A-Za-z0-9_-]+$/.test(value)) throw new Error('Invalid passkey options.');
    const raw = atob(value.replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from(raw, (byte) => byte.charCodeAt(0)).buffer;
};
const encode = (value: ArrayBuffer): string => {
    const raw = Array.from(new Uint8Array(value), (byte) => String.fromCharCode(byte)).join('');
    return btoa(raw).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
};
const descriptors = (values?: Descriptor[]): PublicKeyCredentialDescriptor[] | undefined =>
    values?.map((value) => ({ ...value, id: decode(value.id) }));

export const supportsPasskeys = (): boolean =>
    window.isSecureContext && typeof PublicKeyCredential !== 'undefined' && !!navigator.credentials;

const serialize = (credential: Credential | null) => {
    if (!(credential instanceof PublicKeyCredential)) throw new Error('No passkey was provided.');
    const response = credential.response;
    const base = {
        id: credential.id,
        rawId: encode(credential.rawId),
        type: credential.type,
        clientExtensionResults: credential.getClientExtensionResults(),
    };
    if (response instanceof AuthenticatorAttestationResponse) {
        return {
            ...base,
            response: {
                clientDataJSON: encode(response.clientDataJSON),
                attestationObject: encode(response.attestationObject),
                transports: response.getTransports ? response.getTransports() : [],
            },
        };
    }
    if (response instanceof AuthenticatorAssertionResponse) {
        return {
            ...base,
            response: {
                clientDataJSON: encode(response.clientDataJSON),
                authenticatorData: encode(response.authenticatorData),
                signature: encode(response.signature),
                userHandle: response.userHandle ? encode(response.userHandle) : null,
            },
        };
    }
    throw new Error('Unexpected passkey response.');
};

export async function registerPasskey(name: string, password: string): Promise<void> {
    const { data } = await http.post<{ ceremony: string; options: CreationOptions }>(
        '/api/client/account/passkeys/options',
        { password }
    );
    const opts = data.options;
    const result = await navigator.credentials.create({
        publicKey: {
            ...opts,
            challenge: decode(opts.challenge),
            user: { ...opts.user, id: decode(opts.user.id) },
            excludeCredentials: descriptors(opts.excludeCredentials),
        },
    });
    await http.post('/api/client/account/passkeys', {
        name,
        password,
        ceremony: data.ceremony,
        credential: serialize(result),
    });
}

export async function loginWithPasskey(): Promise<string> {
    await http.get('/sanctum/csrf-cookie');
    const { data } = await http.post<{ ceremony: string; options: RequestOptions }>('/auth/passkeys/options');
    const opts = data.options;
    const result = await navigator.credentials.get({
        publicKey: { ...opts, challenge: decode(opts.challenge), allowCredentials: descriptors(opts.allowCredentials) },
    });
    const verified = await http.post('/auth/passkeys/verify', {
        ceremony: data.ceremony,
        credential: serialize(result),
    });
    if (verified.data.data.complete !== false || typeof verified.data.data.confirmation_token !== 'string')
        throw new Error('Passkey sign-in did not return an MFA checkpoint.');
    return verified.data.data.confirmation_token;
}
