<?php

declare(strict_types=1);

namespace App\Modules\Hq\Console;

use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Models\Package;
use App\Modules\Hq\Services\PackageService;
use App\Modules\Hq\Services\SignUpSettings;
use Illuminate\Console\Command;

/**
 * Three starting packages for testing (Sprint 57F), put on sale, with the free trial set up:
 * new sign-ups try Business for 30 days, then land on Starter unless they choose. HQ changes
 * prices and contents on the Packages page afterwards (each change is a new version). Packages
 * that already exist are left alone, so it is safe to run again. Never on production.
 */
final class CreateSamplePackages extends Command
{
    protected $signature = 'uwh:hq:sample-packages';

    protected $description = 'Create and publish the Starter, Growth and Business packages and set the 30-day trial (not on production; safe to run again)';

    /** @var array<string, array{name: string, description: string, modules: list<string>, features: list<string>, price: int, min: int, companies: int|null}> */
    private const PACKAGES = [
        'starter' => [
            'name' => 'Starter',
            'description' => 'One company: jobs, the shared inbox, chat, calendar, approvals, quotes and invoices, timesheets, expenses and leave.',
            'modules' => ['billing', 'time', 'expenses', 'leave'],
            'features' => [],
            'price' => 14900, 'min' => 3, 'companies' => 1,
        ],
        'growth' => [
            'name' => 'Growth',
            'description' => 'Up to three companies. Everything in Starter, plus the service desk, sales, buying, stock, equipment, documents and e-signatures, online bookings, contracts, staff records and field service.',
            'modules' => ['billing', 'time', 'expenses', 'leave', 'desk', 'sales', 'purchasing', 'stock', 'assets', 'documents', 'bookings', 'contracts', 'staff', 'field'],
            'features' => ['passkeys', 'whatsapp-credits'],
            'price' => 24900, 'min' => 5, 'companies' => 3,
        ],
        'business' => [
            'name' => 'Business',
            'description' => 'Any number of companies and every part of the hub: Growth plus accounting, payroll, compliance, construction sites, property, deliveries, client IT, OneDrive and Google Drive, and the developer API.',
            'modules' => ['billing', 'time', 'expenses', 'leave', 'desk', 'sales', 'purchasing', 'stock', 'assets', 'documents', 'bookings', 'contracts', 'staff', 'field',
                'accounting', 'payroll', 'compliance', 'site', 'property', 'delivery', 'devices', 'drives', 'developers'],
            'features' => ['passkeys', 'social-sign-in', 'whatsapp-credits'],
            'price' => 39900, 'min' => 10, 'companies' => null,
        ],
    ];

    public function handle(PackageService $packages, SignUpSettings $signUps): int
    {
        if ($this->laravel->isProduction()) {
            $this->error('Sample packages are never created on production. Make packages on the HQ Packages page.');

            return self::FAILURE;
        }
        $staff = HqStaff::query()->where('role', HqStaff::ROLE_OWNER)->orderBy('created_at')->first();
        if ($staff === null) {
            $this->error('There is no HQ owner yet to put the packages in the name of.');

            return self::FAILURE;
        }
        foreach (self::PACKAGES as $key => $p) {
            if (Package::query()->where('key', $key)->exists()) {
                $this->line("{$p['name']}: already there, left as it is.");

                continue;
            }
            $draft = $packages->create($staff, [
                'key' => $key, 'name' => $p['name'], 'description' => $p['description'], 'modules' => $p['modules'], 'features' => $p['features'],
                'price_per_seat_minor' => $p['price'], 'currency' => 'ZAR', 'min_seats' => $p['min'],
                'limits' => ['companies' => $p['companies'], 'people' => null], 'trial_days' => 30,
            ]);
            $packages->publish($draft);
            $this->line(sprintf('%s: on sale at R%s a person a month (at least %d people).', $p['name'], number_format($p['price'] / 100, 2, ',', ' '), $p['min']));
        }
        $signUps->save($staff, true, 'business', 'starter');
        $this->info('Free trial: new sign-ups try Business for 30 days, then move to Starter unless they choose.');

        return self::SUCCESS;
    }
}
