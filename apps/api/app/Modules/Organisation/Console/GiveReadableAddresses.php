<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Console;

use App\Modules\Inbox\Contracts\ForwardingAddresses;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\Domain;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Console\Command;

/**
 * Gives every existing workspace and company its readable email address (Sprint 57D); new ones get
 * theirs when they're created. An older token address is kept working and the readable one becomes
 * the address people see. Safe to run again.
 */
final class GiveReadableAddresses extends Command
{
    protected $signature = 'uwh:inbox:readable-addresses';

    protected $description = 'Give every workspace and company its readable email address (gatsheni-holdings@in.…); safe to run again';

    public function handle(ForwardingAddresses $addresses, TenantContextManager $tenancy): int
    {
        $suffix = '.'.config('uwh.platform_domain');
        $domains = Domain::query()->where('kind', Domain::KIND_PLATFORM)->where('is_primary', true)
            ->where('status', Domain::STATUS_ACTIVE)->orderBy('group_id')->get();
        $count = 0;
        foreach ($domains as $domain) {
            if (! str_ends_with($domain->host, $suffix)) {
                continue;
            }
            $slug = substr($domain->host, 0, -strlen($suffix));
            $name = 'Group email';
            if ($domain->company_id !== null) {
                $company = $tenancy->run(new TenantContext($domain->group_id, [$domain->company_id]), fn (): ?Company => Company::query()->find($domain->company_id));
                if ($company === null || $company->archived_at !== null) {
                    continue;
                }
                $name = $company->name.' email';
            }
            $this->line($addresses->ensure($domain->group_id, $domain->company_id, $slug, $name));
            $count++;
        }
        $this->info("{$count} addresses ready.");

        return self::SUCCESS;
    }
}
