<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services\Banking;

use App\Support\Dates\SaDate;

/**
 * Reads bank statements as South African banks export them (Sprint 33A).
 *
 * - OFX (versions 1 and 2), which every big bank offers; its transaction ids
 *   make duplicates impossible.
 * - CSV in the shapes FNB, Absa, Standard Bank, Nedbank, Capitec and others
 *   use: any delimiter, preamble lines before the header, one amount column or
 *   money in / money out (and Capitec's separate fee column), dates as
 *   2026/12/24, 24/12/2026, 24 Dec 2026 or 20261224, amounts as "1 234,56",
 *   "-1,234.56", "R 1 234.56", "(500.00)" or "500.00 Dr".
 *
 * Columns are guessed from the header; a person can correct the guess, and
 * rows that can't be read are reported, never silently dropped.
 *
 * @phpstan-type Mapping array{date: int|null, description: int|null, reference: int|null, amount: int|null, money_in: int|null, money_out: int|null, fee: int|null, balance: int|null}
 * @phpstan-type Parsed array{date: string, description: string, reference: string|null, amount_minor: int, balance_minor: int|null, fitid: string|null}
 */
final class StatementParser
{
    private const SYNONYMS = [
        'date' => ['transaction date', 'trans date', 'posting date', 'post date', 'value date', 'date', 'datum'],
        'description' => ['description', 'transaction description', 'narrative', 'details', 'particulars', 'transaction details', 'memo', 'payee'],
        'reference' => ['reference', 'ref', 'your reference', 'cheque number', 'cheque no'],
        'amount' => ['amount', 'transaction amount', 'value', 'amount (zar)'],
        'money_in' => ['money in', 'credit', 'credits', 'deposit', 'deposits', 'paid in', 'credit amount'],
        'money_out' => ['money out', 'debit', 'debits', 'withdrawal', 'withdrawals', 'paid out', 'debit amount'],
        'fee' => ['fee', 'fees', 'bank charges', 'charges'],
        'balance' => ['balance', 'running balance', 'available balance'],
    ];

    /**
     * @param  Mapping|null  $mapping  a person's corrections to the guessed columns
     * @return array{format: string, headers: list<string>, mapping: Mapping|null, lines: list<Parsed>, errors: list<array{row: int, problem: string}>}
     */
    public function parse(string $content, ?array $mapping = null): array
    {
        $content = self::utf8($content);
        if (preg_match('/<OFX>|OFXHEADER/i', $content) === 1) {
            return $this->ofx($content);
        }

        return $this->csv($content, $mapping);
    }

    /** @return array{format: string, headers: list<string>, mapping: null, lines: list<Parsed>, errors: list<array{row: int, problem: string}>} */
    private function ofx(string $content): array
    {
        $lines = [];
        $errors = [];
        preg_match_all('/<STMTTRN>(.*?)(?:<\/STMTTRN>|(?=<STMTTRN>)|(?=<\/BANKTRANLIST>))/is', $content, $m);
        foreach ($m[1] as $i => $block) {
            $tag = static fn (string $t): ?string => preg_match('/<'.$t.'>\s*([^<\r\n]*)/i', $block, $x) === 1 && trim($x[1]) !== '' ? html_entity_decode(trim($x[1]), ENT_QUOTES | ENT_XML1) : null;
            $date = self::date(substr((string) $tag('DTPOSTED'), 0, 8));
            $amount = self::amount((string) $tag('TRNAMT'));
            if ($date === null || $amount === null) {
                $errors[] = ['row' => $i + 1, 'problem' => 'This transaction has no readable date or amount.'];

                continue;
            }
            $name = $tag('NAME');
            $memo = $tag('MEMO');
            $description = trim(implode(' · ', array_unique(array_filter([$name, $memo]))));
            $lines[] = ['date' => $date, 'description' => $description !== '' ? mb_substr($description, 0, 300) : 'No description', 'reference' => $tag('CHECKNUM') ?? $tag('REFNUM'),
                'amount_minor' => $amount, 'balance_minor' => null, 'fitid' => $tag('FITID')];
        }
        if ($lines === [] && $errors === []) {
            $errors[] = ['row' => 0, 'problem' => 'We couldn’t find any transactions in this OFX file.'];
        }

        return ['format' => 'ofx', 'headers' => [], 'mapping' => null, 'lines' => $lines, 'errors' => $errors];
    }

    /**
     * @param  Mapping|null  $override
     * @return array{format: string, headers: list<string>, mapping: Mapping|null, lines: list<Parsed>, errors: list<array{row: int, problem: string}>}
     */
    private function csv(string $content, ?array $override): array
    {
        $raw = preg_split('/\r\n|\r|\n/', $content) ?: [];
        $delimiter = self::delimiter(array_slice($raw, 0, 40));
        $rows = [];
        foreach ($raw as $line) {
            if (trim($line) === '') {
                continue;
            }
            $rows[] = array_map(static fn (?string $c): string => trim((string) $c, " \t\"'"), str_getcsv($line, $delimiter, '"', ''));
        }
        [$headerIndex, $mapping] = self::findHeader($rows);
        $headers = $headerIndex !== null ? $rows[$headerIndex] : ($rows[0] ?? []); // without a header, the first row helps a person pick columns
        if ($override !== null) {
            $mapping = $override;
        }
        if ($mapping === null || $mapping['date'] === null || ($mapping['amount'] === null && $mapping['money_in'] === null && $mapping['money_out'] === null)) {
            return ['format' => 'csv', 'headers' => $headers, 'mapping' => $mapping, 'lines' => [],
                'errors' => [['row' => 0, 'problem' => 'We couldn’t tell which columns hold the date and the amount. Pick them below.']]];
        }
        $lines = [];
        $errors = [];
        foreach ($rows as $i => $row) {
            if ($headerIndex !== null && $i <= $headerIndex) {
                continue;
            }
            $cell = static fn (?int $c): string => $c === null ? '' : (string) ($row[$c] ?? '');
            $date = self::date($cell($mapping['date']));
            if ($date === null) {
                if (preg_match('/\d/', $cell($mapping['date'])) === 1 && count(array_filter($row, static fn (string $c): bool => $c !== '')) > 2) {
                    $errors[] = ['row' => $i + 1, 'problem' => 'The date “'.mb_substr($cell($mapping['date']), 0, 30).'” isn’t one we can read.'];
                }

                continue; // preamble, totals and balance rows have no date
            }
            if ($mapping['amount'] !== null) {
                $amount = self::amount($cell($mapping['amount']));
            } else {
                $in = self::amount($cell($mapping['money_in'])) ?? 0;
                $out = self::amount($cell($mapping['money_out'])) ?? 0;
                $amount = ($cell($mapping['money_in']) === '' && $cell($mapping['money_out']) === '') ? null : abs($in) - abs($out);
            }
            if ($amount !== null && $mapping['fee'] !== null) {
                $amount -= abs(self::amount($cell($mapping['fee'])) ?? 0);
            }
            if ($amount === null) {
                $errors[] = ['row' => $i + 1, 'problem' => 'The amount on this row isn’t one we can read.'];

                continue;
            }
            $description = $cell($mapping['description']);
            $lines[] = ['date' => $date, 'description' => $description !== '' ? mb_substr($description, 0, 300) : 'No description',
                'reference' => $cell($mapping['reference']) !== '' ? mb_substr($cell($mapping['reference']), 0, 120) : null,
                'amount_minor' => $amount, 'balance_minor' => $mapping['balance'] !== null ? self::amount($cell($mapping['balance'])) : null, 'fitid' => null];
        }
        if ($lines === [] && $errors === []) {
            $errors[] = ['row' => 0, 'problem' => 'We couldn’t find any transactions in this file.'];
        }

        return ['format' => 'csv', 'headers' => $headers, 'mapping' => $mapping, 'lines' => $lines, 'errors' => $errors];
    }

    /**
     * The header row (within the first 30) and the columns it names; else a guess from the data.
     *
     * @param  list<list<string>>  $rows
     * @return array{0: int|null, 1: Mapping|null}
     */
    private static function findHeader(array $rows): array
    {
        foreach (array_slice($rows, 0, 30, true) as $i => $row) {
            $map = self::mapHeaders($row);
            if ($map['date'] !== null && ($map['amount'] !== null || $map['money_in'] !== null || $map['money_out'] !== null)) {
                return [$i, $map];
            }
        }
        // No header (some Nedbank and Absa exports): date first, amount the first number after the description.
        foreach (array_slice($rows, 0, 30) as $row) {
            $dateCol = null;
            foreach ($row as $c => $v) {
                if (self::date($v) !== null) {
                    $dateCol = $c;
                    break;
                }
            }
            if ($dateCol === null) {
                continue;
            }
            $desc = null;
            $numbers = [];
            foreach ($row as $c => $v) {
                if ($c === $dateCol || $v === '') {
                    continue;
                }
                if (self::amount($v) !== null) {
                    $numbers[] = $c;
                } elseif ($desc === null) {
                    $desc = $c;
                }
            }
            if ($numbers !== []) {
                return [null, ['date' => $dateCol, 'description' => $desc, 'reference' => null, 'amount' => $numbers[0], 'money_in' => null, 'money_out' => null, 'fee' => null, 'balance' => $numbers[1] ?? null]];
            }
        }

        return [null, null];
    }

    /**
     * @param  list<string>  $row
     * @return Mapping
     */
    private static function mapHeaders(array $row): array
    {
        $map = ['date' => null, 'description' => null, 'reference' => null, 'amount' => null, 'money_in' => null, 'money_out' => null, 'fee' => null, 'balance' => null];
        foreach (self::SYNONYMS as $field => $names) {
            foreach ($names as $name) { // the first (most specific) name wins
                foreach ($row as $c => $header) {
                    $h = mb_strtolower(trim(preg_replace('/\s+/', ' ', $header) ?? ''));
                    if ($h === $name && ! in_array($c, $map, true)) {
                        $map[$field] = $c;
                        break 2;
                    }
                }
            }
        }

        return $map;
    }

    /** @param list<string> $sample */
    private static function delimiter(array $sample): string
    {
        $best = ',';
        $bestScore = 0;
        foreach ([',', ';', "\t", '|'] as $d) {
            $counts = array_values(array_filter(array_map(static fn (string $l): int => substr_count($l, $d), $sample)));
            if ($counts === []) {
                continue;
            }
            $mode = array_count_values($counts);
            arsort($mode);
            $score = (int) reset($mode) * (int) array_key_first($mode);
            if ($score > $bestScore) {
                [$best, $bestScore] = [$d, $score];
            }
        }

        return $best;
    }

    /** A date as banks write it; day before month when unclear (South Africa). */
    public static function date(string $value): ?string
    {
        $v = trim($value);
        if ($v === '') {
            return null;
        }
        $formats = ['!Y/m/d', '!Y-m-d', '!Ymd', '!d/m/Y', '!d-m-Y', '!d.m.Y', '!d M Y', '!d F Y', '!j M Y', '!d-M-Y', '!d/m/y', '!Y/m/d H:i:s', '!Y-m-d H:i:s', '!d/m/Y H:i'];
        foreach ($formats as $f) {
            $d = \DateTimeImmutable::createFromFormat($f, $v);
            $errors = \DateTimeImmutable::getLastErrors();
            if ($d !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                $year = (int) $d->format('Y');
                if ($year >= 1990 && $year <= (int) SaDate::todayImmutable()->addYear()->format('Y')) {
                    return $d->format('Y-m-d');
                }
            }
        }

        return null;
    }

    /** An amount as banks write it, in cents; null if it isn't one. */
    public static function amount(string $value): ?int
    {
        $v = trim(str_replace(["\u{00A0}", "\u{202F}"], ' ', $value));
        if ($v === '') {
            return null;
        }
        $negative = false;
        if (preg_match('/^\((.*)\)$/', $v, $m) === 1) {
            $negative = true;
            $v = $m[1];
        }
        if (preg_match('/\s*(dr|cr)\.?$/i', $v, $m) === 1) {
            $negative = strtolower($m[1]) === 'dr';
            $v = substr($v, 0, -strlen($m[0]));
        }
        $v = preg_replace('/^(zar|r)\s*/i', '', trim($v)) ?? '';
        if (str_starts_with($v, '-')) {
            $negative = ! $negative;
            $v = substr($v, 1);
        } elseif (str_starts_with($v, '+')) {
            $v = substr($v, 1);
        }
        $v = str_replace(' ', '', $v);
        if (preg_match('/^\d[\d,.]*$/', $v) !== 1) {
            return null;
        }
        $lastDot = strrpos($v, '.');
        $lastComma = strrpos($v, ',');
        $sep = max($lastDot === false ? -1 : $lastDot, $lastComma === false ? -1 : $lastComma);
        if ($sep >= 0 && strlen($v) - $sep - 1 <= 2 && strlen($v) - $sep - 1 >= 1) {
            $whole = preg_replace('/[.,]/', '', substr($v, 0, $sep)) ?? '';
            $cents = str_pad(substr($v, $sep + 1), 2, '0');
        } else {
            $whole = preg_replace('/[.,]/', '', $v) ?? '';
            $cents = '00';
        }
        if ($whole === '' || strlen($whole) > 13) {
            return $whole === '' && $cents !== '00' ? ($negative ? -1 : 1) * (int) $cents : null;
        }
        $minor = (int) $whole * 100 + (int) $cents;

        return $negative ? -$minor : $minor;
    }

    private static function utf8(string $content): string
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        return $content;
    }
}
