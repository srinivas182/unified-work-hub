import { useState, type FormEvent } from 'react';
import { Button, Card } from '../../components/ui';
import { CustomFieldInputs } from '../../components/CustomFieldsForm';
import { customValue, readCustomFields } from '../../lib/customFields';
import { api, unwrap } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import type { CustomField } from '../../lib/jobs';
import { FormMessage } from '../auth/AuthLayout';

/** The job type's extra details on the job page: shown, and changed by people who may edit the job. */
export function JobFields({
  jobId,
  fields,
  values,
  canEdit,
  onSaved,
}: {
  jobId: string;
  fields: CustomField[];
  values: Record<string, unknown>;
  canEdit: boolean;
  onSaved: () => void;
}) {
  const [editing, setEditing] = useState(false);
  const form = useSubmit();
  if (fields.length === 0) return null;

  async function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const ok = await form.run(async () =>
      unwrap(
        await api.PATCH('/jobs/{job}', {
          params: { path: { job: jobId } },
          body: { custom_fields: readCustomFields(fields, new FormData(e.currentTarget)) } as never,
        }),
      ),
    );
    if (ok) {
      setEditing(false);
      onSaved();
    }
  }

  return (
    <Card
      title="Job details"
      actions={
        canEdit && !editing ? (
          <Button variant="ghost" onClick={() => setEditing(true)}>
            Change
          </Button>
        ) : null
      }
    >
      {editing ? (
        <form onSubmit={(e) => void save(e)} className="grid gap-3 sm:grid-cols-2">
          <CustomFieldInputs fields={fields} values={values} errors={form.fieldErrors} />
          <div className="flex gap-2 sm:col-span-2">
            <Button type="submit" loading={form.busy}>
              Save
            </Button>
            <Button type="button" variant="ghost" onClick={() => setEditing(false)}>
              Cancel
            </Button>
          </div>
          <FormMessage message={form.message} />
        </form>
      ) : (
        <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
          {fields.map((f) => (
            <div key={f.key} className="contents">
              <dt className="text-text-muted">{f.label}</dt>
              <dd>{customValue(f, values[f.key])}</dd>
            </div>
          ))}
        </dl>
      )}
    </Card>
  );
}
