<?php

declare(strict_types=1);

use App\Modules\Identity\Jobs\ReportUsage;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Support\Workspace;

/*
 * Sprint 29C (ADR-0076): Settings → Billing asks HQ on the owner's behalf,
 * signed by the cell, and always sends the owner back to their own workspace.
 */
beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->sent = [];
    $this->down = false;
    Http::fake(['control.uwh.test/internal/v1/billing/*' => function (Request $r) {
        if ($this->down) {
            return Http::response(null, 500);
        }
        $this->sent[] = $r;
        if (str_ends_with($r->url(), '/checkout') && ($r['vat_number'] ?? null) === '4000000000') {
            return Http::response(['type' => 'validation', 'title' => 'Some details need fixing', 'status' => 422, 'detail' => 'Choose a package that is on sale.', 'errors' => ['package' => ['Choose a package that is on sale.']]], 422);
        }

        return match (true) {
            str_ends_with($r->url(), '/checkout') => Http::response(['data' => ['url' => 'https://checkout.paystack.com/abc']]),
            str_contains($r->url(), '/pdf') => Http::response(['data' => ['pdf' => base64_encode('%PDF-1.7 test')]]),
            default => Http::response(['data' => ['status' => 'trial', 'paying' => false, 'offers' => []]]),
        };
    }]);
});

it('shows the package to owners and asks HQ for this workspace only', function (): void {
    actAs($this->ws, $this->ws->owner);
    api('GET', 'subscription')->assertOk()->assertJsonPath('data.status', 'trial');
    expect($this->sent[0]->url())->toBe('http://control.uwh.test/internal/v1/billing/groups/'.$this->ws->group->id)
        ->and($this->sent[0]->header('X-Uwh-Key-Id')[0] ?? $this->sent[0]->header('x-uwh-key-id')[0] ?? null)->not->toBeNull();

    actAs($this->ws, $this->ws->addMember('staff', 'Ekasi iT Solutions'));
    api('GET', 'subscription')->assertForbidden();
});

it('starts paying with the workspace as the only return address, and passes HQ’s field messages on', function (): void {
    actAs($this->ws, $this->ws->owner);
    $body = ['package' => 'starter', 'seats' => 5, 'method' => 'card', 'email' => 'muzi@example.co.za', 'billing_name' => 'Gatsheni Holdings (Pty) Ltd', 'vat_number' => null, 'address' => null];
    api('POST', 'subscription/checkout', $body)->assertOk()->assertJsonPath('data.url', 'https://checkout.paystack.com/abc');
    expect(collect($this->sent)->last()['return_url'])->toBe('https://'.$this->ws->host().'/settings/plan');

    api('POST', 'subscription/checkout', [...$body, 'vat_number' => '123'])->assertUnprocessable()->assertJsonValidationErrors(['vat_number']);
    api('POST', 'subscription/checkout', [...$body, 'vat_number' => '4000000000'])->assertUnprocessable()->assertJsonPath('errors.package.0', 'Choose a package that is on sale.');
});

it('downloads an invoice as a PDF', function (): void {
    actAs($this->ws, $this->ws->owner);
    $r = api('GET', 'subscription/invoices/0190a0c0-0000-7000-8000-000000000001/pdf')->assertOk();
    expect($r->headers->get('Content-Type'))->toBe('application/pdf')->and($r->getContent())->toStartWith('%PDF');
});

it('says billing is busy without charging when HQ can’t be reached', function (): void {
    $this->down = true;
    actAs($this->ws, $this->ws->owner);
    api('GET', 'subscription')->assertStatus(502)->assertJsonPath('detail', 'We couldn’t reach billing just now. Nothing was charged. Try again in a minute.');
});

it('adds and removes add-ons through HQ, owners only, with the workspace as the return address (57H)', function (): void {
    actAs($this->ws, $this->ws->owner);
    api('POST', 'subscription/addons', ['key' => 'payroll'])->assertOk();
    $add = collect($this->sent)->last();
    expect($add->url())->toEndWith('/addons')->and($add['key'])->toBe('payroll')
        ->and($add['return_url'])->toBe('https://'.$this->ws->host().'/settings/plan');
    api('POST', 'subscription/addons', ['key' => 'Bad Key'])->assertUnprocessable();

    actAs($this->ws, $this->ws->addMember('staff', 'Ekasi iT Solutions'));
    api('POST', 'subscription/addons', ['key' => 'payroll'])->assertForbidden();
    api('POST', 'subscription/addons/remove', ['key' => 'payroll'])->assertForbidden();
});

it('sends a signed call to HQ once when HQ answers with an error, so the real error shows instead of “Unauthorized”', function (): void {
    $this->down = true; // HQ answers 500
    actAs($this->ws, $this->ws->owner);
    $calls = 0;
    Http::fake(['control.uwh.test/internal/v1/billing/*' => function () use (&$calls) {
        $calls++;

        return Http::response(null, 500);
    }]);
    api('GET', 'subscription')->assertStatus(502);
    expect($calls)->toBe(1); // a resend would reuse the single-use signature and be refused as a replay
});

it('sends every workspace’s seat count to HQ on a schedule, not only when people join or leave (2 Jan 2027)', function (): void {
    Queue::fake();
    $this->artisan('identity:report-usage')->assertSuccessful();
    Queue::assertPushed(ReportUsage::class, fn ($job) => $job->groupId === $this->ws->group->id);
});
