<?php

declare(strict_types=1);

use App\Modules\Chat\Models\ChatMessage;
use App\Modules\Chat\Notifications\NewChatMessage;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->thandi = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->sipho = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    $this->lerato = $this->ws->addMember('staff', 'Julocode');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
});

it('starts one direct chat per pair and keeps it private, even from admins', function (): void {
    actAs($this->ws, $this->thandi);
    $room = api('POST', 'chat/rooms', ['kind' => 'direct', 'user_id' => $this->sipho->id])->assertCreated()->json('data');
    expect($room['name'])->toBe($this->sipho->name);
    expect(api('POST', 'chat/rooms', ['kind' => 'direct', 'user_id' => $this->sipho->id])->assertOk()->json('data.id'))->toBe($room['id']);
    api('POST', "chat/rooms/{$room['id']}/messages", ['body' => 'Can you check EKA-4 today?'])->assertCreated();
    Notification::assertSentTo($this->sipho, NewChatMessage::class, fn (NewChatMessage $n) => $n->toPush($this->sipho)['body'] === 'Sent you a message');

    actAs($this->ws, $this->sipho);
    expect(api('GET', 'chat/rooms')->json('data.0'))->toMatchArray(['id' => $room['id'], 'unread' => 1, 'name' => $this->thandi->name]);
    expect(api('GET', "chat/rooms/{$room['id']}/messages")->json('data.0.body'))->toBe('Can you check EKA-4 today?');
    api('POST', "chat/rooms/{$room['id']}/read")->assertNoContent();
    expect(api('GET', 'chat/rooms')->json('data.0.unread'))->toBe(0);

    // An admin of the same company can't read it, through the API or the database.
    actAs($this->ws, $this->admin);
    api('GET', "chat/rooms/{$room['id']}/messages")->assertNotFound();
    expect(api('GET', 'chat/rooms')->json('data'))->toBe([]);
    $seen = asPerson($this->ws, $this->admin->id, fn () => DB::table('chat_messages')->count());
    $own = asPerson($this->ws, $this->thandi->id, fn () => DB::table('chat_messages')->count());
    expect($seen)->toBe(0)->and($own)->toBe(1);
});

it('runs group chats across companies: add, rename, mute and leave', function (): void {
    actAs($this->ws, $this->thandi);
    $room = api('POST', 'chat/rooms', ['kind' => 'group', 'name' => 'Site visit Soweto', 'member_ids' => [$this->sipho->id, $this->lerato->id]])
        ->assertCreated()->json('data');
    expect($room['members'])->toHaveCount(3)->and($room['can_change'])->toBeTrue();

    actAs($this->ws, $this->lerato);
    api('PATCH', "chat/rooms/{$room['id']}", ['muted' => true])->assertOk()->assertJsonPath('data.muted', true);
    api('PATCH', "chat/rooms/{$room['id']}", ['name' => 'Mine now'])->assertForbidden();

    actAs($this->ws, $this->thandi);
    Notification::fake();
    api('POST', "chat/rooms/{$room['id']}/messages", ['body' => 'Leaving at 8'])->assertCreated();
    Notification::assertSentTo($this->sipho, NewChatMessage::class);
    Notification::assertNotSentTo($this->lerato, NewChatMessage::class); // muted
    api('POST', "chat/rooms/{$room['id']}/messages", ['body' => "@[{$this->lerato->name}]({$this->lerato->id}) bring the ladder"])->assertCreated();
    Notification::assertSentTo($this->lerato, NewChatMessage::class); // a mention still gets through

    api('PATCH', "chat/rooms/{$room['id']}", ['name' => 'Soweto install', 'add' => [$this->admin->id]])->assertOk()
        ->assertJsonPath('data.name', 'Soweto install');

    actAs($this->ws, $this->lerato);
    api('PATCH', "chat/rooms/{$room['id']}", ['remove' => [$this->lerato->id]])->assertNoContent();
    api('GET', "chat/rooms/{$room['id']}/messages")->assertNotFound();
    actAs($this->ws, $this->thandi);
    expect(collect(api('GET', 'chat/rooms')->json('data.0.members'))->pluck('id'))->not->toContain($this->lerato->id);
});

it('edits own messages for 15 minutes and deletes them', function (): void {
    actAs($this->ws, $this->thandi);
    $room = api('POST', 'chat/rooms', ['kind' => 'direct', 'user_id' => $this->sipho->id])->json('data');
    $msg = api('POST', "chat/rooms/{$room['id']}/messages", ['body' => 'Typo here'])->json('data');
    api('PATCH', "chat/messages/{$msg['id']}", ['body' => 'Fixed'])->assertOk()->assertJsonPath('data.edited', true);

    actAs($this->ws, $this->sipho);
    api('PATCH', "chat/messages/{$msg['id']}", ['body' => 'Hijack'])->assertForbidden();

    actAs($this->ws, $this->thandi);
    $this->travel(16)->minutes();
    api('PATCH', "chat/messages/{$msg['id']}", ['body' => 'Late'])->assertStatus(409);
    api('DELETE', "chat/messages/{$msg['id']}")->assertNoContent();
    expect(api('GET', "chat/rooms/{$room['id']}/messages")->json('data.0'))->toMatchArray(['deleted' => true, 'body' => null]);
});

it('keeps guests and other workspaces out', function (): void {
    $guest = $this->ws->addMember('guest_client', 'Ekasi iT Solutions');
    actAs($this->ws, $this->thandi);
    api('POST', 'chat/rooms', ['kind' => 'direct', 'user_id' => $guest->id])->assertUnprocessable();
    $room = api('POST', 'chat/rooms', ['kind' => 'direct', 'user_id' => $this->sipho->id])->json('data');
    api('POST', "chat/rooms/{$room['id']}/messages", ['body' => 'hi'])->assertCreated();
    expect(collect(api('GET', 'chat/people')->json('data'))->pluck('id'))->toContain($this->sipho->id)->not->toContain($guest->id);

    actAs($this->ws, $guest);
    api('GET', 'chat/rooms')->assertForbidden();

    $other = Workspace::create('Other Group');
    $count = app(TenantContextManager::class)->run(new TenantContext($other->group->id, [], $this->thandi->id), fn () => ChatMessage::query()->count());
    expect($count)->toBe(0);
});

it('replies to a message, reacts, and shows seen ticks and the latest message', function (): void {
    actAs($this->ws, $this->thandi);
    $room = api('POST', 'chat/rooms', ['kind' => 'direct', 'user_id' => $this->sipho->id])->json('data.id');
    $first = api('POST', "chat/rooms/{$room}/messages", ['body' => 'Is the router in?'])->json('data.id');

    actAs($this->ws, $this->sipho);
    expect(api('GET', 'chat/rooms')->json('data.0.last_message'))->toMatchArray(['body' => 'Is the router in?', 'mine' => false, 'author' => $this->thandi->name]);
    api('GET', "chat/rooms/{$room}/messages")->assertOk();
    api('POST', "chat/rooms/{$room}/read")->assertNoContent();
    api('POST', "chat/rooms/{$room}/messages", ['body' => 'Yes, arrived at 10', 'reply_to_id' => $first])->assertCreated();
    expect(api('POST', "chat/messages/{$first}/reactions", ['emoji' => '👍'])->json('on'))->toBeTrue();
    api('POST', "chat/messages/{$first}/reactions", ['emoji' => '💣'])->assertUnprocessable();

    actAs($this->ws, $this->thandi);
    $page = api('GET', "chat/rooms/{$room}/messages")->assertOk();
    expect($page->json('data.1.reply_to'))->toMatchArray(['id' => $first, 'body' => 'Is the router in?'])
        ->and($page->json('data.0.reactions.0'))->toMatchArray(['emoji' => '👍', 'count' => 1, 'mine' => false, 'names' => [$this->sipho->name]])
        ->and($page->json('reads.0.user_id'))->toBe($this->sipho->id);

    // Reacting again takes it off.
    actAs($this->ws, $this->sipho);
    expect(api('POST', "chat/messages/{$first}/reactions", ['emoji' => '👍'])->json('on'))->toBeFalse();
});

it('won’t reply to, react to or show reads from a chat you’re not in', function (): void {
    actAs($this->ws, $this->thandi);
    $room = api('POST', 'chat/rooms', ['kind' => 'direct', 'user_id' => $this->sipho->id])->json('data.id');
    $message = api('POST', "chat/rooms/{$room}/messages", ['body' => 'Private'])->json('data.id');
    $other = api('POST', 'chat/rooms', ['kind' => 'direct', 'user_id' => $this->admin->id])->json('data.id');
    api('POST', "chat/rooms/{$other}/messages", ['body' => 'Hi', 'reply_to_id' => $message])->assertUnprocessable();

    actAs($this->ws, $this->admin);
    api('POST', "chat/messages/{$message}/reactions", ['emoji' => '👍'])->assertNotFound();

    // In the database too: someone outside the chat can't see its reads or reactions.
    $count = fn (string $userId): array => $this->ws->within(fn () => DB::transaction(function () use ($room, $userId): array {
        DB::statement("select set_config('app.user_id', ?, true)", [$userId]);

        return [DB::table('chat_reads')->where('room_id', $room)->count(), DB::table('chat_messages')->where('room_id', $room)->count()];
    }));
    expect($count($this->admin->id))->toBe([0, 0])
        ->and($count($this->sipho->id))->toBe([1, 1]); // a member sees Thandi's read mark and the message
});

it('keeps reactions inside the workspace', function (): void {
    actAs($this->ws, $this->thandi);
    $room = api('POST', 'chat/rooms', ['kind' => 'direct', 'user_id' => $this->sipho->id])->json('data.id');
    $message = api('POST', "chat/rooms/{$room}/messages", ['body' => 'Hello'])->json('data.id');
    api('POST', "chat/messages/{$message}/reactions", ['emoji' => '🎉'])->assertOk();

    $other = Workspace::create();
    $stranger = $other->addMember('staff');
    actAs($other, $stranger);
    $this->withHeader('Origin', 'http://'.$other->host())->postJson($other->url("chat/messages/{$message}/reactions"), ['emoji' => '🎉'])->assertNotFound();
});
