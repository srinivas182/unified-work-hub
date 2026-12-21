<?php

declare(strict_types=1);

use App\Support\Tenancy\EdgeTenantHeader;
use Tests\Support\Workspace;

beforeEach(function (): void {
    config(['uwh.edge.require_signature' => true]);
    $this->ws = Workspace::create();
    $this->other = Workspace::create('Other Customer');
});

function edgeHeader(string $group, string $host, string $cell = 'test-1', ?int $exp = null): string
{
    return EdgeTenantHeader::sign($group, $host, $cell, $exp ?? time() + 60, (string) config('uwh.edge.key'));
}

it('serves requests that came through the edge', function (): void {
    $this->withHeader('X-UWH-Tenant', edgeHeader($this->ws->group->id, $this->ws->host()))
        ->getJson($this->ws->url('workspace'))->assertOk()->assertJsonPath('data.name', 'Gatsheni Holdings');
});

it('refuses requests that skip the edge or carry a bad header', function (?string $header): void {
    $request = $header === null ? $this : $this->withHeader('X-UWH-Tenant', $header);

    $request->getJson($this->ws->url('workspace'))->assertNotFound();
})->with([
    'no header' => [null],
    'garbage' => ['v1.abc.def'],
]);

it('refuses a header for another workspace, another address, another cell or that has expired', function (): void {
    $cases = [
        edgeHeader($this->other->group->id, $this->ws->host()),
        edgeHeader($this->ws->group->id, $this->other->host()),
        edgeHeader($this->ws->group->id, $this->ws->host(), 'za-9'),
        edgeHeader($this->ws->group->id, $this->ws->host(), 'test-1', time() - 1),
    ];

    foreach ($cases as $header) {
        $this->withHeader('X-UWH-Tenant', $header)->getJson($this->ws->url('workspace'))->assertNotFound();
    }
});
