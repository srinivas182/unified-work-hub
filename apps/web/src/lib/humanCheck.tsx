import { useState, type ReactNode } from 'react';
import type { ApiProblem } from '@uwh/api-client';
import { HumanCheck } from '../components/HumanCheck';

/**
 * Public forms (Sprint 54B, ADR-0152): when the server asks for the human
 * check, show Cloudflare's box; its token goes with the next try. Nothing
 * shows until then, and nothing at all while HQ hasn't set the keys.
 */
export function useHumanCheck(form: { code?: string; problem?: ApiProblem }): {
  body: { human_check?: string };
  widget: ReactNode;
  waiting: boolean;
} {
  const [token, setToken] = useState('');
  const siteKey = form.code === 'human-check' ? form.problem?.site_key : undefined;
  return {
    body: token ? { human_check: token } : {},
    widget: siteKey ? <HumanCheck siteKey={siteKey} onToken={setToken} /> : null,
    waiting: Boolean(siteKey) && !token,
  };
}
