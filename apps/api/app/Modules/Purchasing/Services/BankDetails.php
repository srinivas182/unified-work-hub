<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\People;
use App\Modules\Integrations\Contracts\CompanyMail;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Models\SupplierBankAccount;
use App\Support\Http\ProblemException;
use App\Support\Mail\DocumentEmail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Supplier bank details (Sprint 23D, ADR-0053). Most payment fraud ends with
 * "please pay our new account", so a new account never takes effect from an
 * email, a portal form or one person: it stays pending until a second person
 * (not whoever asked) phones the supplier on the number that was on file
 * before the request, and records that call. The supplier's contact on file
 * is told about every request, so they can raise the alarm.
 */
final readonly class BankDetails
{
    public const BANKS = ['ABSA', 'Capitec', 'Discovery Bank', 'FNB', 'Investec', 'Nedbank', 'Standard Bank', 'TymeBank', 'African Bank', 'Bidvest Bank', 'Other'];

    public function __construct(
        private PurchasingAccess $access,
        private Suppliers $suppliers,
        private CompanyMail $mail,
        private Organisations $organisations,
        private People $people,
        private AuditTrail $audit,
    ) {}

    /** @return array{current: array<string, mixed>|null, pending: array<string, mixed>|null, history: list<array<string, mixed>>} */
    public function for(Supplier $s, bool $staff = true): array
    {
        $rows = SupplierBankAccount::query()->where('supplier_id', $s->id)->orderByDesc('created_at')->limit(20)->get();
        $current = $rows->firstWhere('status', SupplierBankAccount::VERIFIED);
        $pending = $rows->firstWhere('status', SupplierBankAccount::PENDING);

        return [
            'current' => $current instanceof SupplierBankAccount ? $this->present($current, $staff) : null,
            'pending' => $pending instanceof SupplierBankAccount ? $this->present($pending, $staff) : null,
            'history' => $staff ? array_values($rows->whereNotIn('status', [SupplierBankAccount::PENDING])->map(fn (SupplierBankAccount $a): array => $this->present($a, true))->all()) : [],
        ];
    }

    public function hasPendingChange(string $supplierId): bool
    {
        return SupplierBankAccount::query()->where(['supplier_id' => $supplierId, 'status' => SupplierBankAccount::PENDING])->exists();
    }

    /**
     * For paying (Sprint R3): each supplier's checked account, if any, and whether a change is waiting to be checked.
     *
     * @param  list<string>  $supplierIds
     * @return array<string, array{verified: SupplierBankAccount|null, pending: bool}>
     */
    public function payingStatus(array $supplierIds): array
    {
        $out = [];
        if ($supplierIds === []) {
            return $out;
        }
        $rows = SupplierBankAccount::query()->whereIn('supplier_id', $supplierIds)->whereIn('status', [SupplierBankAccount::VERIFIED, SupplierBankAccount::PENDING])->get();
        foreach ($supplierIds as $id) {
            $verified = $rows->first(fn (SupplierBankAccount $a): bool => $a->supplier_id === $id && $a->status === SupplierBankAccount::VERIFIED);
            $out[$id] = ['verified' => $verified instanceof SupplierBankAccount ? $verified : null,
                'pending' => $rows->contains(fn (SupplierBankAccount $a): bool => $a->supplier_id === $id && $a->status === SupplierBankAccount::PENDING)];
        }

        return $out;
    }

    public function hasVerified(string $supplierId): bool
    {
        return SupplierBankAccount::query()->where(['supplier_id' => $supplierId, 'status' => SupplierBankAccount::VERIFIED])->exists();
    }

    /**
     * Asks for new bank details (staff or the supplier in the portal). Nothing changes until it's verified.
     *
     * @param  array{bank: string, account_holder: string, account_number: string, branch_code?: string|null, account_type?: string|null}  $data
     * @return array<string, mixed>
     */
    public function request(Supplier $s, array $data, string $via, ?string $name, ?string $letterId = null): array
    {
        if ($via === 'staff') {
            $this->assertManage();
        }
        $me = $this->access->userIdOrNull();
        $number = (string) preg_replace('/\D/', '', $data['account_number']);
        DB::transaction(function () use ($s, $data, $via, $name, $letterId, $me, $number): void {
            SupplierBankAccount::query()->where(['supplier_id' => $s->id, 'status' => SupplierBankAccount::PENDING])
                ->update(['status' => SupplierBankAccount::REJECTED, 'call_note' => 'A newer request replaced this one.', 'decided_at' => Carbon::now()]);
            SupplierBankAccount::query()->create([
                'supplier_id' => $s->id, 'status' => SupplierBankAccount::PENDING, 'bank' => $data['bank'], 'account_holder' => trim($data['account_holder']),
                'account_number' => $number, 'account_last4' => substr($number, -4), 'branch_code' => $data['branch_code'] ?? null, 'account_type' => $data['account_type'] ?? null,
                'requested_via' => $via, 'requested_by' => $via === 'staff' ? $me : null,
                'requested_by_name' => $name !== null ? mb_substr($name, 0, 160) : ($me !== null ? ($this->people->names([$me])[$me] ?? null) : null),
                'letter_document_id' => $letterId,
                // The number to phone is the one on file *before* this request: a fraudster's number in the same email doesn't count.
                'called_number' => $s->phone,
            ]);
        });
        $this->audit->record('purchasing.supplier.bank_requested', 'supplier', $s->id, null, ['after' => ['via' => $via, 'bank' => $data['bank'], 'account_last4' => substr($number, -4)]]);
        $this->tellSupplier($s, 'Someone asked to change your bank details on file to an account ending '.substr($number, -4)." at {$data['bank']}. "
            .'We won’t pay into it until we’ve phoned you to check. If you didn’t ask for this, phone us straight away.');

        return $this->for($s, $via === 'staff');
    }

    /**
     * A second person confirms the change after phoning the supplier on the number on file.
     *
     * @return array<string, mixed>
     */
    public function verify(string $accountId, bool $phoned, ?string $note): array
    {
        $this->assertManage();
        $a = $this->pendingAccount($accountId);
        $me = $this->access->userId();
        if ($a->requested_by === $me) {
            throw new ProblemException(403, 'same-person', 'Someone else must check', 'You asked for this change, so someone else must phone the supplier and confirm it.');
        }
        if (! $phoned) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Phone the supplier first, then tick that you did.', ['errors' => ['phoned' => ['Phone the supplier first.']]]);
        }
        if ($a->called_number === null && ($note === null || mb_strlen(trim($note)) < 10)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'There was no phone number on file. Say which number you phoned and where you found it (not from the request).',
                ['errors' => ['note' => ['Say which number you phoned and where you found it.']]]);
        }
        DB::transaction(function () use ($a, $me, $note): void {
            SupplierBankAccount::query()->where(['supplier_id' => $a->supplier_id, 'status' => SupplierBankAccount::VERIFIED])->update(['status' => SupplierBankAccount::REPLACED]);
            $a->forceFill(['status' => SupplierBankAccount::VERIFIED, 'decided_by' => $me, 'decided_at' => Carbon::now(), 'call_note' => $note !== null ? mb_substr(trim($note), 0, 500) : null])->save();
        });
        $s = $this->suppliers->find($a->supplier_id);
        $this->audit->record('purchasing.supplier.bank_verified', 'supplier', $s->id, null, ['after' => ['account_last4' => $a->account_last4, 'called' => $a->called_number]]);
        $this->tellSupplier($s, "Your bank details on file are now the account ending {$a->account_last4} at {$a->bank}. If you didn’t ask for this, phone us straight away.");

        return $this->for($s);
    }

    /** @return array<string, mixed> */
    public function reject(string $accountId, string $note): array
    {
        $this->assertManage();
        $a = $this->pendingAccount($accountId);
        $a->forceFill(['status' => SupplierBankAccount::REJECTED, 'decided_by' => $this->access->userId(), 'decided_at' => Carbon::now(), 'call_note' => mb_substr(trim($note), 0, 500)])->save();
        $s = $this->suppliers->find($a->supplier_id);
        $this->audit->record('purchasing.supplier.bank_rejected', 'supplier', $s->id, null, ['after' => ['account_last4' => $a->account_last4, 'note' => $note]]);

        return $this->for($s);
    }

    /** @return array<string, mixed> */
    private function present(SupplierBankAccount $a, bool $staff): array
    {
        $names = $staff ? $this->people->names(array_values(array_filter([$a->decided_by]))) : [];

        return array_filter([
            'id' => $staff ? $a->id : null, 'status' => $a->status, 'bank' => $a->bank, 'account_holder' => $a->account_holder, 'account_ending' => $a->account_last4,
            'branch_code' => $a->branch_code, 'account_type' => $a->account_type, 'requested_via' => $a->requested_via, 'requested_by' => $staff ? $a->requested_by_name : null,
            'requested_at' => $a->created_at->toIso8601String(), 'number_to_phone' => $staff ? $a->called_number : null,
            'decided_by' => $staff && $a->decided_by !== null ? ($names[$a->decided_by] ?? null) : null, 'decided_at' => $a->decided_at?->toIso8601String(),
            'note' => $staff ? $a->call_note : null,
            'asked_by_me' => $staff && $a->requested_by !== null && $a->requested_by === $this->access->userIdOrNull(),
        ], fn ($v) => $v !== null);
    }

    private function pendingAccount(string $id): SupplierBankAccount
    {
        $a = SupplierBankAccount::query()->find($id);
        if (! $a instanceof SupplierBankAccount || $a->status !== SupplierBankAccount::PENDING) {
            throw new ProblemException(409, 'conflict', 'Already decided', 'This bank change has already been decided, or a newer one replaced it.');
        }

        return $a;
    }

    private function tellSupplier(Supplier $s, string $line): void
    {
        if ($s->email === null) {
            return;
        }
        $company = $s->company_ids[0] ?? null;
        $group = $this->organisations->currentGroup()->name ?? 'us';
        $this->mail->mailer($company)->to($s->email)->send(new DocumentEmail('bank details', "Your bank details with {$group}", $group, 'Bank details',
            $s->contact_name ?? $s->name, [$line], null, null, null, '#0F766E', null, $this->mail->from($company)));
    }

    private function assertManage(): void
    {
        if (! $this->suppliers->canManage()) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t change suppliers’ bank details.');
        }
    }
}
