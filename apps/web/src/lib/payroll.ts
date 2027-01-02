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
  contact_name?: string | null;
  contact_phone?: string | null;
  contact_email?: string | null;
  sic7?: string | null;
  street?: string | null;
  suburb?: string | null;
  city?: string | null;
  postal_code?: string | null;
  needs_approval?: boolean;
  /** Set from 1 February while next year's SARS tables aren't loaded (and while pay uses last year's). */
  tax_tables_notice?: string | null;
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
  /** Sprint 54C: a change to where they're paid, waiting for a second person. */
  pending_bank?: {
    bank_name: string | null;
    last4: string | null;
    requested_at: string | null;
    mine: boolean;
  } | null;
  status: 'active' | 'left';
  has_home_address?: boolean;
  home_suburb?: string | null;
  home_city?: string | null;
  home_postal_code?: string | null;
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

/* Pay runs and payslips (Sprint 37C, ADR-0104). */

export type PayFrequency = 'monthly' | 'fortnightly' | 'weekly';

export interface PayRunSummary {
  id: string;
  company_id: string;
  frequency: PayFrequency;
  label: string;
  period_start: string;
  period_end: string;
  pay_date: string;
  status: 'draft' | 'finalised';
  number: number | null;
  gross_minor: number;
  paye_minor: number;
  uif_minor: number;
  sdl_minor: number;
  deductions_minor: number;
  employer_minor: number;
  net_minor: number;
  cost_minor: number;
  finalised_at: string | null;
  people: number;
  approval: 'waiting' | 'approved' | 'declined' | null;
}

export interface FromTimeAndLeave {
  hours: number | null;
  overtime_hours: number | null;
  unpaid_days: number | null;
  paid_leave: { name: string; days: number }[];
  waiting_weeks: string[];
  waiting_leave_days: number;
  linked: boolean;
}

export interface PayRunInputs {
  hours?: number;
  overtime_hours?: number;
  double_hours?: number;
  extras?: { item_id: string; amount_minor: number }[];
  from_time?: FromTimeAndLeave;
}

export interface PayRunLine {
  id: string;
  employee_id: string;
  employee_number: string;
  name: string;
  inputs: PayRunInputs;
  payslip: Payslip;
  gross_minor: number;
  net_minor: number;
  previous_net_minor: number | null;
}

export interface PayRunIssue {
  line_id: string;
  name: string;
  blocking: boolean;
  message: string;
}

export interface PayRun extends PayRunSummary {
  lines: PayRunLine[];
  issues: PayRunIssue[];
  needs_approval?: boolean;
  /** Batch C (ADR-0171): whether "Undo this pay run" is offered, or why not. */
  undo?: { allowed: boolean; reason: string | null } | null;
  payslips_sent_at?: string | null;
  bank_file_at?: string | null;
}

/** "80 h from timesheets, 5 h overtime · Annual leave 2 days" for a payslip row (Sprint 38C). */
export function timeSummary(f: FromTimeAndLeave | undefined): string | null {
  if (!f) return null;
  const n = (v: number) => String(Math.round(v * 100) / 100);
  const parts: string[] = [];
  if (f.linked && f.hours !== null) {
    parts.push(
      `${n(f.hours)} h from timesheets${f.overtime_hours ? `, ${n(f.overtime_hours)} h overtime` : ''}`,
    );
  }
  for (const l of f.paid_leave)
    parts.push(`${l.name} ${n(l.days)} ${l.days === 1 ? 'day' : 'days'}`);
  if (f.unpaid_days)
    parts.push(`Unpaid leave ${n(f.unpaid_days)} ${f.unpaid_days === 1 ? 'day' : 'days'}`);
  return parts.length ? parts.join(' · ') : null;
}

export interface MyPayslip {
  id: string;
  company: string;
  label: string;
  pay_date: string;
  gross_minor: number;
  net_minor: number;
  paye_minor: number;
}

export const frequencyLabels: Record<PayFrequency, string> = {
  monthly: 'Monthly',
  fortnightly: 'Every two weeks',
  weekly: 'Weekly',
};

export function usePayRuns(companyId: string) {
  return useQuery({
    queryKey: ['pay-runs', companyId],
    queryFn: async () =>
      (await getJson<{ data: PayRunSummary[] }>(`payroll/runs?company_id=${companyId}`)).data,
  });
}

export function usePayRun(id: string | null) {
  return useQuery({
    queryKey: ['pay-run', id],
    queryFn: async () => (await getJson<{ data: PayRun }>(`payroll/runs/${id}`)).data,
    enabled: Boolean(id),
  });
}

export function useMyPayslips() {
  return useQuery({
    queryKey: ['my-payslips'],
    queryFn: async () => (await getJson<{ data: MyPayslip[] }>('payroll/my-payslips')).data,
  });
}

export function usePayslip(id: string | null) {
  return useQuery({
    queryKey: ['payslip', id],
    queryFn: async () =>
      (
        await getJson<{
          data: { id: string; name: string; label: string; pay_date: string; payslip: Payslip };
        }>(`payroll/payslips/${id}`)
      ).data,
    enabled: Boolean(id),
  });
}

/** Who to sort out before paying: the blocking ones first. */
export function sortIssues(issues: PayRunIssue[]): PayRunIssue[] {
  return [...issues].sort((a, b) => Number(b.blocking) - Number(a.blocking));
}

/** The file name a downloaded payslip gets: safe characters only. */
export function payslipFileName(label: string, name: string): string {
  return `Payslip ${label} ${name}.pdf`.replace(/[^\p{L}\p{N} ._-]/gu, '');
}

/** When the EMP201 for a pay date is due: the 7th of the next month, or the working day before. */
export function emp201Due(payDate: string): string {
  const d = new Date(`${payDate}T00:00:00`);
  const due = new Date(d.getFullYear(), d.getMonth() + 1, 7);
  while (due.getDay() === 0 || due.getDay() === 6 || isHoliday(due)) due.setDate(due.getDate() - 1);
  return `${due.getFullYear()}-${String(due.getMonth() + 1).padStart(2, '0')}-${String(due.getDate()).padStart(2, '0')}`;
}

/* SARS and bank payments (Sprint 38A, ADR-0105). */

export interface Emp201Month {
  period: string;
  label: string;
  due_on: string;
  runs: { id: string; label: string; pay_date: string }[];
  paye_minor: number;
  sdl_minor: number;
  uif_minor: number;
  eti_minor: number;
  total_minor: number;
  references: { paye: string | null; sdl: string | null; uif: string | null };
  submitted: {
    prn: string | null;
    at: string | null;
    total_minor: number;
    difference_minor: number;
  } | null;
}

export interface BankFileSummary {
  count: number;
  total_minor: number;
  missing: string[];
  reference: string;
}

export function useEmp201(companyId: string) {
  return useQuery({
    queryKey: ['emp201', companyId],
    queryFn: async () =>
      (await getJson<{ data: Emp201Month[] }>(`payroll/emp201?company_id=${companyId}`)).data,
  });
}

export function useBankFile(runId: string, enabled: boolean) {
  return useQuery({
    queryKey: ['bank-file', runId],
    queryFn: async () =>
      (await getJson<{ data: BankFileSummary }>(`payroll/runs/${runId}/bank-file`)).data,
    enabled,
  });
}

/** Rands as eFiling wants them typed: digits and a decimal point, no spaces. */
export function efilingAmount(minor: number): string {
  return (minor / 100).toFixed(2);
}

/** A typed payment reference: trimmed, capitals, no spaces. */
export function cleanPrn(value: string): string {
  return value.replace(/\s+/g, '').toUpperCase();
}

/* EMP501 and tax certificates (Sprint 38B, ADR-0106). */

export interface Emp501Certificate {
  employee_id: string;
  employee_number: string;
  name: string;
  type: 'IRP5' | 'IT3(a)';
  certificate: string;
  gross_minor: number;
  paye_minor: number;
  uif_minor: number;
  sdl_minor: number;
  periods: number;
  problems: string[];
}

export interface Emp501 {
  year: number;
  kind: 'interim' | 'annual';
  period: string;
  from: string;
  to: string;
  label: string;
  due: string;
  employer_problems: string[];
  certificates: Emp501Certificate[];
  totals: { paye_minor: number; uif_minor: number; sdl_minor: number; total_minor: number };
  declared: { months: number; total_minor: number; difference_minor: number };
  ready: boolean;
}

export interface MyCertificate {
  employee_id: string;
  company: string;
  year: number;
  label: string;
  complete: boolean;
}

export function useEmp501(companyId: string, year: number, kind: 'interim' | 'annual') {
  return useQuery({
    queryKey: ['emp501', companyId, year, kind],
    queryFn: async () =>
      (
        await getJson<{ data: Emp501 }>(
          `payroll/emp501?company_id=${companyId}&year=${year}&kind=${kind}`,
        )
      ).data,
  });
}

export function useMyCertificates() {
  return useQuery({
    queryKey: ['my-certificates'],
    queryFn: async () =>
      (await getJson<{ data: MyCertificate[] }>('payroll/my-tax-certificates')).data,
  });
}

/** The tax year (ending in February) a date falls in, and the reconciliation that's next due. */
export function currentReconciliation(today = new Date()): {
  year: number;
  kind: 'interim' | 'annual';
} {
  const m = today.getMonth() + 1;
  const y = today.getFullYear();
  if (m === 9 || m === 10) return { year: y + 1, kind: 'interim' }; // March to August, due by 31 October
  return { year: m >= 11 ? y + 1 : y, kind: 'annual' }; // the year ending in February, due by 31 May
}
