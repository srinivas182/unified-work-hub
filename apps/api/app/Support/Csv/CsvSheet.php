<?php

declare(strict_types=1);

namespace App\Support\Csv;

use App\Support\Http\ProblemException;

/**
 * A spreadsheet saved as CSV, for imports (Sprint 48B). Handles Excel's byte-order mark,
 * commas, semicolons or tabs, quoted line breaks, and finds columns by their heading.
 */
final readonly class CsvSheet
{
    /**
     * @param  list<string>  $header  lower-cased headings
     * @param  list<list<string>>  $rows
     */
    private function __construct(public array $header, public array $rows) {}

    public static function parse(string $csv, int $maxRows, string $what): self
    {
        $csv = (string) preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        $first = strtok($csv, "\r\n") ?: '';
        $counts = [',' => substr_count($first, ','), ';' => substr_count($first, ';'), "\t" => substr_count($first, "\t")];
        arsort($counts);
        $delimiter = (string) array_key_first($counts);
        $handle = fopen('php://memory', 'r+') ?: throw new \RuntimeException('No memory stream.');
        fwrite($handle, $csv);
        rewind($handle);
        $lines = [];
        while (($cells = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            if ($cells === [null] || implode('', array_map(fn (?string $c): string => trim((string) $c), $cells)) === '') {
                continue;
            }
            $lines[] = array_map(fn (?string $c): string => trim((string) $c), $cells);
            if (count($lines) > $maxRows + 1) {
                fclose($handle);
                throw self::fail("Up to {$maxRows} {$what} at a time. Split the file and import each part.");
            }
        }
        fclose($handle);
        if (count($lines) < 2) {
            throw self::fail("The file needs a heading row and at least one row of {$what}.");
        }

        return new self(array_map(fn (string $h): string => mb_strtolower($h), $lines[0]), array_slice($lines, 1));
    }

    /**
     * The first column whose heading is one of these.
     *
     * @param  list<string>  $names
     */
    public function column(array $names): ?int
    {
        foreach ($names as $name) {
            $i = array_search($name, $this->header, true);
            if ($i !== false) {
                return (int) $i;
            }
        }

        return null;
    }

    /**
     * Headings that no column was read from, so the person can rename them.
     *
     * @param  list<int|null>  $used
     * @return list<string>
     */
    public function unused(array $used): array
    {
        $out = [];
        foreach ($this->header as $i => $h) {
            if ($h !== '' && ! in_array($i, $used, true)) {
                $out[] = $h;
            }
        }

        return $out;
    }

    /** @param list<string> $row */
    public static function cell(array $row, ?int $column, int $max = 500): string
    {
        return $column === null ? '' : mb_substr(trim(strip_tags($row[$column] ?? '')), 0, $max);
    }

    public static function fail(string $why): ProblemException
    {
        return new ProblemException(422, 'validation', 'The spreadsheet needs fixing', $why, ['errors' => ['file' => [$why]]]);
    }
}
