/**
 * Signed tenant header added by the edge to every request it forwards to a
 * cell. Format and test vector: docs/architecture/edge-header.md. Must stay
 * byte-for-byte identical to apps/api/app/Support/Tenancy/EdgeTenantHeader.php.
 */

const encoder = new TextEncoder();

function base64Url(bytes: Uint8Array): string {
  let binary = '';
  for (const byte of bytes) binary += String.fromCharCode(byte);
  return btoa(binary).replaceAll('+', '-').replaceAll('/', '_').replace(/=+$/, '');
}

export interface TenantClaims {
  group: string;
  host: string;
  cell: string;
  expiresAt: number;
}

export async function signTenantHeader(claims: TenantClaims, key: string): Promise<string> {
  // Key order matters: g, h, c, exp (compact JSON, same as PHP json_encode).
  const json = JSON.stringify({
    g: claims.group,
    h: claims.host.toLowerCase(),
    c: claims.cell,
    exp: claims.expiresAt,
  });
  const payload = base64Url(encoder.encode(json));
  const cryptoKey = await crypto.subtle.importKey(
    'raw',
    encoder.encode(key),
    { name: 'HMAC', hash: 'SHA-256' },
    false,
    ['sign'],
  );
  const signature = await crypto.subtle.sign('HMAC', cryptoKey, encoder.encode(`v1.${payload}`));
  return `v1.${payload}.${base64Url(new Uint8Array(signature))}`;
}
