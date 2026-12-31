<?php

declare(strict_types=1);

require_once __DIR__.'/helpers.php';

use App\Modules\Inbox\Jobs\SyncMailbox;
use App\Modules\Inbox\MailProviders\ImapConnector;
use App\Support\Mail\SmtpServer;
use App\Support\Security\PublicHost;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeImap;
use Tests\Support\FakeSmtp;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    Storage::fake('local');
    PublicHost::resolveWith(fn (string $host): array => $host === 'mail.internal' ? ['192.168.1.4'] : ['196.22.132.10']);
    $this->imap = new FakeImap;
    $this->smtp = new FakeSmtp;
    app()->instance(ImapConnector::class, $this->imap);
    app()->instance(SmtpServer::class, $this->smtp);
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->juloAdmin = $this->ws->addMember('company_admin', 'Julocode');
});

afterEach(fn () => PublicHost::resolveWith(null));

function imapValues(array $extra = []): array
{
    return [...['name' => 'Sales', 'address' => 'Sales@Ekasi.co.za', 'password' => 'right', 'imap_host' => 'mail.ekasi.co.za', 'imap_port' => '993', 'smtp_host' => 'mail.ekasi.co.za', 'smtp_port' => '465'], ...$extra];
}

it('connects any email account, brings in only recent mail first, then each new email once', function (): void {
    for ($uid = 1; $uid <= 30; $uid++) {
        $this->imap->messages[$uid] = mimeEmail(['id' => "m{$uid}@client.co.za", 'subject' => "Request {$uid}", 'to' => 'sales@ekasi.co.za']);
    }
    actAs($this->ws, $this->admin);

    $box = api('POST', 'inbox/mailboxes/imap', ['company_id' => $this->ekasi, 'values' => imapValues()])
        ->assertCreated()->assertJsonPath('data.kind', 'imap')->assertJsonPath('data.address', 'sales@ekasi.co.za')
        ->assertJsonPath('data.sends_from', 'sales@ekasi.co.za')->json('data');
    expect(api('GET', 'inbox/conversations')->json('data'))->toHaveCount(20)
        ->and($this->ws->within(fn () => DB::table('inbox_mailboxes')->whereNotNull('credentials')->value('credentials')))->not->toContain('right');

    $this->imap->messages[31] = mimeEmail(['id' => 'm31@client.co.za', 'subject' => 'Request 31', 'to' => 'sales@ekasi.co.za']);
    SyncMailbox::dispatchSync($this->ws->group->id, $this->ekasi, $box['id']);
    SyncMailbox::dispatchSync($this->ws->group->id, $this->ekasi, $box['id']);
    expect(api('GET', 'inbox/conversations')->json('data'))->toHaveCount(21);

    // The Integrations page shows it next to everything else.
    $entry = collect(api('GET', 'integrations')->json('data.entries'))->firstWhere('key', 'imap');
    expect($entry['connections'][0])->toMatchArray(['id' => $box['id'], 'status' => 'connected', 'label' => 'Sales · sales@ekasi.co.za']);
});

it('sends replies through the account’s own mail server', function (): void {
    $this->imap->messages[1] = mimeEmail(['id' => 'q1@client.co.za', 'to' => 'sales@ekasi.co.za']);
    actAs($this->ws, $this->admin);
    api('POST', 'inbox/mailboxes/imap', ['company_id' => $this->ekasi, 'values' => imapValues()])->assertCreated();
    $conversation = api('GET', 'inbox/conversations')->json('data.0.id');

    api('POST', "inbox/conversations/{$conversation}/replies", ['body' => 'On it.'])->assertCreated();
    expect($this->smtp->sent)->toHaveCount(1)
        ->and($this->smtp->sent[0])->toMatchArray(['host' => 'mail.ekasi.co.za', 'port' => 465, 'encryption' => 'ssl', 'from' => 'sales@ekasi.co.za', 'to' => ['thandi@client.co.za']])
        ->and($this->smtp->sent[0]['mime'])->toContain('In-Reply-To: <q1@client.co.za>');
});

it('says plainly what is wrong before saving anything', function (): void {
    actAs($this->ws, $this->admin);
    api('POST', 'inbox/mailboxes/imap', ['company_id' => $this->ekasi, 'values' => imapValues(['password' => 'wrong'])])
        ->assertUnprocessable()->assertJsonPath('detail', 'The incoming mail server didn’t accept that email address and password. For Gmail or Yahoo, use an app password.');
    api('POST', 'inbox/mailboxes/imap', ['company_id' => $this->ekasi, 'values' => imapValues(['imap_host' => 'mail.internal'])])
        ->assertUnprocessable()->assertJsonValidationErrors(['values.imap_host' => 'mail.internal points to a private address, so we can’t connect to it.']);
    api('POST', 'inbox/mailboxes/imap', ['company_id' => $this->ekasi, 'values' => imapValues(['imap_port' => '22'])])->assertUnprocessable();
    $this->smtp->problem = 'The mail server didn’t accept that username and password.';
    api('POST', 'inbox/mailboxes/imap', ['company_id' => $this->ekasi, 'values' => imapValues()])
        ->assertUnprocessable()->assertJsonPath('detail', 'Email can come in, but replies can’t go out yet. The mail server didn’t accept that username and password.');
    expect(collect(api('GET', 'inbox/mailboxes')->json('data'))->reject(fn (array $m): bool => $m['kind'] === 'forwarding')->all())->toBe([]);
});

it('keeps one company’s account out of another company', function (): void {
    actAs($this->ws, $this->juloAdmin);
    api('POST', 'inbox/mailboxes/imap', ['company_id' => $this->ekasi, 'values' => imapValues()])->assertForbidden();
    expect($this->imap->opened)->toBe([]);
});

it('asks for the password again when the server stops accepting it', function (): void {
    actAs($this->ws, $this->admin);
    $box = api('POST', 'inbox/mailboxes/imap', ['company_id' => $this->ekasi, 'values' => imapValues()])->json('data');
    $this->imap->password = 'changed';
    SyncMailbox::dispatchSync($this->ws->group->id, $this->ekasi, $box['id']);
    expect(collect(api('GET', 'inbox/mailboxes')->json('data'))->reject(fn (array $m): bool => $m['kind'] === 'forwarding')->sole()['status'])->toBe('needs_reconnect');
});
