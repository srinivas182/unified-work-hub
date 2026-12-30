<?php

declare(strict_types=1);

use App\Modules\Identity\Models\PushToken;
use App\Modules\Identity\Notifications\Channels\ExpoPushChannel;
use App\Modules\Work\Notifications\JobAssignedToYou;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Http;
use Tests\Support\Workspace;

beforeEach(function (): void {
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
});

it('registers phones and pushes notifications through Expo, dropping uninstalled ones', function (): void {
    actAs($this->ws, $this->tech);
    api('POST', 'me/push-tokens', ['token' => 'not-a-token', 'platform' => 'ios'])->assertUnprocessable();
    api('POST', 'me/push-tokens', ['token' => 'ExponentPushToken[aaaaaaaaaaaaaaaaaaaa]', 'platform' => 'ios'])->assertNoContent();
    api('POST', 'me/push-tokens', ['token' => 'ExponentPushToken[bbbbbbbbbbbbbbbbbbbb]', 'platform' => 'android'])->assertNoContent();

    Http::fake(['exp.host/*' => Http::response(['data' => [
        ['status' => 'ok', 'id' => 'ticket-1'],
        ['status' => 'error', 'message' => 'gone', 'details' => ['error' => 'DeviceNotRegistered']],
    ]])]);
    $this->tech->notify(new JobAssignedToYou('EKA-7', 'Fix router', 'Sipho', 'https://x.test/jobs/1', null));

    Http::assertSent(fn (Request $r): bool => str_contains($r->url(), 'exp.host')
        && $r[0]['to'] === 'ExponentPushToken[aaaaaaaaaaaaaaaaaaaa]' && $r[0]['body'] === 'Sipho gave you EKA-7' && $r[0]['data']['type'] === 'job');
    expect(PushToken::query()->pluck('token')->all())->toBe(['ExponentPushToken[aaaaaaaaaaaaaaaaaaaa]']);

    api('DELETE', 'me/push-tokens', ['token' => 'ExponentPushToken[aaaaaaaaaaaaaaaaaaaa]'])->assertNoContent();
    expect(PushToken::query()->count())->toBe(0);
});

it('skips people without a phone', function (): void {
    Http::fake();
    $this->tech->notify(new JobAssignedToYou('EKA-7', 'Fix router', 'Sipho', 'https://x.test/jobs/1', null));
    Http::assertNothingSent();
});

it('skips people without an account, such as a client emailed on demand, instead of failing the request', function (): void {
    Http::fake();
    $this->ws->within(fn () => (new ExpoPushChannel)->send(
        new AnonymousNotifiable,
        new JobAssignedToYou('EKA-7', 'Fix router', 'Sipho', 'https://x.test/jobs/1', null),
    ));
    Http::assertNothingSent();
});
