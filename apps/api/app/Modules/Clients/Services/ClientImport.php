<?php

declare(strict_types=1);

namespace App\Modules\Clients\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Clients\Models\Client;
use App\Modules\Clients\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Organisation\Contracts\WorkspaceStage;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Support\Facades\DB;

/**
 * Clients from a spreadsheet (CSV), for moving to Unified Work Hub
 * (Sprint 18, ADR-0033). First a check shows what each row will do; then
 * the good rows are added. Known contacts are added to the company, not
 * copied. Columns are found by their heading: name, email, phone (or cell,
 * mobile) and company.
 */
final readonly class ClientImport
{
    public const MAX_ROWS = 2000;

    public function __construct(private Access $access, private AuthFactory $auth, private Organisations $organisations, private AuditTrail $audit, private WorkspaceStage $stage) {}

    /**
     * @return array{rows: list<array{row: int, name: string, contact: string, company: string|null, status: string, message: string}>, new: int, added_to_company: int, errors: int, saved: bool}
     */
    public function run(string $csv, ?string $defaultCompany, bool $save): array
    {
        // Sprint 48B (ADR-0139): real client lists only once the workspace's hosting safeguards are confirmed.
        if (! $this->stage->allowsRealData()) {
            throw new ProblemException(409, 'real-data-not-yet', 'Not yet', 'Real client lists can be imported once Unified Work Hub confirms the hosting safeguards for your workspace. Until then, add a few made-up clients to try things out.');
        }
        $mine = array_values(array_filter($this->access->companiesWhere(Permissions::MANAGE), fn (string $c): bool => ! $this->access->isGuestIn($c)));
        if ($mine === []) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t add clients.');
        }
        $names = $this->organisations->companyNames();
        $byName = array_change_key_case(array_flip($names), CASE_LOWER);
        if ($defaultCompany !== null && ! in_array($defaultCompany, $mine, true)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose a company where you manage clients.', ['errors' => ['company_id' => ['Choose a company where you manage clients.']]]);
        }
        [$header, $lines] = $this->parse($csv);
        $col = fn (array $options): ?int => array_values(array_filter(array_map(fn (string $o): int|false => array_search($o, $header, true), $options), fn (int|false $i): bool => $i !== false))[0] ?? null;
        $nameCol = $col(['name', 'client', 'client name', 'company name', 'customer', 'customer name']);
        $emailCol = $col(['email', 'e-mail', 'email address', 'emails']);
        $phoneCol = $col(['phone', 'cell', 'cell number', 'mobile', 'phones', 'telephone', 'tel', 'whatsapp']);
        $companyCol = $col(['company', 'served by', 'usual company', 'our company']);
        if ($nameCol === null || ($emailCol === null && $phoneCol === null)) {
            throw new ProblemException(422, 'validation', 'The spreadsheet needs fixing', 'The first row needs headings: a “Name” column and an “Email” or “Phone” column.', ['errors' => ['file' => ['The first row needs headings: a “Name” column and an “Email” or “Phone” column.']]]);
        }

        $rows = [];
        $seen = [];
        $plan = [];
        foreach ($lines as $i => $cells) {
            $n = $i + 2;
            $name = trim(strip_tags((string) ($cells[$nameCol] ?? '')));
            $email = $emailCol !== null ? Contacts::email($cells[$emailCol] ?? null) : null;
            $phone = $phoneCol !== null ? Contacts::phone($cells[$phoneCol] ?? null) : null;
            $companyText = $companyCol !== null ? trim((string) ($cells[$companyCol] ?? '')) : '';
            $company = $companyText !== '' ? ($byName[mb_strtolower($companyText)] ?? null) : $defaultCompany;
            $contact = $email ?? $phone ?? '';
            $error = match (true) {
                $name === '' => 'No name.',
                $email === null && $phone === null => 'No valid email address or cell number.',
                $companyText !== '' && $company === null => "No company called “{$companyText}” in your group.",
                $company !== null && ! in_array($company, $mine, true) => 'You can’t add clients for '.($names[$company] ?? 'that company').'.',
                isset($seen[$email ?? '']) || isset($seen[$phone ?? '']) => 'Already in this file.',
                default => null,
            };
            if ($error === null) {
                $seen[$email ?? "-{$n}"] = true;
                $seen[$phone ?? "+{$n}"] = true;
                $existing = $this->lookup($email, $phone);
                $status = $existing === null ? 'new' : 'existing';
                $plan[] = ['existing' => $existing, 'name' => mb_substr($name, 0, 120), 'email' => $email, 'phone' => $phone, 'company' => $company];
            }
            $rows[] = [
                'row' => $n,
                'name' => $name,
                'contact' => $contact,
                'company' => $company !== null ? ($names[$company] ?? null) : null,
                'status' => $error !== null ? 'error' : $status,
                'message' => $error ?? ($status === 'new' ? 'Will be added.' : 'Already a client: '.($company !== null ? 'the company is added.' : 'nothing changes.')),
            ];
        }

        $new = count(array_filter($rows, fn (array $r): bool => $r['status'] === 'new'));
        $existing = count(array_filter($rows, fn (array $r): bool => $r['status'] === 'existing'));
        if ($save && $plan !== []) {
            DB::transaction(function () use ($plan): void {
                foreach ($plan as $p) {
                    if ($p['existing'] === null) {
                        Client::query()->create([
                            'name' => $p['name'], 'emails' => array_values(array_filter([$p['email']])), 'phones' => array_values(array_filter([$p['phone']])),
                            'home_company_id' => $p['company'], 'company_ids' => array_values(array_filter([$p['company']])), 'created_by' => $this->me(),
                        ]);
                    } elseif ($p['company'] !== null && ! in_array($p['company'], $p['existing']->company_ids, true)) {
                        $p['existing']->forceFill(['company_ids' => [...$p['existing']->company_ids, $p['company']], 'home_company_id' => $p['existing']->home_company_id ?? $p['company']])->save();
                    }
                }
            });
            $this->audit->record('clients.client.imported', 'client', null, $defaultCompany, ['after' => ['new' => $new, 'existing' => $existing]]);
        }

        return ['rows' => $rows, 'new' => $new, 'added_to_company' => $existing, 'errors' => count($rows) - $new - $existing, 'saved' => $save && $plan !== []];
    }

    /** @return array{0: list<string>, 1: list<list<string>>} */
    private function parse(string $csv): array
    {
        $csv = (string) preg_replace('/^\xEF\xBB\xBF/', '', $csv); // Excel's byte-order mark
        $lines = preg_split('/\r\n|\r|\n/', trim($csv)) ?: [];
        if (count($lines) < 2) {
            throw new ProblemException(422, 'validation', 'The spreadsheet needs fixing', 'The file needs a heading row and at least one client.', ['errors' => ['file' => ['The file needs a heading row and at least one client.']]]);
        }
        if (count($lines) - 1 > self::MAX_ROWS) {
            throw new ProblemException(422, 'validation', 'The spreadsheet needs fixing', 'Up to '.self::MAX_ROWS.' clients at a time.', ['errors' => ['file' => ['Up to '.self::MAX_ROWS.' clients at a time.']]]);
        }
        $delimiter = substr_count($lines[0], ';') > substr_count($lines[0], ',') ? ';' : ',';
        $header = array_map(fn (?string $h): string => mb_strtolower(trim((string) $h)), str_getcsv($lines[0], $delimiter, '"', ''));
        $rows = [];
        foreach (array_slice($lines, 1) as $line) {
            if (trim($line) !== '') {
                $rows[] = array_map(fn (?string $c): string => (string) $c, str_getcsv($line, $delimiter, '"', ''));
            }
        }

        return [$header, $rows];
    }

    private function lookup(?string $email, ?string $phone): ?Client
    {
        if ($email !== null && ($found = Client::query()->whereJsonContains('emails', $email)->first()) !== null) {
            return $found;
        }

        return $phone !== null ? Client::query()->whereJsonContains('phones', $phone)->first() : null;
    }

    private function me(): ?string
    {
        $id = $this->auth->guard()->id();

        return $id === null ? null : (string) $id;
    }
}
