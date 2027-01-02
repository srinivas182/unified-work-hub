<?php

declare(strict_types=1);

require_once __DIR__.'/helpers.php';

use App\Modules\Inbox\Models\Conversation;
use App\Modules\Inbox\Models\InboxRoute;
use App\Modules\Inbox\Models\Mailbox;
use App\Modules\Inbox\Notifications\ConversationAssignedToYou;
use App\Modules\Inbox\Notifications\NewEmailOnYourConversation;
use App\Support\Security\RequestSignature;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    Storage::fake('local');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julocode = $this->ws->companyId('Julocode');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->supervisor = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
});

function forwardingMailbox(?string $company = null, ?string $public = 'info@ekasi.co.za'): array
{
    return api('POST', 'inbox/mailboxes', ['company_id' => $company ?? test()->ekasi, 'name' => 'Support', 'public_address' => $public])->assertCreated()->json('data');
}

function mailArrives(string $address, array $o = []): void
{
    fromEdge($address, mimeEmail($o))->assertStatus(202);
}

it('gives a company a forwarding address that works straight away', function (): void {
    actAs($this->ws, $this->admin);
    $box = forwardingMailbox();
    expect($box['kind'])->toBe('forwarding')
        // Readable (Sprint 57D): the company already has ekasi-it-solutions@, so the next one is -2.
        ->and($box['address'])->toBe('ekasi-it-solutions-2@in.uwh.test')
        ->and($box['public_address'])->toBe('info@ekasi.co.za')
        ->and($box)->not->toHaveKey('credentials');

    // Only people who may set up inboxes; the group's inbox needs a group-level role.
    api('POST', 'inbox/mailboxes', ['company_id' => null, 'name' => 'Group'])->assertForbidden();
    actAs($this->ws, $this->tech);
    api('POST', 'inbox/mailboxes', ['company_id' => $this->ekasi, 'name' => 'Mine'])->assertForbidden();
    actAs($this->ws, $this->ws->owner);
    api('POST', 'inbox/mailboxes', ['company_id' => null, 'name' => 'Gatsheni'])->assertCreated();
    // The two made here, plus the automatic ones for the group and its two companies (57D).
    expect(api('GET', 'inbox/mailboxes?manage=1')->json('data'))->toHaveCount(5);
});

it('takes email from the edge, cleans it and keeps attachments', function (): void {
    actAs($this->ws, $this->admin);
    $box = forwardingMailbox();
    mailArrives($box['address'], [
        'html' => '<p onclick="steal()">Hello <script>alert(1)</script><img src="https://tracker.example/p.gif"><a href="https://ekasi.co.za">site</a></p>',
        'attachment' => ['quote.pdf', '%PDF-1.4 test'],
    ]);

    actAs($this->ws, $this->tech);
    $list = api('GET', 'inbox/conversations')->assertOk()->json('data');
    expect($list)->toHaveCount(1)->and($list[0])->toMatchArray(['subject' => 'Printer offline at reception', 'status' => 'open', 'assignee' => null])
        ->and($list[0]['contact'])->toBe(['email' => 'thandi@client.co.za', 'phone' => null, 'name' => 'Thandi Mokoena']);

    $c = api('GET', "inbox/conversations/{$list[0]['id']}")->assertOk()->json('data');
    $html = $c['messages'][0]['html'];
    expect($html)->not->toContain('script')->not->toContain('onclick')->not->toContain('tracker.example')
        ->toContain('rel="noopener noreferrer nofollow"')
        ->and($c['messages'][0]['text'])->toContain('printer at reception')
        ->and($c['messages'][0]['attachments'][0])->toMatchArray(['name' => 'quote.pdf', 'size' => 13])
        ->and($c['can'])->toBe(['reply' => true, 'assign' => false, 'ticket' => false]);

    $link = api('GET', "inbox/attachments/{$c['messages'][0]['attachments'][0]['id']}/link")->assertOk()->json('url');
    expect($this->get($link)->assertOk()->streamedContent())->toBe('%PDF-1.4 test');
    $this->get($link.'x')->assertForbidden();
});

it('threads replies, ignores repeats and refuses unknown or paused addresses', function (): void {
    actAs($this->ws, $this->admin);
    $box = forwardingMailbox();
    mailArrives($box['address'], ['id' => 'first@client.co.za']);
    fromEdge($box['address'], mimeEmail(['id' => 'first@client.co.za']))->assertStatus(202); // same email again
    mailArrives($box['address'], ['id' => 'second@client.co.za', 'in_reply_to' => 'first@client.co.za', 'subject' => 'Re: Printer offline at reception']);
    mailArrives($box['address'], ['id' => 'other@client.co.za', 'subject' => 'Invoice query']);

    $list = api('GET', 'inbox/conversations')->json('data');
    expect($list)->toHaveCount(2)->and(collect($list)->firstWhere('subject', 'Printer offline at reception')['message_count'])->toBe(2);

    fromEdge(str_replace('.', '.x', $box['address']), mimeEmail())->assertNotFound();
    fromEdge('someone@elsewhere.example', mimeEmail())->assertNotFound();
    api('PATCH', "inbox/mailboxes/{$box['id']}", ['paused' => true])->assertOk()->assertJsonPath('data.status', 'paused');
    fromEdge($box['address'], mimeEmail())->assertStatus(410);
});

it('accepts inbound email only when the edge signed it, and keeps the edge off other routes', function (): void {
    actAs($this->ws, $this->admin);
    $box = forwardingMailbox();
    fromEdge($box['address'], mimeEmail(), 'wrong-key-0123456789abcdef0123456789')->assertUnauthorized();
    $this->call('POST', '/internal/v1/inbox/inbound', [], [], [], ['HTTP_X_UWH_MAIL_TO' => $box['address']], mimeEmail())->assertUnauthorized();

    // The edge's key must not unlock control-plane routes on the cell.
    $path = "/internal/v1/groups/{$this->ws->group->id}/status";
    $json = json_encode(['status' => 'suspended']);
    $headers = RequestSignature::headers('edge', (string) config('uwh.edge.key'), 'PUT', $path, (string) $json);
    $server = collect($headers)->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->merge(['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'])->all();
    $this->call('PUT', $path, [], [], [], $server, (string) $json)->assertForbidden();
});

it('shows each company only its own inbox, and the group inbox only to group roles', function (): void {
    actAs($this->ws, $this->admin);
    $ekasiBox = forwardingMailbox();
    mailArrives($ekasiBox['address']);
    actAs($this->ws, $this->ws->owner);
    $groupBox = forwardingMailbox($this->julocode, null);
    $groupWide = api('POST', 'inbox/mailboxes', ['company_id' => null, 'name' => 'Gatsheni'])->json('data');
    mailArrives($groupBox['address'], ['subject' => 'Julocode app bug']);
    mailArrives($groupWide['address'], ['subject' => 'Group enquiry']);
    expect(api('GET', 'inbox/conversations')->json('data'))->toHaveCount(3);
    $groupConversation = collect(api('GET', 'inbox/conversations?company_id=group')->json('data'))->sole();
    expect($groupConversation['subject'])->toBe('Group enquiry');

    actAs($this->ws, $this->tech);
    $mine = api('GET', 'inbox/conversations')->json('data');
    expect(collect($mine)->pluck('subject')->all())->toBe(['Printer offline at reception']);
    api('GET', "inbox/conversations/{$groupConversation['id']}")->assertNotFound();

    $julo = $this->ws->addMember('staff', 'Julocode');
    actAs($this->ws, $julo);
    api('GET', "inbox/conversations/{$mine[0]['id']}")->assertNotFound();
});

it('keeps inboxes apart between workspaces (row-level security)', function (): void {
    actAs($this->ws, $this->admin);
    mailArrives(forwardingMailbox()['address']);
    $other = Workspace::create('Other Group');

    $tenancy = app(TenantContextManager::class);
    $seen = $tenancy->run(new TenantContext($other->group->id, array_values($other->companies)), fn () => Conversation::query()->count());
    $own = $tenancy->run(new TenantContext($this->ws->group->id, [$this->ekasi]), fn () => Conversation::query()->count());
    expect($seen)->toBe(0)->and($own)->toBe(1);
});

it('lets staff take an email and supervisors hand them out, and tells the person', function (): void {
    actAs($this->ws, $this->admin);
    $box = forwardingMailbox();
    mailArrives($box['address'], ['id' => 'q1@client.co.za']);
    actAs($this->ws, $this->tech);
    $id = api('GET', 'inbox/conversations')->json('data.0.id');

    api('PATCH', "inbox/conversations/{$id}", ['assignee_id' => $this->supervisor->id])->assertForbidden();
    api('PATCH', "inbox/conversations/{$id}", ['assignee_id' => $this->tech->id])->assertOk()->assertJsonPath('data.assignee.id', $this->tech->id);
    expect(api('GET', 'inbox/conversations?view=mine')->json('data'))->toHaveCount(1)
        ->and(api('GET', 'inbox/conversations?view=unassigned')->json('data'))->toHaveCount(0);

    actAs($this->ws, $this->supervisor);
    api('PATCH', "inbox/conversations/{$id}", ['assignee_id' => $this->admin->id])->assertOk();
    Notification::assertSentTo($this->admin, ConversationAssignedToYou::class);
    api('PATCH', "inbox/conversations/{$id}", ['assignee_id' => $this->ws->addMember('staff', 'Julocode')->id])->assertUnprocessable();

    // The customer writes again: the owner hears about it, without the email's content.
    mailArrives($box['address'], ['id' => 'q2@client.co.za', 'in_reply_to' => 'q1@client.co.za']);
    Notification::assertSentTo($this->admin, NewEmailOnYourConversation::class);
});

it('replies through our sender with Reply-To the company address, threaded, and catches collisions', function (): void {
    actAs($this->ws, $this->admin);
    $box = forwardingMailbox();
    mailArrives($box['address'], ['id' => 'ask@client.co.za']);
    actAs($this->ws, $this->tech);
    $c = api('GET', 'inbox/conversations')->json('data.0');
    $seen = api('GET', "inbox/conversations/{$c['id']}")->json('data.messages.0.id');

    api('POST', "inbox/conversations/{$c['id']}/replies", ['body' => "Hi Thandi,\nWe are on our way.", 'seen_message_id' => $seen])
        ->assertCreated()->assertJsonPath('data.delivery', 'queued');

    $sent = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
    expect($sent)->toHaveCount(1);
    $email = $sent[0]->getOriginalMessage();
    expect($email->getHeaders()->get('In-Reply-To')->getBodyAsString())->toBe('<ask@client.co.za>')
        ->and($email->getReplyTo()[0]->getAddress())->toBe('info@ekasi.co.za')
        ->and($email->getFrom()[0]->getName())->toBe('Ekasi iT Solutions')
        ->and($email->getTo()[0]->getAddress())->toBe('thandi@client.co.za')
        ->and($email->getSubject())->toBe('Re: Printer offline at reception');

    $after = api('GET', "inbox/conversations/{$c['id']}")->json('data');
    expect($after['status'])->toBe('waiting')->and($after['assignee']['id'])->toBe($this->tech->id)
        ->and($after['messages'][1])->toMatchArray(['direction' => 'out', 'delivery' => 'sent']);

    // Someone saw an older version: asked before sending.
    api('POST', "inbox/conversations/{$c['id']}/replies", ['body' => 'Also…', 'seen_message_id' => $seen])
        ->assertStatus(409)->assertJsonPath('type', fn (string $t) => str_ends_with($t, 'new-message'));
    api('POST', "inbox/conversations/{$c['id']}/replies", ['body' => 'Also…', 'seen_message_id' => $seen, 'send_anyway' => true])->assertCreated();

    // The customer answers our reply: same conversation, open again.
    $ourId = trim($email->getHeaders()->get('Message-ID')->getBodyAsString(), '<>');
    mailArrives($box['address'], ['id' => 'thanks@client.co.za', 'in_reply_to' => $ourId, 'subject' => 'Re: Printer offline at reception']);
    $again = api('GET', "inbox/conversations/{$c['id']}")->json('data');
    expect($again['status'])->toBe('open')->and($again['messages'])->toHaveCount(4);

    actAs($this->ws, $this->ws->addMember('staff', 'Julocode'));
    api('POST', "inbox/conversations/{$c['id']}/replies", ['body' => 'Hi'])->assertNotFound();
});

it('shows the group’s own inbox address to people who work a company’s inbox, without letting them change it', function (): void {
    actAs($this->ws, $this->ws->owner);
    $group = api('POST', 'inbox/mailboxes', ['company_id' => null, 'name' => 'Gatsheni enquiries'])->assertCreated()->json('data');

    actAs($this->ws, $this->admin);
    expect(collect(api('GET', 'inbox/mailboxes')->assertOk()->json('data'))->pluck('id'))->toContain($group['id']);
    expect(collect(api('GET', 'inbox/mailboxes?manage=1')->assertOk()->json('data'))->pluck('id'))->not->toContain($group['id']);
    expect(api('DELETE', "inbox/mailboxes/{$group['id']}")->status())->toBeIn([403, 404]); // can't remove it

    $outsider = $this->ws->addMember('company_admin', 'Julocode');
    actAs($this->ws, $outsider);
    expect(collect(api('GET', 'inbox/mailboxes')->json('data'))->pluck('id'))->toContain($group['id']); // same group: Julocode's emails come in there too
});

it('gives every workspace and company a readable address, takes a name, and keeps old addresses working (57D)', function (): void {
    actAs($this->ws, $this->admin);
    $addresses = collect(api('GET', 'inbox/mailboxes')->json('data'))->pluck('address')->all();
    expect($addresses)->toContain($this->ws->group->slug.'@in.uwh.test')->toContain('ekasi-it-solutions@in.uwh.test');

    $support = api('POST', 'inbox/mailboxes', ['company_id' => $this->ekasi, 'name' => 'Support', 'label' => 'Support'])->assertCreated()->json('data');
    expect($support['address'])->toBe('ekasi-it-solutions-support@in.uwh.test');
    fromEdge('ekasi-it-solutions-support@in.uwh.test', mimeEmail(['subject' => 'Readable works']))->assertStatus(202);
    fromEdge('ekasi-it-solutions-nobody@in.uwh.test', mimeEmail())->assertNotFound();

    // An older token address moved to a readable one still takes mail.
    $old = $this->ws->within(function (): string {
        $mailbox = Mailbox::query()->where('address', 'ekasi-it-solutions@in.uwh.test')->firstOrFail();
        InboxRoute::create(['key' => 'fwd:abcdefabcdef', 'group_id' => $mailbox->group_id, 'company_id' => $mailbox->company_id, 'mailbox_id' => $mailbox->id]);

        return $this->ws->group->slug.'.abcdefabcdef@in.uwh.test';
    });
    fromEdge($old, mimeEmail(['subject' => 'Old address works']))->assertStatus(202);
    $subjects = collect(api('GET', 'inbox/conversations')->json('data'))->pluck('subject')->all();
    expect($subjects)->toContain('Readable works')->toContain('Old address works');

    // Running the backfill again changes nothing.
    $this->artisan('uwh:inbox:readable-addresses')->assertSuccessful();
    expect(collect(api('GET', 'inbox/mailboxes')->json('data'))->where('kind', 'forwarding')->count())->toBe(count($addresses) + 1);
});

it('starts a new email from the Inbox, sent like a reply with the company’s Reply-To (57D)', function (): void {
    actAs($this->ws, $this->admin);
    $box = collect(api('GET', 'inbox/mailboxes')->json('data'))->firstWhere('address', 'ekasi-it-solutions@in.uwh.test');
    actAs($this->ws, $this->tech);
    $id = api('POST', 'inbox/conversations', ['mailbox_id' => $box['id'], 'to' => 'Sizwe@Khumalo-Logistics.co.za', 'to_name' => 'Sizwe', 'subject' => 'Your new switch', 'body' => "Hi Sizwe,\nIt arrives on Monday."])
        ->assertCreated()->json('data.id');

    $sent = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
    expect($sent)->toHaveCount(1);
    $email = $sent[0]->getOriginalMessage();
    expect($email->getSubject())->toBe('Your new switch')
        ->and($email->getTo()[0]->getAddress())->toBe('sizwe@khumalo-logistics.co.za')
        ->and($email->getReplyTo()[0]->getAddress())->toBe('ekasi-it-solutions@in.uwh.test')
        ->and($email->getFrom()[0]->getName())->toBe('Ekasi iT Solutions');
    $c = api('GET', "inbox/conversations/{$id}")->json('data');
    expect($c['status'])->toBe('waiting')->and($c['messages'])->toHaveCount(1)->and($c['messages'][0]['direction'])->toBe('out');

    // Not from another company's address, and only real email addresses.
    $julocode = $this->ws->within(fn () => Mailbox::query()->where('address', 'like', 'julocode%')->value('id'));
    api('POST', 'inbox/conversations', ['mailbox_id' => $julocode, 'to' => 'a@b.example', 'subject' => 'x', 'body' => 'y'])->assertUnprocessable();
    api('POST', 'inbox/conversations', ['mailbox_id' => $box['id'], 'to' => 'not an email', 'subject' => 'x', 'body' => 'y'])->assertUnprocessable();
});
