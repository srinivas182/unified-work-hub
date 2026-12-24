<?php

declare(strict_types=1);

require_once __DIR__.'/../Inbox/helpers.php';

use App\Support\Mail\DocumentEmail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Workspace;

/*
 * Sprint 26-0: what kept 25B and 25C below 10. Client emails and Inbox replies
 * show on the ticket; clients attach photos; repeat questions become one article.
 */
beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    Storage::fake('local');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->agent = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    api('POST', 'desk/setup', ['company_id' => $this->ekasi])->assertOk();
});

function gapsLinkToken(string $email): string
{
    $url = '';
    Mail::assertSent(DocumentEmail::class, function (DocumentEmail $m) use ($email, &$url): bool {
        if ($m->hasTo($email) && preg_match('#/help/t/([A-Za-z0-9]{48})#', (string) $m->url, $x) === 1) {
            $url = $x[1];
        }

        return true;
    });

    return $url;
}

it('shows later client emails and Inbox replies on the ticket, once, and opens it again', function (): void {
    $box = api('POST', 'inbox/mailboxes', ['company_id' => $this->ekasi, 'name' => 'Support'])->json('data');
    fromEdge($box['address'], mimeEmail(['id' => 'tk1@client.co.za']))->assertStatus(202);
    $conversation = api('GET', 'inbox/conversations')->json('data.0.id');
    $job = api('POST', "inbox/conversations/{$conversation}/job", ['as_ticket' => true])->assertCreated()->json('data.id');

    // Answered from the Inbox: it shows on the ticket as ours.
    api('POST', "inbox/conversations/{$conversation}/replies", ['body' => 'Is the printer showing a light?', 'send_anyway' => true])->assertCreated();
    api('PATCH', "jobs/{$job}", ['status' => 'fixed'])->assertOk();

    // The client writes again on the same email thread: it shows on the ticket and the fixed ticket opens again.
    fromEdge($box['address'], mimeEmail(['id' => 'tk2@client.co.za', 'in_reply_to' => 'tk1@client.co.za', 'text' => "Still offline, the light is orange.\n\nOn Mon, Thandi wrote:\n> old text"]))->assertStatus(202);
    $t = api('GET', "desk/tickets/{$job}")->assertOk()->json('data');
    $thread = collect($t['ticket']['messages']);
    expect($thread->pluck('body')->all())->toContain('Is the printer showing a light?', 'Still offline, the light is orange.')
        ->and($thread->where('body', 'Is the printer showing a light?')->first()['from'])->toBe('staff')
        ->and($thread->where('body', 'Still offline, the light is orange.')->first()['via'])->toBe('email')
        ->and(api('GET', "jobs/{$job}")->json('data.status'))->toBe('open');

    // Answering on the ticket goes back on the email thread and isn't shown twice.
    api('POST', "desk/tickets/{$job}/reply", ['body' => 'Please switch it off and on.'])->assertCreated();
    expect(collect(api('GET', "desk/tickets/{$job}")->json('data.ticket.messages'))->where('body', 'Please switch it off and on.')->count())->toBe(1);
});

it('lets clients attach photos on the help page and when they answer, images only', function (): void {
    $this->post("http://{$this->ws->host()}/api/v1/help/{$this->ekasi}", ['name' => 'Kgosi', 'email' => 'kgosi@client.example', 'title' => 'Screen cracked',
        'photos' => [UploadedFile::fake()->image('screen.jpg', 800, 600)]], ['Origin' => $this->origin, 'Accept' => 'application/json'])->assertStatus(202);
    $token = gapsLinkToken('kgosi@client.example');
    $job = $this->getJson("http://{$this->ws->host()}/api/v1/client-links/{$token}", ['Origin' => $this->origin])->assertOk()->json('data.tickets.0.id');
    $thread = $this->getJson("http://{$this->ws->host()}/api/v1/client-links/{$token}/tickets/{$job}", ['Origin' => $this->origin])->assertOk()->json('data.messages');
    expect($thread[0]['photos'][0])->toMatchArray(['name' => 'screen.jpg', 'image' => true])->and($thread[0]['photos'][0]['url'])->toContain('signature=');

    // Only photos, and only a photo is needed to answer.
    $this->post("http://{$this->ws->host()}/api/v1/client-links/{$token}/tickets/{$job}/reply", ['photos' => [UploadedFile::fake()->create('x.exe', 10, 'application/octet-stream')]],
        ['Origin' => $this->origin, 'Accept' => 'application/json'])->assertStatus(422);
    // Sprint 31A: a script dressed as a picture is turned away before it reaches the service.
    $this->post("http://{$this->ws->host()}/api/v1/client-links/{$token}/tickets/{$job}/reply", ['photos' => [UploadedFile::fake()->createWithContent('cat.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>')]],
        ['Origin' => $this->origin, 'Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('photos.0');
    $this->post("http://{$this->ws->host()}/api/v1/client-links/{$token}/tickets/{$job}/reply", ['photos' => [UploadedFile::fake()->image('back.png')]],
        ['Origin' => $this->origin, 'Accept' => 'application/json'])->assertOk();

    // The team sees them on the ticket and as files on the job.
    $staff = collect(api('GET', "desk/tickets/{$job}")->json('data.ticket.messages'));
    expect($staff->pluck('photos')->flatten(1)->pluck('name')->all())->toBe(['screen.jpg', 'back.png'])
        ->and(collect(api('GET', "jobs/{$job}")->json('data.attachments'))->pluck('name')->all())->toContain('screen.jpg', 'back.png');
});

it('groups fixed tickets that ask the same thing and drafts one article from them', function (): void {
    $make = function (string $title): string {
        $id = api('POST', 'desk/tickets', ['company_id' => $this->ekasi, 'title' => $title, 'requester_email' => 'c@client.example'])->assertCreated()->json('data.job_id');
        api('POST', "desk/tickets/{$id}/reply", ['body' => 'Update the Wi-Fi driver from Device Manager, then restart.'])->assertCreated();
        api('PATCH', "jobs/{$id}", ['status' => 'fixed'])->assertOk();

        return $id;
    };
    $a = $make('Laptop won’t connect to Wi-Fi');
    $b = $make('Wifi not connecting on laptop');
    $c = $make('Laptop wifi keeps dropping');
    $make('Printer jam at reception');

    $groups = api('GET', "desk/articles/repeats?company_id={$this->ekasi}")->assertOk()->json('data');
    expect($groups)->toHaveCount(1)->and($groups[0]['count'])->toBe(3)
        ->and(collect($groups[0]['tickets'])->pluck('id')->sort()->values()->all())->toBe(collect([$a, $b, $c])->sort()->values()->all());

    $draft = api('POST', 'desk/articles/from-tickets', ['job_ids' => [$a, $b, $c]])->assertCreated()->json('data.article');
    expect($draft['status'])->toBe('draft')->and($draft['tickets'])->toHaveCount(3);
    expect(api('GET', "desk/articles/repeats?company_id={$this->ekasi}")->json('data'))->toBe([]);

    // Another workspace can't group or draft from these.
    $other = Workspace::create('Other Group', ['Other Co']);
    actAs($other, $other->owner);
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    api('GET', "desk/articles/repeats?company_id={$this->ekasi}")->assertForbidden();
    api('POST', 'desk/articles/from-tickets', ['job_ids' => [$a]])->assertNotFound();
});
