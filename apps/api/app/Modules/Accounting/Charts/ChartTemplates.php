<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Charts;

/**
 * Starting charts of accounts for South African small businesses, by industry (Sprint 32A).
 *
 * Every chart shares one base so reports, VAT and consolidation work the same
 * everywhere; an industry adds the accounts its owners look for. Codes follow
 * the usual grouping: 1 assets, 2 liabilities, 3 equity, 4 income, 5 cost of
 * sales, 6 expenses. Accounts with a system key are the ones the platform
 * posts to by itself; they can be renamed but not removed.
 *
 * @phpstan-type Row array{0: string, 1: string, 2: string, 3: string, 4?: string|null, 5?: string|null}
 */
final class ChartTemplates
{
    /** @var array<string, array{name: string, blurb: string}> */
    public const INDUSTRIES = [
        'services' => ['name' => 'Services', 'blurb' => 'Most service businesses: IT, cleaning, repairs, consulting.'],
        'construction' => ['name' => 'Construction and trades', 'blurb' => 'Contract income, variations, retentions, materials, plant hire and subcontractors.'],
        'professional' => ['name' => 'Professional services', 'blurb' => 'Fees, disbursements, indemnity insurance and memberships.'],
        'property' => ['name' => 'Property', 'blurb' => 'Rent, recoveries, management fees, tenant deposits, rates and taxes.'],
        'logistics' => ['name' => 'Transport and logistics', 'blurb' => 'Delivery income, fuel, tolls, vehicle maintenance and drivers.'],
        'trading' => ['name' => 'Trading and retail', 'blurb' => 'Sales of goods, stock and cost of goods sold.'],
    ];

    /**
     * code, name, type, subtype, system key, plain description
     *
     * @var list<Row>
     */
    private const BASE = [
        ['1000', 'Bank', 'asset', 'bank', 'bank', 'Your main business bank account.'],
        ['1050', 'Petty cash', 'asset', 'bank', null, 'Cash kept at the office.'],
        ['1100', 'Debtors', 'asset', 'receivable', 'debtors', 'What clients owe you. Invoices add to it; payments take from it.'],
        ['1150', 'Staff loans', 'asset', 'current_asset', null, 'Money lent to staff.'],
        ['1200', 'VAT paid (input)', 'asset', 'vat', 'vat_input', 'VAT on what you buy, claimed back from SARS.'],
        ['1300', 'Prepayments', 'asset', 'current_asset', null, 'Paid in advance, like a year’s insurance.'],
        ['1500', 'Equipment', 'asset', 'fixed_asset', null, 'Tools and machines you keep for more than a year.'],
        ['1510', 'Vehicles', 'asset', 'fixed_asset', null, null],
        ['1520', 'Computer equipment', 'asset', 'fixed_asset', null, null],
        ['1590', 'Accumulated depreciation', 'asset', 'fixed_asset', null, 'How much of your equipment’s value has been used up.'],
        ['1600', 'Loans to group companies', 'asset', 'non_current_asset', 'intercompany_receivable', 'Money other companies in your group owe this one.'],
        ['2000', 'Creditors', 'liability', 'payable', 'creditors', 'What you owe suppliers. Supplier invoices add to it; paying them takes from it.'],
        ['2100', 'Credit card', 'liability', 'current_liability', null, null],
        ['2200', 'VAT charged (output)', 'liability', 'vat', 'vat_output', 'VAT on your sales, paid over to SARS.'],
        ['2250', 'VAT owed to SARS', 'liability', 'vat', 'vat_control', 'VAT returns move the balance here until it’s paid.'],
        ['2300', 'PAYE, UIF and SDL owed', 'liability', 'payroll', 'payroll_taxes', 'Payroll taxes held for SARS until the EMP201 is paid.'],
        ['2350', 'Salaries owed', 'liability', 'payroll', 'salaries_payable', 'Net pay owed to staff until it is paid.'],
        ['2360', 'Payroll deductions owed', 'liability', 'payroll', 'payroll_deductions', 'Pension, medical aid and other amounts taken from pay, owed to the funds until paid.'],
        ['2400', 'Accruals', 'liability', 'current_liability', null, 'Costs you’ve had but not been billed for yet.'],
        ['2500', 'Loans', 'liability', 'non_current_liability', null, null],
        ['2600', 'Loans from group companies', 'liability', 'non_current_liability', 'intercompany_payable', 'Money this company owes other companies in your group.'],
        ['2700', 'Client deposits', 'liability', 'current_liability', null, 'Money clients paid before the work was done.'],
        ['3000', 'Owner’s capital', 'equity', 'equity', null, 'What the owners put in.'],
        ['3100', 'Retained earnings', 'equity', 'retained_earnings', 'retained_earnings', 'Profit kept in the business from past years. Worked out for you.'],
        ['3200', 'Drawings and dividends', 'equity', 'equity', null, 'What the owners took out.'],
        ['3900', 'Opening balances', 'equity', 'equity', 'opening_balance', 'Balances brought in when you started the books here.'],
        ['4000', 'Sales', 'income', 'sales', 'sales', 'Income from invoices, unless an item says otherwise.'],
        ['4100', 'Other income', 'income', 'other_income', null, null],
        ['4200', 'Interest received', 'income', 'other_income', null, null],
        ['5000', 'Cost of sales', 'expense', 'cost_of_sales', 'purchases', 'What you spend to deliver the work. Supplier invoices land here unless a supplier says otherwise.'],
        ['5100', 'Subcontractors', 'expense', 'cost_of_sales', null, null],
        ['5200', 'Materials', 'expense', 'cost_of_sales', null, null],
        ['6000', 'Accounting fees', 'expense', 'expense', null, null],
        ['6050', 'Advertising and marketing', 'expense', 'expense', null, null],
        ['6100', 'Bank charges', 'expense', 'expense', 'bank_charges', null],
        ['6150', 'Cleaning', 'expense', 'expense', null, null],
        ['6200', 'Computer and software', 'expense', 'expense', null, null],
        ['6250', 'Depreciation', 'expense', 'expense', null, null],
        ['6300', 'Insurance', 'expense', 'expense', null, null],
        ['6350', 'Interest paid', 'expense', 'other_expense', null, null],
        ['6400', 'Legal fees', 'expense', 'expense', null, null],
        ['6450', 'Motor vehicles and fuel', 'expense', 'expense', null, null],
        ['6500', 'Rent', 'expense', 'expense', null, null],
        ['6550', 'Repairs and maintenance', 'expense', 'expense', null, null],
        ['6600', 'Salaries and wages', 'expense', 'expense', 'salaries', 'Gross pay and the employer’s UIF and SDL.'],
        ['6650', 'Telephone and internet', 'expense', 'expense', null, null],
        ['6700', 'Travel', 'expense', 'expense', null, null],
        ['6750', 'Electricity and water', 'expense', 'expense', null, null],
        ['6800', 'Printing and stationery', 'expense', 'expense', null, null],
        ['6850', 'Staff welfare', 'expense', 'expense', null, null],
        ['6900', 'General expenses', 'expense', 'expense', null, null],
        ['6990', 'Rounding', 'expense', 'other_expense', 'rounding', 'Cents left over from rounding VAT.'],
    ];

    /** @var array<string, list<Row>> */
    private const EXTRA = [
        'services' => [],
        'construction' => [
            ['1160', 'Retentions owed to us', 'asset', 'current_asset', null, 'Amounts clients hold back until the work is signed off.'],
            ['1410', 'Work in progress', 'asset', 'stock', null, 'Work done on contracts not yet invoiced.'],
            ['4010', 'Contract income', 'income', 'sales', null, null],
            ['4020', 'Variations', 'income', 'sales', null, 'Extra work agreed after the contract.'],
            ['2710', 'Retentions we hold', 'liability', 'current_liability', null, 'Amounts held back from subcontractors.'],
            ['5110', 'Plant hire', 'expense', 'cost_of_sales', null, null],
            ['5120', 'Site costs', 'expense', 'cost_of_sales', null, null],
        ],
        'professional' => [
            ['4010', 'Fees', 'income', 'sales', null, null],
            ['4020', 'Disbursements recovered', 'income', 'sales', null, 'Costs paid for clients and billed back.'],
            ['6410', 'Professional indemnity insurance', 'expense', 'expense', null, null],
            ['6420', 'Memberships and CPD', 'expense', 'expense', null, null],
        ],
        'property' => [
            ['4010', 'Rental income', 'income', 'sales', null, null],
            ['4020', 'Recoveries (utilities)', 'income', 'sales', null, 'Electricity and water billed to tenants.'],
            ['4030', 'Management fees', 'income', 'sales', null, null],
            ['2720', 'Tenant deposits held', 'liability', 'current_liability', null, 'Deposits owed back to tenants when they leave.'],
            ['5130', 'Rates and taxes', 'expense', 'cost_of_sales', null, null],
        ],
        'logistics' => [
            ['4010', 'Delivery income', 'income', 'sales', null, null],
            ['5140', 'Fuel', 'expense', 'cost_of_sales', null, null],
            ['5150', 'Tolls', 'expense', 'cost_of_sales', null, null],
            ['5160', 'Vehicle maintenance', 'expense', 'cost_of_sales', null, null],
            ['5170', 'Drivers’ costs', 'expense', 'cost_of_sales', null, null],
        ],
        'trading' => [
            ['1400', 'Stock', 'asset', 'stock', 'stock', 'Goods you hold to sell.'],
            ['4010', 'Sales of goods', 'income', 'sales', null, null],
            ['5180', 'Stock adjustments', 'expense', 'cost_of_sales', null, 'Stock lost, damaged or counted short.'],
        ],
    ];

    /**
     * The accounts a new chart starts with, sorted by code.
     *
     * @return list<array{code: string, name: string, type: string, subtype: string, system_key: string|null, description: string|null, intercompany: bool}>
     */
    public static function accounts(string $industry): array
    {
        if (! isset(self::INDUSTRIES[$industry])) {
            throw new \InvalidArgumentException("Unknown industry {$industry}.");
        }
        $rows = [];
        foreach ([...self::BASE, ...self::EXTRA[$industry]] as $row) {
            $rows[$row[0]] = [
                'code' => $row[0], 'name' => $row[1], 'type' => $row[2], 'subtype' => $row[3],
                'system_key' => $row[4] ?? null, 'description' => $row[5] ?? null,
                'intercompany' => in_array($row[4] ?? null, ['intercompany_receivable', 'intercompany_payable'], true),
            ];
        }
        ksort($rows, SORT_STRING);

        return array_values($rows);
    }

    /**
     * System keys every chart must keep.
     *
     * @return list<string>
     */
    public static function systemKeys(): array
    {
        return array_values(array_filter(array_map(static fn (array $r): ?string => $r[4] ?? null, self::BASE)));
    }
}
