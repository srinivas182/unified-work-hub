<?php

declare(strict_types=1);

use App\Modules\Identity\Notifications\InvitationToJoin;
use App\Modules\Work\Notifications\MentionedOnJob;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    Storage::fake('local');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->colleague = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->supervisor = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    actAs($this->ws, $this->supervisor);
    $this->job = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Install new router'])->json('data.id');
});

function mention($user): string
{
    return "@[{$user->name}]({$user->id})";
}

function jobDetail(): array
{
    return api('GET', 'jobs/'.test()->job)->assertOk()->json('data');
}

it('mentions people who can see the job; they are told and start watching', function (): void {
    $outsider = $this->ws->addMember('staff', 'Julocode');
    api('POST', "jobs/{$this->job}/comments", ['body' => 'Can you take this, '.mention($this->tech).'? cc '.mention($outsider)])->assertCreated();

    Notification::assertSentTo($this->tech, MentionedOnJob::class, fn ($n) => str_contains($n->excerpt, '@'.$this->tech->name) && $n->reference === 'EKA-1');
    Notification::assertNotSentTo($outsider, MentionedOnJob::class);

    actAs($this->ws, $this->tech);
    expect(jobDetail()['watching'])->toBeTrue();
    expect(collect(api('GET', 'jobs?watching=1')->json('data'))->pluck('id'))->toContain($this->job);
});

it('lets people fix or remove their own comments for a short while', function (): void {
    $id = api('POST', "jobs/{$this->job}/comments", ['body' => 'Teh router is here'])->json('data.id');
    api('PATCH', "job-comments/{$id}", ['body' => 'The router is here'])->assertOk();

    actAs($this->ws, $this->tech);
    api('PATCH', "job-comments/{$id}", ['body' => 'Hijacked'])->assertForbidden();

    actAs($this->ws, $this->supervisor);
    $this->travel(20)->minutes();
    api('PATCH', "job-comments/{$id}", ['body' => 'Too late'])->assertStatus(409);
    api('DELETE', "job-comments/{$id}")->assertOk();
    $comment = collect(jobDetail()['comments'])->firstWhere('id', $id);
    expect($comment)->toMatchArray(['deleted' => true, 'body' => null]);
});

it('stores files privately and opens them only through short-lived signed links', function (): void {
    $id = api('POST', "jobs/{$this->job}/attachments", ['file' => UploadedFile::fake()->createWithContent('quote.pdf', '%PDF-1.4 test')])
        ->assertCreated()->json('data.id');
    api('POST', "jobs/{$this->job}/attachments", ['file' => UploadedFile::fake()->createWithContent('run-me.exe', 'MZ')])->assertUnprocessable();

    $url = api('GET', "job-attachments/{$id}/link")->assertOk()->json('url');
    $this->flushSession();
    $response = $this->get($url)->assertOk();
    expect($response->streamedContent())->toBe('%PDF-1.4 test')
        ->and($response->headers->get('Content-Disposition'))->toContain('attachment')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');

    $this->get(preg_replace('/signature=[^&]+/', 'signature=forged', $url))->assertForbidden();
    $this->travel(6)->minutes();
    $this->get($url)->assertForbidden();
});

it('shares a job with an existing guest, who sees only that job and no internal notes', function (): void {
    $client = $this->ws->addMember('guest_client', 'Ekasi iT Solutions');
    $other = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Another client’s job'])->json('data.id');
    api('POST', "jobs/{$this->job}/comments", ['body' => 'Client is difficult', 'internal' => true])->assertCreated();
    api('POST', "jobs/{$this->job}/comments", ['body' => 'We’ll be there at 9'])->assertCreated();
    api('POST', "jobs/{$this->job}/attachments", ['file' => UploadedFile::fake()->createWithContent('cost.pdf', 'x'), 'internal' => true])->assertCreated();
    api('POST', "jobs/{$this->job}/guests", ['user_id' => $this->colleague->id])->assertUnprocessable(); // staff aren't guests
    api('POST', "jobs/{$this->job}/guests", ['user_id' => $client->id])->assertOk()->assertJsonPath('status', 'shared');
    expect(collect(jobDetail()['guests'])->pluck('id')->all())->toBe([$client->id]);

    actAs($this->ws, $client);
    expect(collect(api('GET', 'jobs')->json('data'))->pluck('id')->all())->toBe([$this->job]);
    api('GET', "jobs/{$other}")->assertNotFound();
    $seen = jobDetail();
    expect(collect($seen['comments'])->pluck('body')->all())->toBe(['We’ll be there at 9'])
        ->and($seen['attachments'])->toBe([])
        ->and($seen['guests'])->toBe([])
        ->and($seen['can'])->toMatchArray(['update' => false, 'internal' => false, 'comment' => true]);
    expect(collect($seen['activity'])->pluck('type'))->not->toContain('shared');

    api('POST', "jobs/{$this->job}/comments", ['body' => 'Thanks!'])->assertCreated();
    api('POST', "jobs/{$this->job}/comments", ['body' => 'Sneaky', 'internal' => true])->assertForbidden();
    api('PATCH', "jobs/{$this->job}", ['status' => 'done'])->assertForbidden();
    // Row-level security alone hides the internal note from the guest.
    asPerson($this->ws, $client->id, fn () => expect(count(DB::select('select id from work_job_comments')))->toBe(2));

    actAs($this->ws, $this->supervisor);
    api('DELETE', "jobs/{$this->job}/guests/{$client->id}")->assertOk();
    actAs($this->ws, $client);
    api('GET', "jobs/{$this->job}")->assertNotFound();
});

it('lets supplier guests move a shared job along, but not rename or reassign it', function (): void {
    $supplier = $this->ws->addMember('guest_supplier', 'Ekasi iT Solutions');
    api('POST', "jobs/{$this->job}/guests", ['user_id' => $supplier->id])->assertOk();

    actAs($this->ws, $supplier);
    api('PATCH', "jobs/{$this->job}", ['status' => 'in-progress'])->assertOk();
    api('PATCH', "jobs/{$this->job}", ['title' => 'Renamed'])->assertForbidden();
});

it('invites someone new from a job; they see it as soon as they accept', function (): void {
    $result = api('POST', "jobs/{$this->job}/guests", ['email' => 'Client@Example.co.za', 'role' => 'guest_client'])->assertOk()->json();
    expect($result['status'])->toBe('invited');
    Notification::assertSentTo(new AnonymousNotifiable, InvitationToJoin::class, fn ($n, $c, $to) => $to->routes['mail'] === 'client@example.co.za');

    parse_str((string) parse_url($result['link'], PHP_URL_QUERY), $query);
    $this->flushSession();
    $this->postJson($this->ws->url("invitations/open/{$query['token']}/accept"), ['name' => 'Lerato Client', 'password' => 'a-long-safe-password'])->assertCreated();

    $this->flushSession();
    signInWeb($this->ws, 'client@example.co.za', 'a-long-safe-password')->assertOk();
    expect(collect(api('GET', 'jobs')->json('data'))->pluck('id')->all())->toBe([$this->job]);
});

it('stops staff without the permission from sharing jobs', function (): void {
    $client = $this->ws->addMember('guest_client', 'Ekasi iT Solutions');
    actAs($this->ws, $this->tech);
    api('POST', "jobs/{$this->job}/guests", ['user_id' => $client->id])->assertForbidden();
});
