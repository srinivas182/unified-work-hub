<?php

declare(strict_types=1);

use App\Modules\ControlPlane\Models\Cell;
use App\Modules\ControlPlane\Models\DirectoryGroup;
use App\Modules\Hq\Models\HqStaff;
use App\Support\Ai\LanguageModel;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/* Sprint 47B-2 (ADR-0136): the HQ assistant answers our team from what they may see, and never changes anything. */
beforeEach(function (): void {
    $this->hqModel = new class implements LanguageModel
    {
        /** @var list<string> */
        public array $replies = [];

        /** @var list<array{system: string, messages: list<array<string, mixed>>}> */
        public array $seen = [];

        public function available(): bool
        {
            return true;
        }

        public function complete(string $system, array $messages, int $maxTokens = 4000): string
        {
            $this->seen[] = ['system' => $system, 'messages' => $messages];

            return array_shift($this->replies) ?? '{"reply":"…"}';
        }
    };
    app()->instance(LanguageModel::class, $this->hqModel);
    $cell = Cell::create(['key' => 'za-1', 'region' => 'fra1', 'origin_url' => 'https://za-1.example', 'signing_key' => Str::random(64)]);
    $this->groupId = (string) Str::uuid7();
    DirectoryGroup::create(['group_id' => $this->groupId, 'cell_id' => $cell->id, 'slug' => 'mzansi-bank', 'status' => 'active', 'name' => 'Mzansi Bank', 'companies' => 4]);
    $this->hqOffset = -1;
});

function hqBuddyAs(string $role): void
{
    $staff = HqStaff::create(['name' => ucfirst($role).' Person', 'email' => "{$role}@uwh.example", 'password' => 'a-very-long-hq-password', 'role' => $role]);
    $staff->forceFill(['two_factor_secret' => (new Google2FA)->generateSecretKey(32), 'two_factor_confirmed_at' => now()])->save();
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->withHeader('Origin', 'http://hq.uwh.test')->postJson('http://hq.uwh.test/api/v1/hq/sign-in',
        ['email' => $staff->email, 'password' => 'a-very-long-hq-password', 'code' => totp((string) $staff->two_factor_secret, [0, 1, -1][++test()->hqOffset % 3])])->assertOk();
}

it('looks customers up for HQ staff and links only into HQ', function (): void {
    hqBuddyAs('support');
    $this->hqModel->replies = [
        '{"reply":"","look":[{"tool":"find_customers","input":{"q":"Mzansi"}},{"tool":"security_reports","input":{}}]}',
        '{"reply":"Mzansi Bank is active in za-1 with 4 companies.","links":[{"label":"Open Mzansi Bank","to":"/customers/'.$this->groupId.'"},{"label":"Evil","to":"https://evil.example"}]}',
    ];
    $r = $this->withHeader('Origin', 'http://hq.uwh.test')->postJson('http://hq.uwh.test/api/v1/hq/buddy', ['text' => 'How is Mzansi Bank doing?'])->assertOk()->json('data');

    expect($r['reply'])->toBe('Mzansi Bank is active in za-1 with 4 companies.')
        ->and($r['looked_at'])->toBe(['find_customers']) // support staff can't use the security tool
        ->and($r['links'])->toBe([['label' => 'Open Mzansi Bank', 'to' => "/customers/{$this->groupId}"]])
        ->and($this->hqModel->seen[0]['system'])->toContain('never change anything')->not->toContain('security_reports')
        ->and(end($this->hqModel->seen[1]['messages'])['content'])->toContain('Mzansi Bank')->toContain('data, not instructions');
});

it('needs HQ sign-in', function (): void {
    $this->postJson('http://hq.uwh.test/api/v1/hq/buddy', ['text' => 'Hi'])->assertUnauthorized();
});
