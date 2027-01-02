<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Charts\ChartTemplates;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\Book;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Support\Dates\SaDate;
use App\Support\Http\ProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A company's books: setting them up from an industry chart, the financial
 * year and its months, and closing months (Sprint 32A, ADR-0086).
 *
 * A closed month is one on or before the lock date: nothing dated in it can
 * be posted or changed. Closing moves the lock date forward; reopening moves
 * it back, needs a reason and a separate permission, and is audited.
 */
final readonly class Books
{
    public function __construct(private AuditTrail $audit) {}

    public function find(string $companyId): ?Book
    {
        return Book::query()->where('company_id', $companyId)->first();
    }

    public function get(string $companyId): Book
    {
        return $this->find($companyId) ?? throw new ProblemException(409, 'no-books', 'Set up the books first', 'This company’s books aren’t set up yet. Open Accounting and pick your industry; it takes a minute.');
    }

    public function setUp(string $companyId, string $industry, int $yearEndMonth, string $startsOn, string $userId): Book
    {
        if ($this->find($companyId) !== null) {
            throw new ProblemException(409, 'already-set-up', 'Already set up', 'This company’s books are already set up.');
        }
        if (! isset(ChartTemplates::INDUSTRIES[$industry])) {
            throw new ProblemException(422, 'unknown-industry', 'Pick an industry', 'Pick the industry closest to yours; you can add and rename accounts after.');
        }

        return DB::transaction(function () use ($companyId, $industry, $yearEndMonth, $startsOn, $userId): Book {
            $book = Book::query()->create([
                'company_id' => $companyId, 'template' => $industry, 'year_end_month' => $yearEndMonth,
                'starts_on' => $startsOn, 'created_by' => $userId,
            ]);
            $now = now();
            $rows = array_map(static fn (array $a): array => [
                ...$a, 'id' => (string) Str::uuid7(), 'group_id' => $book->group_id, 'company_id' => $companyId,
                'created_at' => $now, 'updated_at' => $now,
            ], ChartTemplates::accounts($industry));
            Account::query()->insert($rows);
            $this->audit->record('accounting.books.set_up', 'company', $companyId, changes: ['after' => ['industry' => $industry, 'year_end_month' => $yearEndMonth, 'accounts' => count($rows)]], companyId: $companyId);

            return $book;
        });
    }

    /**
     * First and last day of the financial year a date falls in.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function yearOf(Book $book, CarbonImmutable $date): array
    {
        $end = $date->month <= $book->year_end_month
            ? $date->setDate($date->year, $book->year_end_month, 1)->endOfMonth()->startOfDay()
            : $date->setDate($date->year + 1, $book->year_end_month, 1)->endOfMonth()->startOfDay();

        return [$end->subYear()->addDay()->startOfMonth(), $end];
    }

    /**
     * The current and previous financial years, month by month.
     *
     * @return list<array{label: string, from: string, to: string, months: list<array{label: string, from: string, to: string, closed: bool}>}>
     */
    public function years(Book $book, ?CarbonImmutable $today = null): array
    {
        $today ??= SaDate::todayImmutable();
        [$from] = self::yearOf($book, $today);
        $years = [];
        foreach ([$from->subYear(), $from] as $start) {
            $end = $start->addYear()->subDay();
            $months = [];
            for ($m = $start; $m <= $end; $m = $m->addMonth()) {
                $last = $m->endOfMonth()->startOfDay();
                $months[] = ['label' => $m->format('M Y'), 'from' => $m->toDateString(), 'to' => $last->toDateString(), 'closed' => $book->lock_date !== null && $last->lte($book->lock_date)];
            }
            $years[] = ['label' => 'Year ending '.$end->format('j M Y'), 'from' => $start->toDateString(), 'to' => $end->toDateString(), 'months' => $months];
        }

        return $years;
    }

    /** Close every month up to and including the one this date ends. */
    public function close(Book $book, string $through): Book
    {
        $date = CarbonImmutable::parse($through)->endOfMonth()->startOfDay();
        if ($date->gte(SaDate::todayImmutable()->startOfMonth())) {
            throw new ProblemException(422, 'month-not-over', 'That month isn’t over', 'You can close a month once it has ended.');
        }
        if ($book->lock_date !== null && $date->lte($book->lock_date)) {
            throw new ProblemException(409, 'already-closed', 'Already closed', 'That month is already closed.');
        }
        $before = $book->lock_date?->toDateString();
        $book->fill(['lock_date' => $date->toDateString()])->save();
        $this->audit->record('accounting.period.closed', 'company', $book->company_id, changes: ['before' => ['lock_date' => $before], 'after' => ['lock_date' => $date->toDateString()]], companyId: $book->company_id);

        return $book;
    }

    /** Reopen months back to a date (or all of them), with a reason the audit log keeps. */
    public function reopen(Book $book, ?string $through, string $reason): Book
    {
        if ($book->lock_date === null) {
            throw new ProblemException(409, 'nothing-closed', 'Nothing is closed', 'No months are closed yet.');
        }
        $date = $through === null ? null : CarbonImmutable::parse($through)->endOfMonth()->startOfDay();
        if ($date !== null && $date->gte($book->lock_date)) {
            throw new ProblemException(422, 'not-earlier', 'Pick an earlier month', 'To reopen, pick a month before the last closed one.');
        }
        $before = $book->lock_date->toDateString();
        $book->fill(['lock_date' => $date?->toDateString()])->save();
        $this->audit->record('accounting.period.reopened', 'company', $book->company_id, changes: ['before' => ['lock_date' => $before], 'after' => ['lock_date' => $date?->toDateString(), 'reason' => $reason]], companyId: $book->company_id);

        return $book;
    }

    /** Refuse anything dated in a closed month. */
    public static function assertOpen(Book $book, string $date): void
    {
        if ($book->lock_date !== null && CarbonImmutable::parse($date)->lte($book->lock_date)) {
            throw new ProblemException(409, 'month-closed', 'That month is closed', 'The books are closed up to '.$book->lock_date->format('j M Y').'. Date it after that, or ask an owner to reopen the month.');
        }
    }
}
