import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';

/* The public API: API keys and signed webhooks (Sprint 45B, ADR-0128). */

export interface ApiKeyRow {
  id: string;
  company_id: string;
  name: string;
  prefix: string;
  scopes: string[];
  allowed_ips: string[];
  made_by: string | null;
  created_at: string;
  last_used_at: string | null;
  expires_at: string | null;
  revoked_at: string | null;
  status: 'on' | 'off' | 'expired';
  /** Only in the answer that made the key. */
  key?: string;
}

export interface Delivery {
  id: string;
  event: string;
  status: 'pending' | 'delivered' | 'failed';
  attempts: number;
  last_code: number | null;
  last_error: string | null;
  created_at: string;
  delivered_at: string | null;
  payload: Record<string, unknown>;
}

export interface Webhook {
  id: string;
  company_id: string;
  url: string;
  description: string | null;
  events: string[];
  active: boolean;
  paused_reason: string | null;
  failures: number;
  old_secret_until: string | null;
  created_at: string;
  last_delivery: Delivery | null;
  /** Only in the answer that made it or changed the secret. */
  secret?: string;
}

export interface Scope {
  scope: string;
  label: string;
  module: string;
  module_name: string;
  on: boolean;
  routes: string[];
}

export interface DevelopersData {
  keys: ApiKeyRow[];
  webhooks: Webhook[];
  scopes: Scope[];
  events: { event: string; label: string }[];
  expiry_choices: number[];
  per_minute: number;
}

export function useDevelopers(companyId: string) {
  return useQuery({
    queryKey: ['developers', companyId],
    enabled: companyId !== '',
    queryFn: async () =>
      (
        await getJson<{ data: DevelopersData }>(
          `developers?${new URLSearchParams({ company_id: companyId })}`,
        )
      ).data,
  });
}

export interface KeyRequestRow {
  method: string;
  route: string;
  status: number;
  at: string;
}

export function useKeyRequests(keyId: string | null) {
  return useQuery({
    queryKey: ['developers', 'requests', keyId],
    enabled: keyId !== null,
    queryFn: async () =>
      (await getJson<{ data: KeyRequestRow[] }>(`developers/keys/${keyId}/requests`)).data,
  });
}

export function useDeliveries(webhookId: string | null) {
  return useQuery({
    queryKey: ['developers', 'deliveries', webhookId],
    enabled: webhookId !== null,
    queryFn: async () =>
      (await getJson<{ data: Delivery[] }>(`developers/webhooks/${webhookId}/deliveries`)).data,
  });
}

/** Quick choices for a new key, so most owners never tick boxes one by one. */
export const KEY_PRESETS: {
  key: string;
  label: string;
  help: string;
  pick: (s: Scope[]) => string[];
}[] = [
  {
    key: 'read',
    label: 'Read only',
    help: 'See everything the key can reach, change nothing.',
    pick: (s) => s.filter((x) => x.on && x.scope.endsWith('.read')).map((x) => x.scope),
  },
  {
    key: 'jobs',
    label: 'Jobs in and out',
    help: 'Create and update jobs, see clients. For booking and field apps.',
    pick: (s) =>
      s
        .filter((x) => x.on && ['work.read', 'work.write', 'clients.read'].includes(x.scope))
        .map((x) => x.scope),
  },
  {
    key: 'all',
    label: 'Everything',
    help: 'All scopes for switched-on modules. Only for systems you fully trust.',
    pick: (s) => s.filter((x) => x.on && x.scope !== 'developers.me').map((x) => x.scope),
  },
];

/** "3 minutes ago", "yesterday", "12 Mar". */
export function ago(iso: string | null, now = Date.now()): string {
  if (!iso) return 'Never';
  const s = Math.round((now - new Date(iso).getTime()) / 1000);
  if (s < 60) return 'Just now';
  if (s < 3600) return `${Math.round(s / 60)} min ago`;
  if (s < 86400) return `${Math.round(s / 3600)} h ago`;
  if (s < 172800) return 'Yesterday';
  return new Date(iso).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short' });
}

/** The same, for the middle of a sentence: "last used just now", "last used 12 Mar". */
export function agoMid(iso: string | null, now = Date.now()): string {
  const a = ago(iso, now);
  return /^(Never|Just now|Yesterday)$/.test(a) ? a.toLowerCase() : a;
}

/** Plain words for a webhook's health. */
export function webhookHealth(w: Webhook): {
  label: string;
  tone: 'ok' | 'warn' | 'bad' | 'muted';
} {
  if (!w.active && w.paused_reason) return { label: 'Paused', tone: 'bad' };
  if (!w.active) return { label: 'Off', tone: 'muted' };
  if (w.failures > 0) return { label: `Failing (${w.failures} in a row)`, tone: 'warn' };
  if (!w.last_delivery) return { label: 'Waiting for the first event', tone: 'muted' };
  return { label: 'Working', tone: 'ok' };
}

export const VERIFY_SNIPPETS: { lang: string; code: string }[] = [
  {
    lang: 'Node.js',
    code: `import crypto from 'node:crypto';

// rawBody: the request body exactly as received (a string), before JSON.parse.
export function verify(rawBody, header, secret) {
  const t = header.match(/t=(\\d+)/)?.[1];
  const sigs = [...header.matchAll(/v1=([a-f0-9]{64})/g)].map((m) => m[1]);
  if (!t || Math.abs(Date.now() / 1000 - Number(t)) > 300) return false; // 5 minutes
  const expected = crypto.createHmac('sha256', secret).update(\`\${t}.\${rawBody}\`).digest('hex');
  return sigs.some((s) => crypto.timingSafeEqual(Buffer.from(s), Buffer.from(expected)));
}`,
  },
  {
    lang: 'PHP',
    code: `function verify(string $rawBody, string $header, string $secret): bool
{
    preg_match('/t=(\\d+)/', $header, $t);
    preg_match_all('/v1=([a-f0-9]{64})/', $header, $sigs);
    if (!$t || abs(time() - (int) $t[1]) > 300) return false; // 5 minutes
    $expected = hash_hmac('sha256', $t[1] . '.' . $rawBody, $secret);
    foreach ($sigs[1] as $sig) if (hash_equals($expected, $sig)) return true;
    return false;
}`,
  },
  {
    lang: 'Python',
    code: `import hashlib, hmac, re, time

def verify(raw_body: bytes, header: str, secret: str) -> bool:
    t = re.search(r"t=(\\d+)", header)
    sigs = re.findall(r"v1=([a-f0-9]{64})", header)
    if not t or abs(time.time() - int(t.group(1))) > 300:  # 5 minutes
        return False
    expected = hmac.new(secret.encode(), f"{t.group(1)}.".encode() + raw_body, hashlib.sha256).hexdigest()
    return any(hmac.compare_digest(expected, s) for s in sigs)`,
  },
];
