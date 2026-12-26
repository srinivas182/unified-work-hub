<?php

declare(strict_types=1);

namespace App\Modules\Identity\Console;

use App\Modules\Identity\Models\GroupPolicy;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Organisation\Data\GroupSummary;
use App\Modules\Organisation\Data\NewGroup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * A synthetic workspace for load tests (tests/load). Never on production:
 * every address uses the reserved .invalid domain, so no email can go out.
 */
final class CreateLoadTestWorkspace extends Command
{
    protected $signature = 'uwh:load-test-workspace {--people=200 : Staff accounts to create} {--json : One line of JSON for the load-test pipeline}';

    protected $description = 'Create a synthetic workspace with many people for load testing (not on production)';

    public function handle(Organisations $organisations): int
    {
        if ($this->laravel->isProduction()) {
            $this->error('Load-test data is never created on production.');

            return self::FAILURE;
        }

        $people = max(1, min(5000, (int) $this->option('people')));
        $password = Str::password(20, symbols: false);
        $hash = Hash::make($password);
        $tag = now()->format('YmdHis');

        /** @var GroupSummary $group */
        $group = $organisations->createGroup(new NewGroup("Load Test {$tag}", "Load Test {$tag}"), function (GroupSummary $group) use ($people, $hash, $tag): GroupSummary {
            GroupPolicy::create(['require_two_factor' => false]);
            $companyIds = array_keys($group->companies);
            foreach (range(0, $people) as $i) {
                $user = User::query()->forceCreate([
                    'id' => (string) Str::uuid7(),
                    'name' => $i === 0 ? 'Load Test Owner' : "Load Test Person {$i}",
                    'email' => "loadtest-{$tag}-{$i}@example.invalid",
                    'password' => $hash,
                    'email_verified_at' => now(),
                ]);
                Membership::create([
                    'user_id' => $user->id,
                    'company_id' => $i === 0 ? null : $companyIds[$i % count($companyIds)],
                    'role' => $i === 0 ? Membership::ROLE_GROUP_OWNER : Membership::ROLE_STAFF,
                ]);
            }

            return $group;
        });

        if ((bool) $this->option('json')) {
            // Sprint 51: read by the load-test workflow, which masks the password in its log.
            $this->line(json_encode(['base_url' => "https://{$group->primaryHost}", 'prefix' => "loadtest-{$tag}-", 'people' => $people, 'password' => $password], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }
        $this->info("Workspace: https://{$group->primaryHost}");
        $this->info("Accounts: loadtest-{$tag}-0@example.invalid (owner) to loadtest-{$tag}-{$people}@example.invalid");
        $this->info("Password for all of them: {$password}");

        return self::SUCCESS;
    }
}
