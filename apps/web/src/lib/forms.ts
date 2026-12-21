import { useState } from 'react';
import { asProblem, problemCode, type ApiProblem } from '@uwh/api-client';

export interface FormState {
  busy: boolean;
  /** Message for the whole form (problem detail). */
  message?: string;
  /** First message per field, from validation problems. */
  fieldErrors: Record<string, string>;
  problem?: ApiProblem;
}

/**
 * Runs a form submission and turns API problem details into messages the
 * form can show next to each field.
 */
export function useSubmit() {
  const [state, setState] = useState<FormState>({ busy: false, fieldErrors: {} });

  async function run<T>(action: () => Promise<T>): Promise<T | undefined> {
    setState({ busy: true, fieldErrors: {} });
    try {
      const result = await action();
      setState({ busy: false, fieldErrors: {} });
      return result;
    } catch (error) {
      const problem = asProblem(error);
      const fieldErrors = Object.fromEntries(
        Object.entries(problem?.errors ?? {}).map(([field, messages]) => [
          field,
          messages[0] ?? '',
        ]),
      );
      setState({
        busy: false,
        fieldErrors,
        ...(problem ? { problem } : {}),
        message:
          Object.keys(fieldErrors).length > 0
            ? undefined
            : (problem?.detail ?? 'Something went wrong. Please try again.'),
      } as FormState);
      return undefined;
    }
  }

  return { ...state, code: problemCode(state.problem), run };
}

/** Reads a form field as a trimmed string. */
export function field(form: FormData, name: string): string {
  const value = form.get(name);
  return typeof value === 'string' ? value.trim() : '';
}
