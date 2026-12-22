import { createContext, useContext } from 'react';
import { conditionFields } from './steps';

/** Condition fields for the builder: the standard ones plus the custom fields of the company's job types. */
export const ConditionFieldsContext = createContext(conditionFields);

export function useConditionFields() {
  return useContext(ConditionFieldsContext);
}
