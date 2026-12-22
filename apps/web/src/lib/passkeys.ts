/**
 * Browser passkey helpers (WebAuthn). Turns the server's JSON options into
 * what the browser wants, and the browser's answer back into JSON.
 */

const fromB64 = (value: string): ArrayBuffer => {
  const base64 = value.replace(/-/g, '+').replace(/_/g, '/');
  const bin = atob(base64 + '='.repeat((4 - (base64.length % 4)) % 4));
  const bytes = new Uint8Array(bin.length);
  for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
  return bytes.buffer;
};

const toB64 = (buffer: ArrayBuffer | null | undefined): string | undefined => {
  if (!buffer) return undefined;
  let bin = '';
  for (const b of new Uint8Array(buffer)) bin += String.fromCharCode(b);
  return btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
};

/** Does this browser support passkeys at all? */
export function passkeysSupported(): boolean {
  return (
    typeof window !== 'undefined' && 'PublicKeyCredential' in window && !!navigator.credentials
  );
}

type Json = Record<string, unknown>;

function credentialToJson(credential: PublicKeyCredential): Json {
  const response = credential.response as AuthenticatorAttestationResponse &
    AuthenticatorAssertionResponse;
  return {
    id: credential.id,
    rawId: toB64(credential.rawId),
    type: credential.type,
    response: {
      clientDataJSON: toB64(response.clientDataJSON),
      ...(response.attestationObject
        ? {
            attestationObject: toB64(response.attestationObject),
            transports: response.getTransports?.() ?? [],
          }
        : {
            authenticatorData: toB64(response.authenticatorData),
            signature: toB64(response.signature),
            userHandle: toB64(response.userHandle),
          }),
    },
  };
}

/** Ask the device to make a passkey. */
export async function createPasskey(options: Json): Promise<Json> {
  const user = options.user as Json;
  const publicKey = {
    ...options,
    challenge: fromB64(String(options.challenge)),
    user: { ...user, id: fromB64(String(user.id)) },
    excludeCredentials: ((options.excludeCredentials as Json[] | undefined) ?? []).map((c) => ({
      ...c,
      id: fromB64(String(c.id)),
    })),
  } as unknown as PublicKeyCredentialCreationOptions;
  const credential = (await navigator.credentials.create({
    publicKey,
  })) as PublicKeyCredential | null;
  if (!credential) throw new Error('No passkey was made.');
  return credentialToJson(credential);
}

/** Ask the device to sign in with a passkey. */
export async function getPasskey(options: Json): Promise<Json> {
  const publicKey = {
    ...options,
    challenge: fromB64(String(options.challenge)),
    allowCredentials: ((options.allowCredentials as Json[] | undefined) ?? []).map((c) => ({
      ...c,
      id: fromB64(String(c.id)),
    })),
  } as unknown as PublicKeyCredentialRequestOptions;
  const credential = (await navigator.credentials.get({ publicKey })) as PublicKeyCredential | null;
  if (!credential) throw new Error('No passkey was used.');
  return credentialToJson(credential);
}
