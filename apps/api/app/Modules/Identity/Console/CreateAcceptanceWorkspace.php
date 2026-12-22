<?php

declare(strict_types=1);

namespace App\Modules\Identity\Console;

use App\Modules\Identity\Models\GroupPolicy;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Organisation\Data\GroupSummary;
use App\Modules\Organisation\Data\NewGroup;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Muzi's companies on staging for the acceptance walkthroughs (Sprint 18).
 *
 * Creates Gatsheni Holdings with Ekasi iT Solutions and Julocode, their
 * people (sample names), then sets everything up through the real API as
 * the people who would do it: industry packs, Gatsheni's approval limits,
 * time targets, the group inbox and routing, clients and a few jobs. Going
 * through the API means the walkthrough data obeys the same rules as live use.
 *
 * Never on production. Sample people use the reserved .invalid domain, so no
 * email reaches anyone; only the owner's address (--owner-email) is real.
 */
final class CreateAcceptanceWorkspace extends Command
{
    protected $signature = 'uwh:acceptance-workspace
        {--owner-email= : Muzi\'s real email address (otherwise a sample address)}
        {--name=Gatsheni Holdings : Group name}';

    protected $description = 'Set up Gatsheni Holdings, Ekasi and Julocode on staging for the acceptance walkthroughs (not on production)';

    private string $host = '';

    /** @var array<string, string> name => access token */
    private array $tokens = [];

    public function handle(Organisations $organisations, HttpKernel $kernel, TenantContextManager $tenancy): int
    {
        if ($this->laravel->isProduction()) {
            $this->error('Acceptance data is never created on production.');

            return self::FAILURE;
        }
        $password = Str::password(20, symbols: false);
        $hash = Hash::make($password);
        $tag = now()->format('His');
        $ownerEmail = (string) ($this->option('owner-email') ?: "muzi-{$tag}@example.invalid");
        $people = [
            ['Muzi', $ownerEmail, null, Membership::ROLE_GROUP_OWNER],
            ['Lerato Nkosi', null, 'Ekasi iT Solutions', 'company_owner'],
            ['Sipho Dube', null, 'Ekasi iT Solutions', 'supervisor'],
            ['Thabo Khumalo', null, 'Ekasi iT Solutions', 'staff'],
            ['Nomsa Mahlangu', null, 'Ekasi iT Solutions', 'staff'],
            ['Zanele Mokoena', null, 'Ekasi iT Solutions', 'finance'],
            ['Ayanda Zulu', null, 'Julocode', 'company_owner'],
            ['Kagiso Molefe', null, 'Julocode', 'job_lead'],
            ['Lindiwe Sithole', null, 'Julocode', 'staff'],
            ['Bongani Ndlovu', null, 'Julocode', 'staff'],
        ];

        /** @var array{group: GroupSummary, owner: User} $made */
        $made = $organisations->createGroup(new NewGroup((string) $this->option('name'), (string) $this->option('name')), function (GroupSummary $group) use ($people, $hash): array {
            GroupPolicy::create(['require_two_factor' => false]);
            [$name, $email] = $people[0];
            $owner = User::query()->forceCreate(['id' => (string) Str::uuid7(), 'name' => $name, 'email' => $email, 'password' => $hash, 'email_verified_at' => now()]);
            Membership::create(['user_id' => $owner->id, 'company_id' => null, 'role' => Membership::ROLE_GROUP_OWNER]);

            return ['group' => $group, 'owner' => $owner];
        });
        $tenancy->clear();
        $this->host = (string) $made['group']->primaryHost;
        $groupId = $made['group']->id;
        $this->tokens['Muzi'] = $made['owner']->createToken('acceptance-setup', ['group:'.$groupId], now()->addHour())->plainTextToken;

        // Companies through the API, as Muzi would; then their people (Identity's own records).
        $companies = [];
        foreach (['Ekasi iT Solutions' => '#0F766E', 'Julocode' => '#4338CA'] as $name => $colour) {
            $companies[$name] = (string) $this->call_($kernel, 'Muzi', 'POST', 'companies', ['name' => $name])['data']['id'];
            $this->call_($kernel, 'Muzi', 'PUT', "companies/{$companies[$name]}/branding", ['brand_color' => $colour, 'wording' => (object) []]);
        }
        $users = ['Muzi' => $made['owner']];
        $tenancy->run(new TenantContext($groupId, array_values($companies)), function () use ($people, $hash, $tag, $companies, &$users): void {
            foreach (array_slice($people, 1) as [$name, $email, $company, $role]) {
                $user = User::query()->forceCreate([
                    'id' => (string) Str::uuid7(),
                    'name' => $name,
                    'email' => $email ?? Str::slug($name, '.')."-{$tag}@example.invalid",
                    'password' => $hash,
                    'email_verified_at' => now(),
                ]);
                Membership::create(['user_id' => $user->id, 'company_id' => $company !== null ? $companies[$company] : null, 'role' => $role]);
                $users[$name] = $user;
            }
        });
        foreach ($users as $name => $user) {
            $this->tokens[$name] ??= $user->createToken('acceptance-setup', ['group:'.$groupId], now()->addHour())->plainTextToken;
        }
        $ekasi = $companies['Ekasi iT Solutions'];
        $julocode = $companies['Julocode'];

        $this->line('Setting up the companies from their industry packs…');
        foreach (['Lerato Nkosi' => [$ekasi, 'We install Wi-Fi and networks for schools and offices, fix laptops and printers, and run support contracts.'], 'Ayanda Zulu' => [$julocode, 'We build mobile apps and websites for schools and small businesses, and host and maintain them.']] as $who => [$company, $description]) {
            $plan = $this->call_($kernel, $who, 'POST', 'setup/suggest', ['description' => $description])['data'];
            $this->call_($kernel, $who, 'POST', 'setup/apply', [
                'company_id' => $company, 'pack' => $plan['pack'], 'wording' => true, 'job_types' => $plan['job_types'],
                'workflows' => array_column($plan['workflows'], 'key'), 'routing_words' => $plan['routing_words'],
            ]);
        }

        $this->line('Gatsheni’s group rules: approval limits, time targets, routing…');
        $this->call_($kernel, 'Muzi', 'POST', 'approval-rules', ['name' => 'Big quotes need Muzi', 'subject_type' => 'quote', 'min_amount' => 100_000_00, 'steps' => [
            ['name' => 'Company owner', 'approvers' => [['kind' => 'role', 'role' => 'company_owner']]],
            ['name' => 'Group owner', 'approvers' => [['kind' => 'role', 'role' => 'group_owner']]],
        ]]);
        $this->call_($kernel, 'Muzi', 'POST', 'approval-rules', ['name' => 'Purchases from R20 000', 'subject_type' => 'purchase', 'min_amount' => 20_000_00, 'steps' => [
            ['name' => 'Finance', 'approvers' => [['kind' => 'role', 'role' => 'finance']]],
            ['name' => 'Group owner', 'approvers' => [['kind' => 'role', 'role' => 'group_owner']]],
        ]]);
        $this->call_($kernel, 'Muzi', 'POST', 'time-targets/rules', ['name' => 'Urgent work', 'priority' => 'urgent', 'respond_minutes' => 30, 'resolve_minutes' => 240, 'remind_at' => 50, 'warn_at' => 75]);
        $this->call_($kernel, 'Muzi', 'POST', 'time-targets/rules', ['name' => 'High priority', 'priority' => 'high', 'resolve_minutes' => 480, 'remind_at' => 50, 'warn_at' => 75]);
        foreach ($this->call_($kernel, 'Muzi', 'GET', 'routing/rules')['data'] as $rule) {
            if (($rule['proposed_by'] ?? null) !== null) {
                $this->call_($kernel, 'Muzi', 'POST', "routing/rules/{$rule['id']}/approve");
            }
        }
        $box = $this->call_($kernel, 'Muzi', 'POST', 'inbox/mailboxes', ['company_id' => null, 'name' => 'Gatsheni enquiries'])['data'];

        $this->line('Clients and sample jobs…');
        foreach ([
            ['Soweto Primary School', 'office@sowetoprimary.example.invalid', '0821234567', $ekasi, [$julocode]],
            ['Vilakazi Logistics', 'it@vilakazi.example.invalid', '0115550199', $julocode, []],
            ['Orlando Clinic', 'admin@orlandoclinic.example.invalid', null, $ekasi, []],
            ['Kasi Bakery', null, '0739998888', $julocode, [$ekasi]],
        ] as [$name, $email, $phone, $home, $also]) {
            $this->call_($kernel, 'Muzi', 'POST', 'clients', ['name' => $name, 'emails' => array_filter([$email]), 'phones' => array_filter([$phone]), 'home_company_id' => $home, 'company_ids' => $also]);
        }
        foreach ([
            ['Sipho Dube', $ekasi, 'Wi-Fi down in the staff room at Soweto Primary', 'urgent'],
            ['Sipho Dube', $ekasi, 'Install 12 access points at Orlando Clinic', 'normal'],
            ['Thabo Khumalo', $ekasi, 'Printer offline at reception', 'high'],
            ['Kagiso Molefe', $julocode, 'Parent booking app for Soweto Primary', 'normal'],
            ['Kagiso Molefe', $julocode, 'Fix the Kasi Bakery order page', 'high'],
        ] as [$who, $company, $title, $priority]) {
            $this->call_($kernel, $who, 'POST', 'jobs', ['company_id' => $company, 'title' => $title, 'priority' => $priority]);
        }

        $this->newLine();
        $this->info("Workspace: https://{$this->host} (group {$groupId})");
        $this->info("Group inbox (forward test emails here): {$box['address']}");
        $this->table(['Person', 'Sign in with', 'Role'], array_map(fn (array $p): array => [$p[0], (string) $users[$p[0]]->email, $p[3].($p[2] !== null ? " at {$p[2]}" : '')], $people));
        $this->info("Password for everyone: {$password}");
        $this->warn('Change the passwords after the walkthrough, or remove the workspace from HQ.');

        return self::SUCCESS;
    }

    /**
     * One call to the real API, as a person (in-process; same validation and permissions as the apps).
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function call_(HttpKernel $kernel, string $who, string $method, string $path, array $body = []): array
    {
        app('auth')->forgetGuards();
        $request = Request::create("https://{$this->host}/api/v1/{$path}", $method, [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->tokens[$who],
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
        ], $body === [] ? null : (string) json_encode($body, JSON_THROW_ON_ERROR));
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);
        $json = json_decode((string) $response->getContent(), true);
        if ($response->getStatusCode() >= 400) {
            throw new RuntimeException("{$method} {$path} as {$who} failed ({$response->getStatusCode()}): ".(is_array($json) ? (string) ($json['detail'] ?? json_encode($json)) : ''));
        }

        return is_array($json) ? $json : [];
    }
}
