<?php

declare(strict_types=1);

use App\Modules\Drives\Models\DriveCopy;
use App\Modules\Drives\Models\DriveLink;
use App\Modules\Identity\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 45C (ADR-0129): OneDrive and Google Drive. People attach files from
 * their own Drive to jobs as links; an owner has every issued invoice saved
 * as a PDF into a company folder.
 */
beforeEach(function (): void {
    Notification::fake();
    config(['uwh.inbox.microsoft.client_id' => 'ms-client', 'uwh.inbox.microsoft.client_secret' => 'ms-secret',
        'uwh.inbox.google.client_id' => 'g-client', 'uwh.inbox.google.client_secret' => 'g-secret']);
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julocode = $this->ws->companyId('Julocode');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->julo = $this->ws->addMember('staff', 'Julocode');
    $this->cloud = ['uploads' => [], 'refuse' => false, 'folders' => []];

    Http::fake(function (Request $r) {
        $url = urldecode($r->url());
        if ($this->cloud['refuse'] && (str_contains($url, 'graph.microsoft.com') || str_contains($url, 'googleapis.com/drive') || str_contains($url, 'googleapis.com/upload'))) {
            return Http::response(['error' => 'invalid_grant'], 401);
        }

        return match (true) {
            str_starts_with($url, 'https://login.microsoftonline.com/') => Http::response(['access_token' => 'ms-token', 'refresh_token' => 'r', 'expires_in' => 3600]),
            str_starts_with($url, 'https://oauth2.googleapis.com/token') => Http::response(['access_token' => 'g-token', 'refresh_token' => 'r', 'expires_in' => 3600]),
            str_contains($url, 'openidconnect.googleapis.com/v1/userinfo') => Http::response(['email' => 'Admin@Ekasi.co.za']),
            str_contains($url, 'graph.microsoft.com/v1.0/me?') => Http::response(['mail' => 'tech@ekasi.co.za']),
            str_contains($url, '/me/drive/root/children') => Http::response(['value' => [
                ['id' => 'f-site', 'name' => 'Site plans', 'folder' => ['childCount' => 2], 'webUrl' => 'https://ekasi-my.sharepoint.com/site-plans'],
                ['id' => 'f-quote', 'name' => 'Quote 118.xlsx', 'size' => 20480, 'file' => ['mimeType' => 'application/vnd.ms-excel'], 'webUrl' => 'https://ekasi-my.sharepoint.com/q118', 'lastModifiedDateTime' => '2027-02-01T08:00:00Z'],
            ]]),
            str_contains($url, '/me/drive/root/search') => Http::response(['value' => [
                ['id' => 'f-floor', 'name' => 'Floor plan.pdf', 'size' => 1048576, 'file' => ['mimeType' => 'application/pdf'], 'webUrl' => 'https://ekasi-my.sharepoint.com/floor'],
            ]]),
            str_contains($url, '/me/drive/items/f-floor') => Http::response(['id' => 'f-floor', 'name' => 'Floor plan.pdf', 'size' => 1048576, 'file' => ['mimeType' => 'application/pdf'], 'webUrl' => 'https://ekasi-my.sharepoint.com/floor']),
            str_contains($url, '/me/drive/items/f-site') => Http::response(['id' => 'f-site', 'name' => 'Site plans', 'folder' => ['childCount' => 2], 'webUrl' => 'https://ekasi-my.sharepoint.com/site-plans']),
            str_contains($url, '/me/drive/items/gone') => Http::response(['error' => ['code' => 'itemNotFound']], 404),
            // Google: the Invoices folder, its month folders and uploads.
            str_contains($url, 'googleapis.com/drive/v3/files/fld-inv') => Http::response(['id' => 'fld-inv', 'name' => 'Invoices', 'mimeType' => 'application/vnd.google-apps.folder', 'webViewLink' => 'https://drive.google.com/drive/folders/fld-inv']),
            $r->method() === 'GET' && str_contains($url, 'googleapis.com/drive/v3/files') && str_contains($url, "mimeType = 'application/vnd.google-apps.folder'") => Http::response(['files' => array_map(fn ($id) => ['id' => $id], $this->cloud['folders'])]),
            $r->method() === 'POST' && str_contains($url, 'googleapis.com/drive/v3/files') => (function () {
                $this->cloud['folders'][] = 'fld-month';

                return Http::response(['id' => 'fld-month']);
            })(),
            str_contains($url, 'googleapis.com/upload/drive/v3/files') => (function () use ($r) {
                $this->cloud['uploads'][] = $r->body();

                return Http::response(['id' => 'up-'.count($this->cloud['uploads']), 'webViewLink' => 'https://drive.google.com/file/d/up-'.count($this->cloud['uploads'])]);
            })(),
            default => Http::response(['error' => 'unexpected '.$url], 500),
        };
    });
    actAs($this->ws, $this->ws->owner);
    api('PUT', "companies/{$this->ekasi}/modules/drives", ['on' => true])->assertOk();
    api('PUT', "companies/{$this->julocode}/modules/drives", ['on' => true])->assertOk();
    actAs($this->ws, $this->admin);
});

function connectDrive(User $user, string $provider): void
{
    actAs(test()->ws, $user);
    $url = api('POST', 'drives/connect', ['provider' => $provider, 'back' => '/jobs'])->assertOk()->json('data.url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    expect($q['redirect_uri'])->toBe('https://app.uwh.test/api/v1/drives/oauth/relay');
    $target = test()->get('http://app.uwh.test/api/v1/drives/oauth/relay?'.http_build_query(['state' => $q['state'], 'code' => 'c']))->headers->get('Location');
    $done = test()->withHeader('Origin', test()->origin)->get(str_replace('https://', 'http://', (string) $target))->headers->get('Location');
    expect($done)->toContain('/jobs?drive=done');
}

it('lets a person browse their OneDrive and attach files to a job as links', function (): void {
    $job = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Server room install'])->assertCreated()->json('data');
    actAs($this->ws, $this->tech);
    api('GET', 'drives/browse')->assertStatus(409)->assertJsonPath('title', 'Connect your Drive first');
    connectDrive($this->tech, 'microsoft');
    expect(api('GET', 'drives')->json('data.connection'))->toMatchArray(['provider' => 'microsoft', 'label' => 'OneDrive', 'address' => 'tech@ekasi.co.za']);
    // Folders first, then files.
    expect(collect(api('GET', 'drives/browse')->assertOk()->json('data'))->pluck('name')->all())->toBe(['Site plans', 'Quote 118.xlsx']);
    expect(api('GET', 'drives/browse?q=floor')->json('data.0'))->toMatchArray(['id' => 'f-floor', 'folder' => false, 'mime' => 'application/pdf']);

    api('POST', "jobs/{$job['id']}/drive-files", ['file_ids' => ['f-site']])->assertUnprocessable();
    api('POST', "jobs/{$job['id']}/drive-files", ['file_ids' => ['gone']])->assertUnprocessable();
    api('POST', "jobs/{$job['id']}/drive-files", ['file_ids' => ['f-floor', 'f-floor']])->assertCreated();
    expect(api('GET', "jobs/{$job['id']}/drive-files")->assertOk()->json('data'))->toHaveCount(1)
        ->and(api('GET', "jobs/{$job['id']}/drive-files")->json('data.0'))->toMatchArray(['name' => 'Floor plan.pdf', 'size' => 1048576, 'web_url' => 'https://ekasi-my.sharepoint.com/floor', 'mine' => true]);
    // Only details are kept, never the file.
    expect($this->ws->within(fn () => DriveLink::query()->first()?->getAttributes()))->not->toHaveKey('content');

    // Someone in another company can't see or attach to the job.
    connectDrive($this->julo, 'microsoft');
    api('GET', "jobs/{$job['id']}/drive-files")->assertNotFound();
    api('POST', "jobs/{$job['id']}/drive-files", ['file_ids' => ['f-floor']])->assertNotFound();

    // Only the person who attached it (or an owner) removes it.
    actAs($this->ws, $this->admin);
    $link = api('GET', "jobs/{$job['id']}/drive-files")->json('data.0');
    expect($link['mine'])->toBeFalse()->and($link['added_by'])->toBe($this->tech->name);
    api('DELETE', "drive-files/{$link['id']}")->assertNoContent();
});

it('keeps each person\'s Drive to themselves', function (): void {
    connectDrive($this->tech, 'microsoft');
    actAs($this->ws, $this->admin);
    expect(api('GET', 'drives')->json('data.connection'))->toBeNull();
    api('GET', 'drives/browse')->assertStatus(409);
});

it('saves every issued invoice as a PDF into the company folder in Google Drive, by month', function (): void {
    api('PUT', 'billing/settings', ['company_id' => $this->ekasi, 'vat_registered' => true, 'vat_number' => '4123456789', 'invoice_prefix' => 'EKA-INV', 'credit_prefix' => 'EKA-CN',
        'invoice_due_days' => 14, 'invoice_terms' => 'Payment within 14 days.', 'bank_details' => 'FNB 62000000000'])->assertOk();
    $client = api('POST', 'clients', ['name' => 'Orlando Clinic', 'home_company_id' => $this->ekasi])->json('data');
    connectDrive($this->admin, 'google');
    api('PUT', 'drives/copies', ['company_id' => $this->ekasi, 'folder_id' => 'fld-inv'])->assertOk()
        ->assertJsonPath('data.setting.folder_name', 'Invoices')->assertJsonPath('data.setting.label', 'Google Drive');

    $draft = api('POST', 'billing/invoices', ['company_id' => $this->ekasi, 'client_id' => $client['id']])->assertCreated()->json('data');
    api('PUT', "billing/invoices/{$draft['id']}", ['bill_to' => ['name' => 'Orlando Clinic', 'address' => '1 Mahalefele Road, Dube'],
        'lines' => [['kind' => 'item', 'description' => 'Access points', 'quantity_milli' => 2000, 'unit_price_minor' => 150000]]])->assertOk();
    api('POST', "billing/invoices/{$draft['id']}/issue")->assertOk();

    expect($this->cloud['uploads'])->toHaveCount(1)->and($this->cloud['uploads'][0])->toContain('"parents":["fld-month"]')->toContain('%PDF')
        ->and($this->cloud['uploads'][0])->toContain('Invoice EKA-INV');
    $copies = api('GET', 'drives/copies', ['company_id' => $this->ekasi])->assertOk()->json('data');
    expect($copies['copies'][0])->toMatchArray(['status' => 'saved', 'web_url' => 'https://drive.google.com/file/d/up-1'])->and($copies['counts']['saved'])->toBe(1);

    // When Drive stops accepting our access, the copy fails with a plain reason and can be tried again.
    $this->cloud['refuse'] = true;
    $second = api('POST', 'billing/invoices', ['company_id' => $this->ekasi, 'client_id' => $client['id']])->json('data');
    api('PUT', "billing/invoices/{$second['id']}", ['bill_to' => ['name' => 'Orlando Clinic', 'address' => '1 Mahalefele Road'],
        'lines' => [['kind' => 'item', 'description' => 'Cabling', 'quantity_milli' => 1000, 'unit_price_minor' => 50000]]])->assertOk();
    api('POST', "billing/invoices/{$second['id']}/issue")->assertOk();
    $failed = collect(api('GET', 'drives/copies', ['company_id' => $this->ekasi])->json('data.copies'))->firstWhere('status', 'failed');
    expect($failed['last_error'])->toContain('connect it again');
    expect(api('GET', 'drives')->json('data.connection.status'))->toBe('needs_reconnect');

    $this->cloud['refuse'] = false;
    connectDrive($this->admin, 'google');
    api('POST', "drives/copies/{$failed['id']}/retry")->assertNoContent();
    expect($this->ws->within(fn () => DriveCopy::query()->find($failed['id'])?->status))->toBe('saved');
});

it('only lets owners, admins and finance choose the company folder', function (): void {
    connectDrive($this->tech, 'google');
    api('PUT', 'drives/copies', ['company_id' => $this->ekasi, 'folder_id' => 'fld-inv'])->assertForbidden();
    api('GET', 'drives/copies', ['company_id' => $this->ekasi])->assertForbidden();
});

it('keeps Drive links and copies inside their own workspace', function (): void {
    $job = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Server room install'])->json('data');
    connectDrive($this->admin, 'microsoft');
    api('POST', "jobs/{$job['id']}/drive-files", ['file_ids' => ['f-floor']])->assertCreated();
    $link = api('GET', "jobs/{$job['id']}/drive-files")->json('data.0');

    $other = Workspace::create('Other Group', ['Other Co']);
    $otherAdmin = $other->addMember('company_admin', 'Other Co');
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    actAs($other, $otherAdmin);
    api('PUT', 'companies/'.$other->companyId('Other Co').'/modules/drives', ['on' => true])->assertOk();
    api('GET', "jobs/{$job['id']}/drive-files")->assertNotFound();
    api('DELETE', "drive-files/{$link['id']}")->assertNotFound();
    expect(api('GET', 'drives')->json('data.connection'))->toBeNull()
        ->and($other->within(fn () => DB::table('drive_links')->count()))->toBe(0);
});
