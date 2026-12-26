<?php

declare(strict_types=1);

namespace App\Modules\Platform\Console;

use App\Support\Security\TenantEncrypted;
use App\Support\Security\TenantKeys;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Moves encrypted values onto each workspace's current data key (Sprint 54C,
 * ADR-0153): values written with the old app-wide key, and, with --rotate,
 * everything after a new key version is made. Safe to run again; it only
 * rewrites values not yet on the current version. See
 * docs/operations/encryption-keys.md.
 */
final class ReencryptData extends Command
{
    /** Workspace tables and the columns encrypted with TenantEncrypted. */
    public const FIELDS = [
        'pay_employees' => ['tax_number', 'id_number', 'bank_account', 'home_street', 'pending_bank'],
        'purchasing_supplier_bank_accounts' => ['account_number'],
        'inbox_mailboxes' => ['credentials', 'sync_cursor'],
        'integration_connections' => ['credentials'],
        'calendar_connections' => ['credentials', 'sync_cursor'],
        'drive_connections' => ['credentials'],
        'acc_sync_connections' => ['refresh_token'],
        'acc_bank_feeds' => ['refresh_token'],
        'sso_settings' => ['client_secret'],
    ];

    protected $signature = 'security:reencrypt {--rotate : Make a new data key version first} {--group=* : Only these workspaces}';

    protected $description = 'Re-encrypt workspace secrets with each workspace’s current data key';

    public function handle(TenantContextManager $tenancy, TenantKeys $keys): int
    {
        if (! TenantKeys::enabled()) {
            $this->error('UWH_DATA_KEK is not set: nothing to do.');

            return self::FAILURE;
        }
        $groups = $this->option('group') !== [] ? array_map('strval', (array) $this->option('group'))
            : DB::table('domains')->distinct()->pluck('group_id')->map(fn ($g): string => (string) $g)->all();
        $total = 0;
        foreach ($groups as $group) {
            if ($this->option('rotate')) {
                $keys->rotate($group);
            }
            $current = $keys->current($group)['version'];
            $companies = array_values(array_map('strval', $tenancy->run(new TenantContext($group), fn (): array => DB::table('companies')->pluck('id')->all())));
            $done = $tenancy->run(new TenantContext($group, $companies), fn (): int => $this->reencryptGroup($group, $current));
            $this->line("{$group}: {$done} values moved to key version {$current}.");
            $total += $done;
        }
        $this->info("Re-encrypted {$total} values in ".count($groups).' workspaces.');

        return self::SUCCESS;
    }

    private function reencryptGroup(string $group, int $current): int
    {
        $count = 0;
        foreach (self::FIELDS as $table => $columns) {
            if (! DB::getSchemaBuilder()->hasTable($table)) {
                continue;
            }
            DB::table($table)->where('group_id', $group)->orderBy('id')->select(['id', ...$columns])
                ->chunk(200, function ($rows) use ($table, $columns, $group, $current, &$count): void {
                    foreach ($rows as $row) {
                        $changes = [];
                        foreach ($columns as $column) {
                            $stored = $row->{$column};
                            if (! is_string($stored) || TenantEncrypted::versionOf($stored) === $current) {
                                continue;
                            }
                            $plain = str_starts_with($stored, 'tk1:') ? TenantEncrypted::decrypt($stored, $group) : Crypt::decryptString($stored);
                            $changes[$column] = TenantEncrypted::encrypt($plain, $group);
                        }
                        if ($changes !== []) {
                            DB::table($table)->where('id', $row->id)->update($changes);
                            $count += count($changes);
                        }
                    }
                });
        }

        return $count;
    }
}
