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

export interface PayLine {
  item_id: string | null;
  key: string;
  name: string;
  sars_code: string | null;
  amount_minor: number;
}
export interface Payslip {
  tax_year: number;
  periods: number;
  earnings: PayLine[];
  deductions: PayLine[];
  employer: PayLine[];
  gross_minor: number;
  taxable_minor: number;
  retirement_minor: number;
  paye_minor: number;
  uif_employee_minor: number;
  uif_employer_minor: number;
  sdl_minor: number;
  deductions_minor: number;
  net_minor: number;
  cost_minor: number;
  medical_credit_minor: number;
  hourly_rate_minor: number;
  notes: string[];
}

const fixedHolidays = [
  '01-01',
  '03-21',
  '04-27',
  '05-01',
  '06-16',
  '08-09',
  '09-24',
  '12-16',
  '12-25',
  '12-26',
];

/** A fixed South African public holiday, or the Monday after one that falls on a Sunday. */
function isHoliday(d: Date): boolean {
  const md = (x: Date) =>
    `${String(x.getMonth() + 1).padStart(2, '0')}-${String(x.getDate()).padStart(2, '0')}`;
  if (fixedHolidays.includes(md(d))) return true;
  const sunday = new Date(d.getFullYear(), d.getMonth(), d.getDate() - 1);
  return d.getDay() === 1 && fixedHolidays.includes(md(sunday));
}

/**
 * The next pay day on or after today, as YYYY-MM-DD: the company's day of the month, moved to the working day before
 * when it falls on a weekend or a fixed public holiday.
 */
export function nextPayDay(day: number, today = new Date()): string {
  const start = new Date(today.getFullYear(), today.getMonth(), today.getDate());
  for (let add = 0; add < 3; add++) {
    const y = today.getFullYear();
    const m = today.getMonth() + add;
    const d = new Date(y, m, Math.min(day, new Date(y, m + 1, 0).getDate()));
    while (d.getDay() === 0 || d.getDay() === 6 || isHoliday(d)) d.setDate(d.getDate() - 1);
    if (d >= start) {
      return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    }
  }
  return start.toISOString().slice(0, 10);
}
