import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';

/* Payroll (Sprint 37, ADR-0102). */

export type PayKind = 'earning' | 'deduction' | 'employer';

export interface PayItem {
  id: string;
  key: string;
  kind: PayKind;
  name: string;
  sars_code: string | null;
  taxable_bp: number;
  uif: boolean;
  reduces_tax: boolean;
  calc: 'fixed' | 'percent';
  system: boolean;
  archived: boolean;
}

export interface PaySettings {
  pay_day: number;
  paye_reference: string | null;
  uif_reference: string | null;
  sdl_reference: string | null;
  sdl: 'auto' | 'yes' | 'no';
}

export interface PayEmployee {
  id: string;
  staff_record_id: string;
  employee_number: string;
  name: string;
  job_title: string;
  basis: 'salary' | 'hourly';
  frequency: 'monthly' | 'fortnightly' | 'weekly';
  salary_minor: number | null;
  hourly_rate_minor: number | null;
  hours_per_week: number;
  has_tax_number: boolean;
  id_last4: string | null;
  date_of_birth: string | null;
  medical_members: number;
  bank: string | null;
  bank_name: string | null;
  bank_last4: string | null;
  bank_branch: string | null;
  bank_account_type: string | null;
  status: 'active' | 'left';
  missing: string[];
  items?: {
    item_id: string;
    name: string;
    kind: PayKind;
    amount_minor: number | null;
    percent_bp: number | null;
  }[];
}

export const banks: Record<string, string> = {
  absa: 'Absa',
  capitec: 'Capitec',
  fnb: 'FNB',
  nedbank: 'Nedbank',
  standard_bank: 'Standard Bank',
  discovery: 'Discovery Bank',
  investec: 'Investec',
  tymebank: 'TymeBank',
  african_bank: 'African Bank',
  bidvest: 'Bidvest Bank',
  other: 'Another bank',
};

const q = (companyId: string) => new URLSearchParams({ company_id: companyId }).toString();

export function usePayItems(companyId: string) {
  return useQuery({
    queryKey: ['pay-items', companyId],
    queryFn: async () => (await getJson<{ data: PayItem[] }>(`payroll/items?${q(companyId)}`)).data,
  });
}

export function usePaySettings(companyId: string) {
  return useQuery({
    queryKey: ['pay-settings', companyId],
    queryFn: async () =>
      (await getJson<{ data: PaySettings }>(`payroll/settings?${q(companyId)}`)).data,
  });
}

export function usePayEmployees(companyId: string) {
  return useQuery({
    queryKey: ['pay-employees', companyId],
    queryFn: async () =>
      (
        await getJson<{
          data: {
            employees: PayEmployee[];
            not_on_payroll: { id: string; name: string; job_title: string }[];
          };
        }>(`payroll/employees?${q(companyId)}`)
      ).data,
  });
}

export function usePayEmployee(id: string | null) {
  return useQuery({
    queryKey: ['pay-employee', id],
    queryFn: async () => (await getJson<{ data: PayEmployee }>(`payroll/employees/${id}`)).data,
    enabled: id !== null,
  });
}

/** "R 25 000.00 a month", "R 65.00 an hour". */
export function payLine(
  e: Pick<PayEmployee, 'basis' | 'salary_minor' | 'hourly_rate_minor'>,
  money: (m: number) => string,
): string {
  return e.basis === 'salary'
    ? `${money(e.salary_minor ?? 0)} a month`
    : `${money(e.hourly_rate_minor ?? 0)} an hour`;
}

/** Rands typed as "25 000" or "25000,50" to cents. */
export function toMinor(value: string): number | null {
  const v = value.replace(/\s/g, '').replace(',', '.');
  if (v === '' || !/^\d+(\.\d{1,2})?$/.test(v)) return null;
  return Math.round(Number(v) * 100);
}
