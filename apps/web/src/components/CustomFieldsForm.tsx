import type { CustomField } from '../lib/jobs';

const input = 'min-h-11 rounded-md border border-border bg-surface px-3 text-sm font-normal';

/** Inputs for a job type's custom fields. Money is typed in rand and sent in cents. */
export function CustomFieldInputs({
  fields,
  values,
  errors,
}: {
  fields: CustomField[];
  values?: Record<string, unknown>;
  errors?: Record<string, string | undefined>;
}) {
  return (
    <>
      {fields.map((f) => {
        const name = `custom.${f.key}`;
        const v = values?.[f.key];
        const err = errors?.[`custom_fields.${f.key}`];
        const label = `${f.label}${f.required ? '' : ' (optional)'}`;
        return (
          <label
            key={f.key}
            className={`flex flex-col gap-1.5 text-sm font-semibold ${f.type === 'long_text' ? 'sm:col-span-2' : ''}`}
          >
            {f.type === 'checkbox' ? (
              <span className="flex items-center gap-2 font-normal">
                <input type="checkbox" name={name} defaultChecked={v === true} /> {f.label}
              </span>
            ) : (
              label
            )}
            {f.type === 'select' ? (
              <select
                name={name}
                className={input}
                defaultValue={typeof v === 'string' ? v : ''}
                required={f.required}
              >
                <option value="">Choose…</option>
                {f.options?.map((o) => (
                  <option key={o}>{o}</option>
                ))}
              </select>
            ) : f.type === 'long_text' ? (
              <textarea
                name={name}
                rows={3}
                className={`${input} py-2`}
                defaultValue={typeof v === 'string' ? v : ''}
              />
            ) : f.type === 'checkbox' ? null : (
              <input
                name={name}
                className={input}
                required={f.required}
                type={
                  f.type === 'date'
                    ? 'date'
                    : f.type === 'email'
                      ? 'email'
                      : f.type === 'phone'
                        ? 'tel'
                        : 'text'
                }
                inputMode={f.type === 'number' || f.type === 'money' ? 'decimal' : undefined}
                placeholder={f.type === 'money' ? '185 000' : undefined}
                defaultValue={
                  f.type === 'money' && typeof v === 'number'
                    ? String(v / 100)
                    : v === undefined || v === null
                      ? ''
                      : String(v)
                }
              />
            )}
            {f.help ? <span className="text-xs font-normal text-text-muted">{f.help}</span> : null}
            {err ? (
              <span role="alert" className="text-xs font-semibold text-danger">
                {err}
              </span>
            ) : null}
          </label>
        );
      })}
    </>
  );
}
