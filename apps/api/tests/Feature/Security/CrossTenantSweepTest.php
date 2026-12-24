<?php

declare(strict_types=1);

require_once __DIR__.'/../Inbox/helpers.php';

use App\Modules\Identity\Database\Factories\UserFactory;
use App\Modules\Identity\Models\User;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Carbon\CarbonImmutable;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Workspace;

/*
 * Sprint 31A (penetration test): an automated sweep across tenants. Customer
 * A gets the full acceptance workspace; customer B's owner then calls every
 * signed-in endpoint with A's record ids in every path parameter. No answer
 * may contain any of A's ids, and none of A's rows may change.
 */
beforeEach(function (): void {
    Notification::fake();
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2027-03-01 09:00', 'Africa/Johannesburg'));
    expect(Artisan::call('uwh:acceptance-workspace', ['--owner-email' => 'muzi@gatsheni.example.invalid']))->toBe(0);
    preg_match('/\(group ([0-9a-f-]{36})\)/', Artisan::output(), $m);
    $this->groupA = $m[1];
});

/** A context that sees every company in the group. */
function everything(string $groupId): TenantContext
{
    $companies = app(TenantContextManager::class)->run(new TenantContext($groupId), fn (): array => DB::table('companies')->pluck('id')->map(fn (mixed $v): string => (string) $v)->all());

    return new TenantContext($groupId, $companies);
}

/**
 * Every row id in customer A's tenant tables, by table.
 *
 * @return array<string, list<string>>
 */
function idsOf(string $groupId): array
{
    $tables = DB::select("select c.relname from pg_class c join pg_namespace n on n.oid = c.relnamespace
        where n.nspname = current_schema() and c.relkind = 'r' and c.relrowsecurity
          and exists (select 1 from information_schema.columns x where x.table_name = c.relname and x.column_name = 'group_id')
          and exists (select 1 from information_schema.columns x where x.table_name = c.relname and x.column_name = 'id' and x.data_type = 'uuid')");
    $out = [];
    app(TenantContextManager::class)->run(everything($groupId), function () use ($tables, &$out): void {
        foreach ($tables as $t) {
            $ids = DB::table($t->relname)->limit(40)->pluck('id')->map(fn (mixed $v): string => (string) $v)->all();
            if ($ids !== []) {
                $out[$t->relname] = $ids;
            }
        }
    });

    return $out;
}

/** @return array<string, string> table => fingerprint of its rows */
function fingerprint(string $groupId): array
{
    $out = [];
    app(TenantContextManager::class)->run(everything($groupId), function () use (&$out): void {
        foreach (array_keys(idsOf(test()->groupA)) as $table) {
            $out[$table] = md5((string) json_encode(DB::table($table)->orderBy('id')->get()));
        }
    });

    return $out;
}

it('never shows or changes customer A’s records when customer B calls any endpoint with A’s ids', function (): void {
    $ids = idsOf($this->groupA);
    $all = array_merge(...array_values($ids));
    expect(count($all))->toBeGreaterThan(50);
    $before = fingerprint($this->groupA);

    $b = Workspace::create('Mzansi Rival Holdings', ['Rival Two']);
    $this->ws = $b;
    $this->origin = 'http://'.$b->host();
    $this->withoutMiddleware(ThrottleRequests::class);
    actAs($b, $b->owner);

    $routes = collect(Router::getRoutes()->getRoutes())->filter(function (Route $r): bool {
        $mw = implode(' ', $r->gatherMiddleware());

        return str_starts_with($r->uri(), 'api/v1/') && ! str_starts_with($r->uri(), 'api/v1/hq/') && ! str_starts_with($r->uri(), 'api/v1/internal')
            && str_contains($r->uri(), '{') && (str_contains($mw, 'auth') || str_contains($mw, 'member'))
            && ! str_contains($r->uri(), 'auth/sign-out');
    });
    expect($routes->count())->toBeGreaterThan(150);

    $leaks = [];
    $tried = 0;
    foreach ($routes as $route) {
        $params = $route->parameterNames();
        foreach (array_slice(candidatesFor($params[0] ?? '', $ids, $all), 0, 4) as $i => $id) {
            $uri = $route->uri();
            foreach ($params as $p) {
                $uri = str_replace(['{'.$p.'}', '{'.$p.'?}'], $p === ($params[0] ?? '') ? $id : (candidatesFor($p, $ids, $all)[$i] ?? $id), $uri);
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $response = test()->withHeader('Origin', test()->origin)->json($method, 'http://'.$b->host().'/'.$uri, []);
                $tried++;
                $body = (string) $response->getContent();
                preg_match_all('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/', $body, $found);
                preg_match_all('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/', $uri, $asked);
                $leaked = array_values(array_diff(array_intersect(array_unique($found[0]), $all), $asked[0])); // ids we sent are echoed in problem details
                if ($leaked !== [] || ($response->isSuccessful() && $method === 'GET' && str_contains($body, $id))) {
                    $leaks[] = "{$method} /{$uri} → {$response->status()}";
                }
            }
        }
    }

    expect($tried)->toBeGreaterThan(300)
        ->and($leaks)->toBe([])
        ->and(fingerprint($this->groupA))->toBe($before);

    // Control: the same check does catch A's ids when A's own owner looks, so a clean sweep means something.
    $owner = User::query()->where('email', 'muzi@gatsheni.example.invalid')->firstOrFail();
    $owner->forceFill(['password' => UserFactory::PASSWORD])->save();
    $a = Workspace::adopt($this->groupA, $owner);
    $this->ws = $a;
    $this->origin = 'http://'.$a->host();
    actAs($a, $owner);
    $job = $ids['work_jobs'][0];
    expect((string) api('GET', 'jobs')->getContent())->toContain($job)
        ->and(api('GET', "jobs/{$job}")->assertOk()->json('data.id'))->toBe($job);
});

it('never shows one company’s records to someone who works only in another company of the same group', function (): void {
    $owner = User::query()->where('email', 'muzi@gatsheni.example.invalid')->firstOrFail();
    $owner->forceFill(['password' => UserFactory::PASSWORD])->save();
    $ws = Workspace::adopt($this->groupA, $owner);
    $this->ws = $ws;
    $this->origin = 'http://'.$ws->host();
    $ekasi = $ws->companyId('Ekasi iT Solutions');
    $tables = array_map(fn (object $r): string => $r->relname, DB::select("select c.relname from pg_class c join pg_policy p on p.polrelid = c.oid
        where p.polname = 'company_isolation' and exists (select 1 from information_schema.columns x where x.table_name = c.relname and x.column_name = 'id' and x.data_type = 'uuid')"));
    $ids = [];
    app(TenantContextManager::class)->run(new TenantContext($this->groupA, [$ekasi]), function () use ($tables, $ekasi, &$ids): void {
        foreach ($tables as $t) {
            $list = DB::table($t)->where('company_id', $ekasi)->limit(20)->pluck('id')->map(fn (mixed $v): string => (string) $v)->all();
            if ($list !== []) {
                $ids[$t] = $list;
            }
        }
    });
    $all = array_merge(...array_values($ids));
    expect(count($all))->toBeGreaterThan(20);

    $outsider = $ws->addMember('staff', 'Julocode');
    $this->withoutMiddleware(ThrottleRequests::class);
    actAs($ws, $outsider);
    $routes = collect(Router::getRoutes()->getRoutes())->filter(fn (Route $r): bool => in_array('GET', $r->methods(), true)
        && str_starts_with($r->uri(), 'api/v1/') && ! str_starts_with($r->uri(), 'api/v1/hq/')
        && (str_contains(implode(' ', $r->gatherMiddleware()), 'auth') || str_contains(implode(' ', $r->gatherMiddleware()), 'member')));

    $leaks = [];
    foreach ($routes as $route) {
        $params = $route->parameterNames();
        $tries = $params === [] ? [''] : array_slice(candidatesFor($params[0], $ids, $all), 0, 4);
        foreach ($tries as $i => $id) {
            $uri = $route->uri();
            foreach ($params as $p) {
                $uri = str_replace(['{'.$p.'}', '{'.$p.'?}'], $p === $params[0] ? $id : (candidatesFor($p, $ids, $all)[$i] ?? $id), $uri);
            }
            $response = test()->withHeader('Origin', test()->origin)->getJson('http://'.$ws->host().'/'.$uri);
            preg_match_all('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/', (string) $response->getContent(), $found);
            preg_match_all('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/', $uri, $asked);
            $leaked = array_values(array_diff(array_intersect(array_unique($found[0]), $all), $asked[0]));
            if ($leaked !== [] || ($response->isSuccessful() && $id !== '' && str_contains((string) $response->getContent(), '"id":"'.$id.'"'))) {
                $leaks[] = "GET /{$uri} → {$response->status()} (".implode(', ', array_map(fn (string $l): string => (string) collect($ids)->search(fn (array $v): bool => in_array($l, $v, true)), array_slice($leaked, 0, 3))).')';
            }
        }
    }

    expect($leaks)->toBe([]);

    // Control: the owner, who works across the group, does see Ekasi's jobs through the same calls.
    actAs($ws, $owner);
    expect((string) api('GET', 'jobs')->getContent())->toContain($ids['work_jobs'][0]);
});

/** @param  array<string, list<string>>  $ids  @return list<string> */
function candidatesFor(string $param, array $ids, array $all): array
{
    $want = rtrim(str_replace('_', '', strtolower($param)), 's');
    $matched = [];
    foreach ($ids as $table => $list) {
        $plain = str_replace('_', '', $table);
        if ($want !== '' && (str_ends_with(rtrim($plain, 's'), $want) || str_contains($plain, $want))) {
            $matched = array_merge($matched, array_slice($list, 0, 2));
        }
    }

    return array_values(array_unique(array_merge($matched, array_slice($all, 0, 2), array_slice($all, -2))));
}
