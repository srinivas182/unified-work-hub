<?php

declare(strict_types=1);

require_once __DIR__.'/../Inbox/helpers.php';

use App\Modules\Inbox\Jobs\RescanAttachment;
use App\Modules\Inbox\Services\AttachmentGuard;
use App\Modules\Inbox\Services\InboxContext;
use App\Modules\Payroll\Models\Employee;
use App\Modules\Payroll\Notifications\BankChangeNews;
use App\Support\Files\ClamAvScanner;
use App\Support\Files\MalwareScanner;
use App\Support\Files\ScannerUnavailable;
use App\Support\Files\ScanResult;
use App\Support\Security\Alerts\SecurityAlertRaised;
use App\Support\Security\TenantEncrypted;
use App\Support\Security\TenantKeys;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\Workspace;

/*
 * Sprint 54C (ADR-0153): files are checked for malware, a change to where
 * someone is paid needs a second person, and each workspace's secrets are
 * encrypted with its own key.
 */

/** A scanner for tests: "EICAR" in the bytes is a virus; down = unreachable. */
function fakeScanner(bool $down = false): object
{
    $scanner = new class implements MalwareScanner
    {
        public bool $down = false;

        public int $scans = 0;

        public function enabled(): bool
        {
            return true;
        }

        public function scan(string $bytes): ScanResult
        {
            $this->scans++;
            if ($this->down) {
                throw new ScannerUnavailable('down');
            }

            return str_contains($bytes, 'EICAR') ? ScanResult::infected('Eicar-Signature') : ScanResult::clean();
        }
    };
    $scanner->down = $down;
    app()->instance(MalwareScanner::class, $scanner);

    return $scanner;
}

it('reads clamd’s answers', function (): void {
    expect(ClamAvScanner::verdict('stream: OK')->clean)->toBeTrue()
        ->and(ClamAvScanner::verdict('stream: Win.Test.EICAR_HDB-1 FOUND')->threat)->toBe('Win.Test.EICAR_HDB-1');
    expect(fn () => ClamAvScanner::verdict('INSTREAM size limit exceeded. ERROR'))->toThrow(ScannerUnavailable::class);
});

describe('uploads and attachments', function (): void {
    beforeEach(function (): void {
        Notification::fake();
        Storage::fake('local');
        Storage::fake('brand');
        $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
        $this->origin = 'http://'.$this->ws->host();
        $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
        actAs($this->ws, $this->ws->owner);
    });

    it('refuses an infected upload before any code sees it, and waits when the scanner is down', function (): void {
        Event::fake([SecurityAlertRaised::class]);
        $scanner = fakeScanner();
        $virus = UploadedFile::fake()->createWithContent('logo.png', 'EICAR-STANDARD-ANTIVIRUS-TEST-FILE');
        $this->withHeader('Origin', $this->origin)->post($this->ws->url("companies/{$this->ekasi}/logo"), ['logo' => $virus], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/file-infected')
            ->assertJsonPath('detail', fn (string $d): bool => str_contains($d, 'Eicar-Signature'));
        expect(Storage::disk('brand')->allFiles())->toBe([]);
        Event::assertDispatched(SecurityAlertRaised::class, fn ($e): bool => $e->alert['kind'] === 'malware.upload'); // Sprint 54D

        $scanner->down = true;
        $this->withHeader('Origin', $this->origin)->post($this->ws->url("companies/{$this->ekasi}/logo"), ['logo' => UploadedFile::fake()->image('logo.png')], ['Accept' => 'application/json'])
            ->assertStatus(503)->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/scanner-unavailable')->assertHeader('Retry-After', '60');
        expect($scanner->scans)->toBe(2);
    });

    it('keeps email attachments that are clean, drops infected ones, and holds unchecked ones until a later check', function (): void {
        Queue::fake([RescanAttachment::class]);
        $scanner = fakeScanner();
        $box = api('POST', 'inbox/mailboxes', ['company_id' => $this->ekasi, 'name' => 'Support', 'public_address' => 'info@ekasi.co.za'])->json('data');
        fromEdge($box['address'], mimeEmail(['attachment' => ['invoice.pdf', 'EICAR-STANDARD-ANTIVIRUS-TEST-FILE']]))->assertStatus(202);
        $scanner->down = true;
        fromEdge($box['address'], mimeEmail(['subject' => 'Second', 'attachment' => ['quote.pdf', '%PDF-1.7 fine']]))->assertStatus(202);

        $list = api('GET', 'inbox/conversations?status=any')->json('data');
        $byTitle = collect($list)->keyBy('subject');
        $infected = api('GET', 'inbox/conversations/'.$byTitle['Printer offline at reception']['id'])->json('data.messages.0.attachments.0');
        $pending = api('GET', 'inbox/conversations/'.$byTitle['Second']['id'])->json('data.messages.0.attachments.0');
        expect($infected)->toMatchArray(['scan' => 'infected', 'threat' => 'Eicar-Signature'])
            ->and($pending['scan'])->toBe('pending');
        api('GET', "inbox/attachments/{$infected['id']}/link")->assertStatus(410);
        api('GET', "inbox/attachments/{$pending['id']}/link")->assertStatus(409);
        expect(collect(Storage::disk('local')->allFiles())->filter(fn (string $f): bool => str_starts_with($f, 'inbox/')))->toHaveCount(1); // only the unchecked one

        Queue::assertPushed(RescanAttachment::class, 1);
        $scanner->down = false;
        (new RescanAttachment($this->ws->group->id, $this->ekasi, $pending['id']))->handle(app(TenantContextManager::class), app(AttachmentGuard::class), app(InboxContext::class));
        api('GET', "inbox/attachments/{$pending['id']}/link")->assertOk();
    });
});

describe('payroll bank changes', function (): void {
    beforeEach(function (): void {
        Notification::fake();
        Mail::fake();
        $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
        $this->origin = 'http://'.$this->ws->host();
        $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
        $this->finance = $this->ws->addMember('finance', 'Ekasi iT Solutions');
        $this->lerato = $this->ws->addMember('staff', 'Ekasi iT Solutions');
        actAs($this->ws, $this->ws->owner);
        $staff = api('POST', 'staff', ['company_id' => $this->ekasi, 'full_name' => 'Lerato Mokoena', 'job_title' => 'Technician', 'start_date' => '2026-02-01'])->json('data.record.id');
        $this->ws->within(fn () => DB::table('staff_records')->where('id', $staff)->update(['user_id' => $this->lerato->id]));
        $this->pay = ['company_id' => $this->ekasi, 'staff_record_id' => $staff, 'basis' => 'salary', 'frequency' => 'monthly', 'salary_minor' => 2500000,
            'hours_per_week' => 40, 'medical_members' => 0, 'date_of_birth' => '1988-04-12'];
        $this->employee = api('POST', 'payroll/employees', [...$this->pay, 'bank' => 'fnb', 'bank_account' => '62000004417'])->assertCreated()->json('data.id');
    });

    it('holds a new account until someone else approves, tells the employee, and pays the old account meanwhile', function (): void {
        $shown = api('PUT', "payroll/employees/{$this->employee}", [...$this->pay, 'bank' => 'capitec', 'bank_account' => '1234567890', 'salary_minor' => 2600000])->assertOk()->json('data');
        expect($shown['bank_last4'])->toBe('4417')->and($shown['salary_minor'])->toBe(2600000)
            ->and($shown['pending_bank'])->toMatchArray(['bank_name' => 'Capitec', 'last4' => '7890', 'mine' => true]);
        Notification::assertSentTo($this->lerato, BankChangeNews::class, fn (BankChangeNews $n): bool => $n->kind === 'yours' && $n->last4 === '7890');
        Notification::assertSentTo($this->finance, BankChangeNews::class, fn (BankChangeNews $n): bool => $n->kind === 'approve');

        api('POST', "payroll/employees/{$this->employee}/bank/approve")->assertForbidden()->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/second-person');

        actAs($this->ws, $this->finance);
        $done = api('POST', "payroll/employees/{$this->employee}/bank/approve")->assertOk()->json('data');
        expect($done['bank_last4'])->toBe('7890')->and($done['bank_name'])->toBe('Capitec')->and($done['pending_bank'])->toBeNull();
        Notification::assertSentTo($this->lerato, BankChangeNews::class, fn (BankChangeNews $n): bool => $n->kind === 'done');
    });

    it('lets someone else decline it, and the person who asked is told', function (): void {
        api('PUT', "payroll/employees/{$this->employee}", [...$this->pay, 'bank_account' => '9999999999'])->assertOk();
        actAs($this->ws, $this->finance);
        expect(api('POST', "payroll/employees/{$this->employee}/bank/decline")->assertOk()->json('data'))
            ->toMatchArray(['bank_last4' => '4417', 'pending_bank' => null]);
        Notification::assertSentTo($this->ws->owner, BankChangeNews::class, fn (BankChangeNews $n): bool => $n->kind === 'declined');
    });

    it('lets the only payroll person approve their own change after a day', function (): void {
        $this->ws->within(fn () => DB::table('memberships')->where('user_id', $this->finance->id)->delete());
        api('PUT', "payroll/employees/{$this->employee}", [...$this->pay, 'bank_account' => '5555555555'])->assertOk();
        api('POST', "payroll/employees/{$this->employee}/bank/approve")->assertStatus(409)->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/wait-a-day');
        $this->travel(25)->hours();
        api('POST', "payroll/employees/{$this->employee}/bank/approve")->assertOk()->assertJsonPath('data.bank_last4', '5555');
    });
});

describe('per-workspace keys', function (): void {
    beforeEach(function (): void {
        config(['uwh.keys.data_kek' => 'base64:'.base64_encode(random_bytes(32))]);
        TenantKeys::flush();
        Notification::fake();
        $this->a = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
        $this->b = Workspace::create('Kasi Bakery', ['Kasi Bakery']);
    });

    afterEach(fn () => TenantKeys::flush());

    function bankRow(Workspace $ws, string $account): array
    {
        return $ws->within(function () use ($ws, $account): array {
            $company = $ws->companyId($ws->group->name === 'Kasi Bakery' ? 'Kasi Bakery' : 'Ekasi iT Solutions');
            $staff = (string) Str::uuid7();
            $e = Employee::query()->create(['company_id' => $company, 'staff_record_id' => $staff, 'employee_number' => 'E001', 'basis' => 'salary', 'frequency' => 'monthly',
                'hours_per_week' => 40, 'medical_members' => 0, 'status' => 'active', 'bank_account' => $account]);

            return ['id' => $e->id, 'raw' => (string) DB::table('pay_employees')->where('id', $e->id)->value('bank_account')];
        });
    }

    it('encrypts with each workspace’s own key, so a value can’t be opened in another workspace or without the key-encryption key', function (): void {
        $a = bankRow($this->a, '62000004417');
        $b = bankRow($this->b, '62000004417');
        expect($a['raw'])->toStartWith('tk1:1:')->and($b['raw'])->toStartWith('tk1:1:')->and($a['raw'])->not->toBe($b['raw']);
        expect($this->a->within(fn () => Employee::query()->find($a['id'])?->bank_account))->toBe('62000004417');

        // Copied into the other workspace, it won't open.
        expect(fn () => TenantEncrypted::decrypt($a['raw'], $this->b->group->id))->toThrow(RuntimeException::class);
        // The wrapped key alone, with the app key but a different key-encryption key, opens nothing.
        TenantKeys::flush();
        config(['uwh.keys.data_kek' => 'base64:'.base64_encode(random_bytes(32))]);
        expect(fn () => TenantEncrypted::decrypt($a['raw'], $this->a->group->id))->toThrow(RuntimeException::class);
        // The keys table holds only wrapped keys.
        expect($this->a->within(fn () => (string) DB::table('tenant_keys')->value('wrapped_key')))->toStartWith('kw1:');
    });

    it('still reads older app-key values, and moves them and everything else onto a new key version', function (): void {
        $a = bankRow($this->a, '62000004417');
        $legacy = Crypt::encryptString('99887766');
        $this->a->within(fn () => DB::table('pay_employees')->where('id', $a['id'])->update(['tax_number' => $legacy]));
        expect($this->a->within(fn () => Employee::query()->find($a['id'])?->tax_number))->toBe('99887766');

        $this->artisan('security:reencrypt', ['--rotate' => true, '--group' => [$this->a->group->id]])->assertSuccessful();
        TenantKeys::flush();
        $raw = $this->a->within(fn () => DB::table('pay_employees')->where('id', $a['id'])->first(['tax_number', 'bank_account']));
        expect($raw->tax_number)->toStartWith('tk1:2:')->and($raw->bank_account)->toStartWith('tk1:2:');
        expect($this->a->within(fn () => Employee::query()->find($a['id'])))
            ->tax_number->toBe('99887766')->bank_account->toBe('62000004417');
    });

    it('keeps keys behind row-level security like any workspace data', function (): void {
        bankRow($this->a, '1');
        bankRow($this->b, '2');
        expect($this->a->within(fn () => DB::table('tenant_keys')->pluck('group_id')->all()))->toBe([$this->a->group->id]);
    });
});
