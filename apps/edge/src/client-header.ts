/**
 * The visitor's real address, signed by the edge (Sprint 54A, ADR-0150).
 * Cloudflare tells the worker who is calling (CF-Connecting-IP); the worker
 * signs it so a cell can trust it, and drops any address headers the visitor
 * sent. Format: v1.<base64url({"ip":…,"exp":…})>.<base64url(HMAC-SHA-256)>,
 * byte-for-byte the same as apps/api/app/Support/Http/EdgeClientAddress.php.
 */

const encoder = new TextEncoder();

function base64Url(bytes: Uint8Array): string {
  let binary = '';
  for (const byte of bytes) binary += String.fromCharCode(byte);
  return btoa(binary).replaceAll('+', '-').replaceAll('/', '_').replace(/=+$/, '');
}

export async function signClientHeader(
  ip: string,
  expiresAt: number,
  key: string,
): Promise<string> {
  const payload = base64Url(encoder.encode(JSON.stringify({ ip, exp: expiresAt })));
  const cryptoKey = await crypto.subtle.importKey(
    'raw',
    encoder.encode(key),
    { name: 'HMAC', hash: 'SHA-256' },
    false,
    ['sign'],
  );
  const signature = await crypto.subtle.sign('HMAC', cryptoKey, encoder.encode(`c1.${payload}`));
  return `v1.${payload}.${base64Url(new Uint8Array(signature))}`;
}

/** Headers a visitor could use to claim another address; never passed on. */
export const ADDRESS_HEADERS = [
  'x-forwarded-for',
  'x-real-ip',
  'true-client-ip',
  'forwarded',
  'x-client-ip',
];

/**
 * Browser protections for every page of the web app (Sprint 54A). Scripts only
 * from us (and Cloudflare's human check); no framing by other sites, so a fake
 * site can't hide our sign-in page under its own buttons.
 */
export const PAGE_HEADERS: Record<string, string> = {
  'Content-Security-Policy': [
    "default-src 'self'",
    "script-src 'self' https://challenges.cloudflare.com",
    "style-src 'self' 'unsafe-inline'",
    "img-src 'self' data: blob: https:",
    "font-src 'self' data:",
    "connect-src 'self' https://challenges.cloudflare.com",
    "frame-src 'self' blob: https://challenges.cloudflare.com",
    "worker-src 'self' blob:",
    "object-src 'none'",
    "base-uri 'self'",
    "form-action 'self'",
    "frame-ancestors 'none'",
    'upgrade-insecure-requests',
  ].join('; '),
  'Strict-Transport-Security': 'max-age=63072000; includeSubDomains; preload',
  'X-Frame-Options': 'DENY',
  'X-Content-Type-Options': 'nosniff',
  'Referrer-Policy': 'strict-origin-when-cross-origin',
  'Permissions-Policy':
    'camera=(self), microphone=(self), geolocation=(self), payment=(), usb=(), interest-cohort=()',
  'Cross-Origin-Opener-Policy': 'same-origin',
};
