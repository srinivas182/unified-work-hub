import type { Env, Route } from './router';
import { signedHeaders } from './request-signature';

/**
 * Cloudflare Email Routing → this worker → the right cell (ADR-0023).
 * Forwarding addresses look like `{workspace slug}.{token}@in.{PLATFORM_DOMAIN}`:
 * the slug finds the cell (same routes as web addresses), the cell finds the
 * mailbox by the token. Unknown or switched-off addresses are rejected so the
 * sender gets a bounce; cell outages throw, so the sending server retries.
 */

export const MAX_EMAIL_BYTES = 25 * 1024 * 1024;
const INBOUND_PATH = '/internal/v1/inbox/inbound';

/** The parts of Cloudflare's ForwardableEmailMessage we use (easy to fake in tests). */
export interface IncomingEmail {
  readonly to: string;
  readonly raw: ReadableStream<Uint8Array>;
  readonly rawSize: number;
  setReject(reason: string): void;
}

export function slugFor(address: string, platformDomain: string): string | null {
  const [local, domain] = address.toLowerCase().split('@');
  if (local === undefined || domain !== `in.${platformDomain}`) return null;
  const dot = local.lastIndexOf('.');
  if (dot <= 0) return null;
  const slug = local.slice(0, dot);
  const token = local.slice(dot + 1);
  return /^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/.test(slug) && /^[a-z0-9]{12}$/.test(token)
    ? slug
    : null;
}

export async function receiveEmail(
  message: IncomingEmail,
  env: Env,
  now: () => number = () => Date.now(),
): Promise<void> {
  if (message.rawSize > MAX_EMAIL_BYTES) {
    message.setReject('Message too large: emails can be up to 25 MB.');
    return;
  }
  const slug = slugFor(message.to, env.PLATFORM_DOMAIN);
  const route =
    slug === null
      ? null
      : await env.ROUTES.get<Route>(`${slug}.${env.PLATFORM_DOMAIN}`, 'json');
  const cells = JSON.parse(env.CELLS) as Record<string, string>;
  const origin = route === null ? undefined : cells[route.cell];
  if (route === null || origin === undefined) {
    message.setReject('Unknown address.');
    return;
  }

  const body = new Uint8Array(await new Response(message.raw).arrayBuffer());
  const headers = await signedHeaders('edge', env.EDGE_KEY, 'POST', INBOUND_PATH, body, now());
  const response = await fetch(new URL(INBOUND_PATH, origin), {
    method: 'POST',
    headers: {
      ...headers,
      'Content-Type': 'message/rfc822',
      Accept: 'application/json',
      'X-UWH-Mail-To': message.to.toLowerCase(),
    },
    body,
  });

  if (response.ok) return;
  if (response.status === 404) message.setReject('Unknown address.');
  else if (response.status === 410) message.setReject('This address is not receiving email.');
  else if (response.status === 413) message.setReject('Message too large.');
  else throw new Error(`Cell answered ${response.status}; the sender will retry.`);
}
