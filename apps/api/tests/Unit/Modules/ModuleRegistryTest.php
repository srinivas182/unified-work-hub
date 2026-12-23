<?php

declare(strict_types=1);

use App\Support\Modules\ModuleRegistry;
use Illuminate\Support\Facades\File;

function moduleFixture(array $modules): string
{
    $root = sys_get_temp_dir().'/uwh-modules-'.bin2hex(random_bytes(4));
    foreach ($modules as $dir => $manifest) {
        File::ensureDirectoryExists("{$root}/{$dir}");
        File::put("{$root}/{$dir}/module.json", is_string($manifest) ? $manifest : json_encode($manifest, JSON_THROW_ON_ERROR));
    }

    return $root;
}

/** A minimal valid v1 manifest. */
function mod(string $key, array $extra = []): array
{
    return ['key' => $key, 'name' => ucfirst($key), 'version' => '0.1.0', 'summary' => "What {$key} does.", 'icon' => 'box', 'stores' => [], ...$extra];
}

it('discovers the Platform module in the application', function (): void {
    $registry = app(ModuleRegistry::class);

    expect($registry->has('platform'))->toBeTrue()
        ->and($registry->get('platform')?->routesFile())->toEndWith('Platform/routes/api.php')
        ->and($registry->permissions())->toContain('platform.health.view');
});

it('loads modules sorted by key', function (): void {
    $registry = new ModuleRegistry(moduleFixture([
        'Work' => mod('work'),
        'Approvals' => mod('approvals'),
    ]));

    expect(array_keys($registry->all()))->toBe(['approvals', 'work']);
});

it('rejects invalid manifests', function (array|string $manifest): void {
    (new ModuleRegistry(moduleFixture(['Bad' => $manifest])))->all();
})->with([
    'not json' => ['{nope'],
    'missing name' => [['key' => 'bad', 'version' => '1.0.0']],
    'key not kebab-case' => [mod('Bad Key')],
    'permission outside module' => [mod('bad', ['permissions' => ['work.jobs.view']])],
    'no summary for owners' => [mod('bad', ['summary' => ''])],
    'no list of what it stores' => [array_diff_key(mod('bad'), ['stores' => true])],
    'another manifest version' => [mod('bad', ['manifest' => 2])],
    'unknown setting type' => [mod('bad', ['settings' => [['key' => 'colour', 'label' => 'Colour', 'type' => 'rainbow']]])],
    'choice without options' => [mod('bad', ['settings' => [['key' => 'mode', 'label' => 'Mode', 'type' => 'choice']]])],
    'default that does not fit' => [mod('bad', ['settings' => [['key' => 'limit', 'label' => 'Limit', 'type' => 'number', 'min' => 1, 'max' => 5, 'default' => 9]]])],
    'depends on itself' => [mod('bad', ['depends_on' => ['bad']])],
])->throws(InvalidArgumentException::class);

it('rejects two modules with the same key', function (): void {
    (new ModuleRegistry(moduleFixture([
        'One' => mod('work'),
        'Two' => mod('work'),
    ])))->all();
})->throws(InvalidArgumentException::class, 'Duplicate module key');

it('checks what modules need from each other', function (array $modules, string $message): void {
    (new ModuleRegistry(moduleFixture($modules)))->all();
})->with([
    'needs a module that is not installed' => [['A' => mod('a', ['depends_on' => ['ghost']])], 'which isn\'t installed'],
    'core needs an optional module' => [['A' => mod('a', ['core' => true, 'depends_on' => ['b']]), 'B' => mod('b')], 'can be switched off'],
    'a circle' => [['A' => mod('a', ['depends_on' => ['b']]), 'B' => mod('b', ['depends_on' => ['c']]), 'C' => mod('c', ['depends_on' => ['a']])], 'in a circle'],
])->throws(InvalidArgumentException::class);

it('knows what a module needs and what needs it, and fills settings with defaults', function (): void {
    $r = new ModuleRegistry(moduleFixture([
        'Staff' => mod('staff'),
        'Leave' => mod('leave', ['depends_on' => ['staff'], 'settings' => [
            ['key' => 'whos_away', 'label' => 'Who sees', 'type' => 'choice', 'default' => 'everyone', 'options' => [['value' => 'everyone', 'label' => 'Everyone'], ['value' => 'managers', 'label' => 'Managers']]],
            ['key' => 'limit', 'label' => 'Limit', 'type' => 'number', 'min' => 1, 'max' => 9, 'default' => null],
        ]]),
        'Payroll' => mod('payroll', ['depends_on' => ['leave']]),
    ]));

    expect($r->requires('payroll'))->toBe(['leave', 'staff'])
        ->and($r->dependents('staff'))->toBe(['leave', 'payroll'])
        ->and($r->get('leave')?->canSwitchOff())->toBeTrue()
        ->and($r->get('leave')?->settingValues(['whos_away' => 'nobody', 'limit' => 3]))->toBe(['whos_away' => 'everyone', 'limit' => 3]);
});

it('keeps every installed module to manifest v1, with words an owner understands', function (): void {
    foreach (app(ModuleRegistry::class)->all() as $m) {
        expect($m->summary)->not->toBe('')->and(mb_strlen($m->summary))->toBeLessThanOrEqual(160)
            ->and($m->summary)->not->toContain('ADR')->and($m->summary)->not->toContain('SLA');
        foreach ($m->permissionDetails as $permission => $d) {
            expect($d['label'])->not->toBe($permission);
        }
    }
});
