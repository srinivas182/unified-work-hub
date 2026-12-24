import type { ApiClient } from '@uwh/api-client';
import { deductionLines, myPayslips, payslipFile, rands } from '../lib/payslips';
import { routeFor } from '../lib/push';

describe('payslips on the phone', () => {
  it('shows rands the South African way', () => {
    expect(rands(2144188)).toBe('R 21 441.88');
    expect(rands(5)).toBe('R 0.05');
    expect(rands(-150000)).toBe('-R 1 500.00');
  });

  it('lists PAYE and UIF before other deductions', () => {
    const lines = deductionLines({
      tax_year: 2027,
      earnings: [],
      deductions: [{ name: 'Pension fund', amount_minor: 187500 }],
      employer: [],
      gross_minor: 2500000,
      paye_minor: 338100,
      uif_employee_minor: 17712,
      uif_employer_minor: 17712,
      sdl_minor: 0,
      deductions_minor: 187500,
      net_minor: 1956688,
    });
    expect(lines.map((l) => l.name)).toEqual(['PAYE (income tax)', 'UIF', 'Pension fund']);
  });

  it('reads my payslips, and an empty list when offline', async () => {
    let asked = '';
    const api = {
      GET: async (path: string) => {
        asked = path;
        return { data: { data: [{ id: 'l1', label: 'January 2027', net_minor: 2144188 }] } };
      },
    } as unknown as ApiClient;
    expect((await myPayslips(api))[0]!.label).toBe('January 2027');
    expect(asked).toBe('/payroll/my-payslips');
    const offline = {
      GET: async () => Promise.reject(new Error('offline')),
    } as unknown as ApiClient;
    expect(await myPayslips(offline)).toEqual([]);
  });

  it('names the PDF safely and opens payslips from a notification', () => {
    expect(payslipFile('Week ending 22/01')).toBe('Payslip-Week-ending-2201.pdf');
    expect(routeFor({ type: 'payslip', url: 'https://g.example/my-payslips' })).toBe('/payslips');
    expect(routeFor({ type: 'payslip', url: 'https://evil.example/x' })).toBeNull();
  });
});
