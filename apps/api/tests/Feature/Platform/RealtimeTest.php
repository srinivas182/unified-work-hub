<?php

declare(strict_types=1);

use App\Modules\Chat\Broadcasts\ChatActivity;
use App\Modules\Inbox\Broadcasts\InboxChanged;
use App\Modules\Work\Broadcasts\JobChanged;
use App\Providers\ModuleServiceProvider;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app',
    ]);
    app(BroadcastManager::class)->purge();
    app()->getProvider(ModuleServiceProvider::class)?->registerChannels();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julocode = $this->ws->companyId('Julocode');
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->julo = $this->ws->addMember('staff', 'Julocode');
});

function channelAuth(string $channel): TestResponse
{
    return api('POST', 'broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => $channel]);
}

it('tells the web app how to connect', function (): void {
    actAs($this->ws, $this->tech);
    api('GET', 'realtime')->assertOk()->assertJson(['enabled' => true, 'key' => 'test-key', 'host' => $this->ws->host()]);
});

it('signs channels only for people allowed on them', function (): void {
    actAs($this->ws, $this->tech);
    channelAuth("private-user.{$this->tech->id}")->assertOk()->assertJsonStructure(['auth']);
    channelAuth("private-user.{$this->julo->id}")->assertForbidden();
    channelAuth("private-inbox.{$this->ekasi}")->assertOk();
    channelAuth("private-inbox.{$this->julocode}")->assertForbidden();
    channelAuth('private-inbox.group')->assertForbidden();

    Event::fake([JobChanged::class]);
    $job = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Printer offline'])->json('data.id');
    channelAuth("private-job.{$job}")->assertOk();
    actAs($this->ws, $this->julo);
    channelAuth("private-job.{$job}")->assertForbidden();
});

it('broadcasts ids, not content, when things change', function (): void {
    Event::fake([JobChanged::class, ChatActivity::class, InboxChanged::class]);
    actAs($this->ws, $this->tech);
    $job = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Printer offline'])->json('data.id');
    api('POST', "jobs/{$job}/comments", ['body' => 'On my way'])->assertCreated();
    Event::assertDispatched(JobChanged::class, fn (JobChanged $e) => $e->jobId === $job && $e->broadcastWith() === ['job_id' => $job, 'type' => 'comment']);

    $sipho = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $room = api('POST', 'chat/rooms', ['kind' => 'direct', 'user_id' => $sipho->id])->json('data.id');
    api('POST', "chat/rooms/{$room}/messages", ['body' => 'secret plans'])->assertCreated();
    Event::assertDispatched(ChatActivity::class, function (ChatActivity $e) use ($room, $sipho): bool {
        $channels = array_map(fn ($c) => $c->name, $e->broadcastOn());

        return $e->roomId === $room && in_array("private-user.{$sipho->id}", $channels, true) && ! str_contains(json_encode($e->broadcastWith()), 'secret');
    });
});
