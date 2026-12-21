/**
 * Signed internal requests (HMAC-SHA-256). Must stay identical to
 * apps/api/app/Support/Security/RequestSignature.php: the signature covers
 * method, path and query, timestamp, a single-use nonce and the body's hash.
 */

const encoder = new TextEncoder();

function hex(bytes: ArrayBuffer): string {
  return Array.from(new Uint8Array(bytes), (b) => b.toString(16).padStart(2, '0')).join('');
}

export async function computeSignature(
  method: string,
  pathWithQuery: string,
  body: Uint8Array,
  timestamp: number,
  nonce: string,
  key: string,
): Promise<string> {
  const bodyHash = hex(await crypto.subtle.digest('SHA-256', body));
  const canonical = [
    method.toUpperCase(),
    `/${pathWithQuery.replace(/^\/+/, '')}`,
    String(timestamp),
    nonce,
    bodyHash,
  ].join('\n');
  const cryptoKey = await crypto.subtle.importKey(
    'raw',
    encoder.encode(key),
    { name: 'HMAC', hash: 'SHA-256' },
    false,
    ['sign'],
  );
  return hex(await crypto.subtle.sign('HMAC', cryptoKey, encoder.encode(canonical)));
}

function randomNonce(): string {
  const bytes = crypto.getRandomValues(new Uint8Array(16));
  return Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
}

export async function signedHeaders(
  keyId: string,
  key: string,
  method: string,
  pathWithQuery: string,
  body: Uint8Array,
  now: number,
): Promise<Record<string, string>> {
  const timestamp = Math.floor(now / 1000);
  const nonce = randomNonce();
  return {
    'X-UWH-Key-Id': keyId,
    'X-UWH-Timestamp': String(timestamp),
    'X-UWH-Nonce': nonce,
    'X-UWH-Signature': await computeSignature(method, pathWithQuery, body, timestamp, nonce, key),
  };
}
