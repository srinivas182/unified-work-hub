<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Roles\PermissionResolver;
use App\Modules\Identity\Roles\RoleCatalogue;
use App\Modules\Identity\Roles\SystemRole;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Organisation\Contracts\WorkspaceStage;
use App\Support\Csv\CsvSheet;
use App\Support\Http\ProblemException;
use App\Support\Identifiers\Identifier;

/**
 * Staff from a spreadsheet (Sprint 48B, ADR-0140): one invitation per row, with
 * the company and role from the row or the defaults chosen. First a check shows
 * what each row will do; then the good rows are invited, each on its own.
 */
final readonly class StaffImport
{
    public const MAX_ROWS = 500;

    public function __construct(private InvitationService $invitations, private RoleCatalogue $roles, private PermissionResolver $permissions,
        private Organisations $organisations, private WorkspaceStage $stage, private AuditTrail $audit) {}

    /**
     * @return array{rows: list<array{row: int, contact: string, company: string|null, role: string|null, status: string, message: string}>, unused_columns: list<string>, ready: int, invited: int, errors: int, saved: bool}
     */
    public function run(User $inviter, string $csv, ?string $defaultCompany, string $defaultRole, bool $save): array
    {
        if (! $this->stage->allowsRealData()) {
            throw new ProblemException(409, 'real-data-not-yet', 'Not yet', 'Real staff lists can be imported once Unified Work Hub confirms the hosting safeguards for your workspace. Until then, invite people one by one to try things out.');
        }
        $actor = $this->permissions->for($inviter->id);
        $names = $this->organisations->companyNames();
        $byName = array_change_key_case(array_flip($names), CASE_LOWER);
        $mine = array_values(array_filter(array_keys($names), fn (string $c): bool => $actor->allows('identity.invitation.create', $c)));
        if ($mine === []) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t invite people.');
        }
        $roles = [];
        foreach ($this->roles->all() as $r) {
            if ($r->level === SystemRole::LEVEL_COMPANY) {
                $roles[$r->key] = $r;
                $roles[mb_strtolower($r->name)] = $r;
            }
        }

        $sheet = CsvSheet::parse($csv, self::MAX_ROWS, 'people');
        $contactCol = $sheet->column(['email', 'e-mail', 'email address', 'cell', 'cell number', 'mobile', 'phone', 'whatsapp', 'contact']);
        $phoneCol = $sheet->column(['cell', 'cell number', 'mobile', 'phone', 'whatsapp']);
        $companyCol = $sheet->column(['company', 'business', 'branch']);
        $roleCol = $sheet->column(['role', 'job role', 'access']);
        if ($contactCol === null) {
            throw CsvSheet::fail('The first row needs headings, with an “Email” or “Cell” column.');
        }

        $rows = [];
        $plan = [];
        $seen = [];
        foreach ($sheet->rows as $i => $cells) {
            $n = $i + 2;
            $raw = CsvSheet::cell($cells, $contactCol, 254);
            if ($raw === '' && $phoneCol !== null) {
                $raw = CsvSheet::cell($cells, $phoneCol, 40);
            }
            $email = filter_var($raw, FILTER_VALIDATE_EMAIL) !== false ? mb_strtolower($raw) : null;
            $phone = $email === null ? Identifier::normalisePhone($raw) : null;
            $companyText = CsvSheet::cell($cells, $companyCol, 120);
            $company = $companyText !== '' ? ($byName[mb_strtolower($companyText)] ?? null) : $defaultCompany;
            $roleText = CsvSheet::cell($cells, $roleCol, 60);
            $role = $roles[mb_strtolower($roleText !== '' ? $roleText : $defaultRole)] ?? null;
            $key = $email ?? $phone;
            $error = match (true) {
                $key === null => 'No valid email address or cell number.',
                isset($seen[$key]) => 'Already in this file.',
                $companyText !== '' && $company === null => "No company called “{$companyText}” in your group.",
                $company === null => 'Say which company, or choose one for everyone.',
                ! in_array($company, $mine, true) => 'You can’t invite people to '.($names[$company] ?? 'that company').'.',
                $role === null => "No role called “{$roleText}”. Use one of: ".implode(', ', array_unique(array_map(fn (SystemRole $r): string => $r->name, $roles))).'.',
                default => null,
            };
            if ($key !== null) {
                $seen[$key] = true;
            }
            $rows[] = ['row' => $n, 'contact' => $key ?? $raw, 'company' => $company !== null ? ($names[$company] ?? null) : null, 'role' => $role?->name,
                'status' => $error === null ? 'ready' : 'error', 'message' => $error ?? 'Will get an invitation.'];
            if ($error === null && $company !== null && $role !== null) {
                $plan[count($rows) - 1] = [$company, $email, $phone, $role->key];
            }
        }

        $invited = 0;
        if ($save && $plan !== []) {
            foreach ($plan as $index => [$company, $email, $phone, $role]) {
                try {
                    $this->invitations->invite($inviter, $company, $email, $phone, $role);
                    $rows[$index] = [...$rows[$index], 'status' => 'invited', 'message' => $email !== null ? 'Invitation emailed.' : 'Invitation ready to send on WhatsApp.'];
                    $invited++;
                } catch (ProblemException $e) {
                    $rows[$index] = [...$rows[$index], 'status' => 'error', 'message' => $e->detail];
                }
            }
            $this->audit->record('identity.staff.imported', 'group', (string) $this->organisations->currentGroup()?->id, changes: ['after' => ['invited' => $invited, 'rows' => count($rows)]]);
        }

        return ['rows' => $rows, 'unused_columns' => $sheet->unused([$contactCol, $phoneCol, $companyCol, $roleCol]), 'ready' => count($plan), 'invited' => $invited, 'errors' => count(array_filter($rows, fn (array $r): bool => $r['status'] === 'error')), 'saved' => $save];
    }
}
