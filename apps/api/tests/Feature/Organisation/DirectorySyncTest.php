<?php

declare(strict_types=1);

use App\Modules\Identity\Jobs\SyncPersonToDirectory;
use App\Modules\Organisation\Jobs\SyncGroupToDirectory;
use App\Support\Security\RequestSignature;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Support\Workspace;

it('queues a directory sync when a group is created', function (): void {
    Queue::fake();

    $ws = Workspace::create();

    Queue::assertPushed(SyncGroupToDirectory::class, fn (SyncGroupToDirectory $job): bool => $job->groupId === $ws->group->id);
});

it('sends the group and its web addresses to the control plane, signed by this cell', function (): void {
    Notification::fake();
    $ws = Workspace::create();

    Http::assertSent(function (Request $request) use ($ws): bool {
        if ($request->url() !== 'http://control.uwh.test/internal/v1/directory/groups/'.$ws->group->id) {
            return false;
        }

        $path = (string) parse_url($request->url(), PHP_URL_PATH);
        $expected = RequestSignature::compute('PUT', $path, $request->body(), (int) $request->header(RequestSignature::HEADER_TIMESTAMP)[0],
            $request->header(RequestSignature::HEADER_NONCE)[0], (string) config('uwh.control_plane.key'));

        return $request->header(RequestSignature::HEADER_KEY_ID)[0] === 'test-1'
            && hash_equals($expected, $request->header(RequestSignature::HEADER_SIGNATURE)[0])
            && $request['hosts'][0]['host'] === $ws->host()
            && $request['name'] === 'Gatsheni Holdings';
    });
});

it('reports seat counts, with guests free and people counted once', function (): void {
    Notification::fake();
    $ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $person = $ws->addMember('staff', 'Ekasi iT Solutions');
    $ws->addMember('staff', 'Gatsheni Holdings', $person); // same person, second company
    $ws->addMember('guest_client', 'Ekasi iT Solutions');

    Http::assertSent(fn (Request $r): bool => $r->url() === 'http://control.uwh.test/internal/v1/directory/groups/'.$ws->group->id.'/usage'
        && $r['paid_seats'] === 2 && $r['guests'] === 1);
});

it('encrypts queued personal information', function (): void {
    expect(new SyncPersonToDirectory('g', ['a@example.com']))->toBeInstanceOf(ShouldBeEncrypted::class);
});
