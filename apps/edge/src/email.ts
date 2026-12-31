import { cellOrigin, type Env, type Route } from './router';
import { signedHeaders } from './request-signature';

/**
 * Cloudflare Email Routing → this worker → the right cell (ADR-0023).
 * Forwarding addresses look like `{workspace or company}@in.{PLATFORM_DOMAIN}`, with `-2` or
 * `-{word}` for more (Sprint 57D), or the older `{workspace slug}.{token}@`: the web address
 * finds the cell (same routes as web addresses), the cell finds the mailbox. Unknown or switched-off addresses are rejected so the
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

/**
 * The web addresses to look up for an email address, most specific first (Sprint 57D):
 * `ekasi-it-solutions-support@` tries ekasi-it-solutions-support, ekasi-it-solutions-…,
 * so the readable `{workspace or company}-{word}` addresses reach the right cell.
 */
export function hostCandidates(address: string, platformDomain: string): string[] {
  const token = slugFor(address, platformDomain);
  if (token !== null) return [token];
  const [local, domain] = address.toLowerCase().split('@');
  if (local === undefined || domain !== `in.${platformDomain}`) return [];
  if (!/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/.test(local)) return [];
  const parts = local.split('-');
  const out: string[] = [];
  for (let n = parts.length; n >= 1 && out.length < 4; n--) out.push(parts.slice(0, n).join('-'));
  return out;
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
  let route: Route | null = null;
  for (const slug of hostCandidates(message.to, env.PLATFORM_DOMAIN)) {
    route = await env.ROUTES.get<Route>(`${slug}.${env.PLATFORM_DOMAIN}`, 'json');
    if (route !== null) break;
  }
  const origin = route === null ? undefined : await cellOrigin(env, route.cell);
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
