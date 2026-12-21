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

it('discovers the Platform module in the application', function (): void {
    $registry = app(ModuleRegistry::class);

    expect($registry->has('platform'))->toBeTrue()
        ->and($registry->get('platform')?->routesFile())->toEndWith('Platform/routes/api.php')
        ->and($registry->permissions())->toContain('platform.health.view');
});

it('loads modules sorted by key', function (): void {
    $registry = new ModuleRegistry(moduleFixture([
        'Work' => ['key' => 'work', 'name' => 'Work', 'version' => '0.1.0'],
        'Approvals' => ['key' => 'approvals', 'name' => 'Approvals', 'version' => '0.1.0'],
    ]));

    expect(array_keys($registry->all()))->toBe(['approvals', 'work']);
});

it('rejects invalid manifests', function (array|string $manifest): void {
    (new ModuleRegistry(moduleFixture(['Bad' => $manifest])))->all();
})->with([
    'not json' => ['{nope'],
    'missing name' => [['key' => 'bad', 'version' => '1.0.0']],
    'key not kebab-case' => [['key' => 'Bad Key', 'name' => 'Bad', 'version' => '1.0.0']],
    'permission outside module' => [['key' => 'bad', 'name' => 'Bad', 'version' => '1.0.0', 'permissions' => ['work.jobs.view']]],
])->throws(InvalidArgumentException::class);

it('rejects two modules with the same key', function (): void {
    (new ModuleRegistry(moduleFixture([
        'One' => ['key' => 'work', 'name' => 'One', 'version' => '0.1.0'],
        'Two' => ['key' => 'work', 'name' => 'Two', 'version' => '0.1.0'],
    ])))->all();
})->throws(InvalidArgumentException::class, 'Duplicate module key');
