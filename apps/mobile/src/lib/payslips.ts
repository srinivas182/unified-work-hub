import type { ApiClient } from '@uwh/api-client';

/* My payslips on the phone (Sprint 37C, ADR-0104). */

export interface PayslipRow {
  id: string;
  company: string;
  label: string;
  pay_date: string;
  gross_minor: number;
  net_minor: number;
  paye_minor: number;
}

export interface PayLine {
  name: string;
  amount_minor: number;
}

export interface Payslip {
  tax_year: number;
  earnings: PayLine[];
  deductions: PayLine[];
  employer: PayLine[];
  gross_minor: number;
  paye_minor: number;
  uif_employee_minor: number;
  uif_employer_minor: number;
  sdl_minor: number;
  deductions_minor: number;
  net_minor: number;
}

export interface PayslipDetail {
  id: string;
  name: string;
  label: string;
  pay_date: string;
  payslip: Payslip;
}

export async function myPayslips(api: ApiClient): Promise<PayslipRow[]> {
  const { data } = await api
    .GET('/payroll/my-payslips' as never)
    .catch(() => ({ data: undefined }));
  return (data as unknown as { data?: PayslipRow[] } | undefined)?.data ?? [];
}

export async function payslip(api: ApiClient, id: string): Promise<PayslipDetail | null> {
  const { data } = await api
    .GET(`/payroll/payslips/${id}` as never)
    .catch(() => ({ data: undefined }));
  return (data as unknown as { data?: PayslipDetail } | undefined)?.data ?? null;
}

/** 2144188 → "R 21 441.88". */
export function rands(minor: number): string {
  const sign = minor < 0 ? '-' : '';
  const [whole, cents] = (Math.abs(minor) / 100).toFixed(2).split('.');
  return `${sign}R ${whole!.replace(/\B(?=(\d{3})+(?!\d))/g, ' ')}.${cents}`;
}

/** The deductions a payslip shows, PAYE and UIF first. */
export function deductionLines(s: Payslip): PayLine[] {
  return [
    { name: 'PAYE (income tax)', amount_minor: s.paye_minor },
    { name: 'UIF', amount_minor: s.uif_employee_minor },
    ...s.deductions,
  ];
}

/** A safe file name for a saved payslip. */
export function payslipFile(label: string): string {
  return `Payslip ${label}.pdf`.replace(/[^\p{L}\p{N} ._-]/gu, '').replace(/ /g, '-');
}
