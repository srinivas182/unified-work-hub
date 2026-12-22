import { formatMoney } from './approvals';
import type { CustomField } from './jobs';

/** Reads the inputs back into API values. */
export function readCustomFields(fields: CustomField[], data: FormData): Record<string, unknown> {
  const out: Record<string, unknown> = {};
  for (const f of fields) {
    const raw = data.get(`custom.${f.key}`);
    if (f.type === 'checkbox') {
      out[f.key] = raw === 'on';
      continue;
    }
    const text = typeof raw === 'string' ? raw.trim() : '';
    if (text === '') {
      out[f.key] = null;
    } else if (f.type === 'money') {
      out[f.key] = Math.round(
        Number(
          text
            .replace(/[^\d.,]/g, '')
            .replace(/\s/g, '')
            .replace(',', '.'),
        ) * 100,
      );
    } else if (f.type === 'number') {
      out[f.key] = Number(text.replace(',', '.'));
    } else {
      out[f.key] = text;
    }
  }
  return out;
}

/** Read-only display. */
export function customValue(f: CustomField, v: unknown): string {
  if (v === undefined || v === null || v === '') return '–';
  if (f.type === 'money' && typeof v === 'number') return formatMoney(v);
  if (f.type === 'checkbox') return v ? 'Yes' : 'No';
  return String(v);
}
