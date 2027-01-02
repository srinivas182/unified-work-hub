<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Engine;

/**
 * Everything that can start a workflow (R4, ADR-0170): job events, and events
 * from the other modules: money, leave, buying, sales, clients, time and pay.
 * One list for the rules, the builder, the plain-words description and the
 * AI drafter. Amounts are in rand (event.amount), with cents alongside for
 * approval steps (event.amount_cents).
 *
 * "on_job" triggers run on the job the event is about; the others open a
 * small job of their own, so tasks, approvals, messages and escalation work
 * the same way for every trigger.
 */
final class Triggers
{
    /** @var array<string, array{label: string, module: string, on_job: bool, fields: array<string, string>}> */
    public const ALL = [
        'job.created' => ['label' => 'a job is created', 'module' => 'work', 'on_job' => true, 'fields' => []],
        'job.status_changed' => ['label' => 'a job changes status', 'module' => 'work', 'on_job' => true, 'fields' => ['event.to' => 'the new status']],
        'job.priority_changed' => ['label' => 'a job’s priority changes', 'module' => 'work', 'on_job' => true, 'fields' => ['event.to' => 'the new priority']],
        'time_target.missed' => ['label' => 'a time target is missed', 'module' => 'targets', 'on_job' => true, 'fields' => ['event.kind' => 'which target (respond or fix)']],
        'variation.approved' => ['label' => 'a client approves a change on a site', 'module' => 'site', 'on_job' => true, 'fields' => ['event.amount' => 'the amount (R)']],
        'invoice.issued' => ['label' => 'an invoice is issued', 'module' => 'billing', 'on_job' => false,
            'fields' => ['event.amount' => 'the invoice total (R)', 'event.number' => 'the invoice number', 'event.client' => 'the client']],
        'payment.received' => ['label' => 'a client pays an invoice', 'module' => 'billing', 'on_job' => false,
            'fields' => ['event.amount' => 'the amount paid (R)', 'event.paid_in_full' => 'paid in full (yes or no)', 'event.method' => 'how they paid', 'event.number' => 'the invoice number']],
        'invoice.overdue' => ['label' => 'an invoice becomes overdue', 'module' => 'billing', 'on_job' => false,
            'fields' => ['event.amount' => 'what is still owed (R)', 'event.number' => 'the invoice number', 'event.client' => 'the client']],
        'quote.accepted' => ['label' => 'a client accepts a quote', 'module' => 'billing', 'on_job' => false,
            'fields' => ['event.amount' => 'the quote total (R)', 'event.number' => 'the quote number']],
        'expense.submitted' => ['label' => 'someone claims an expense', 'module' => 'expenses', 'on_job' => false,
            'fields' => ['event.amount' => 'the amount claimed (R)', 'event.category' => 'the category', 'event.person' => 'who claimed']],
        'expense.approved' => ['label' => 'an expense claim is approved', 'module' => 'expenses', 'on_job' => false,
            'fields' => ['event.amount' => 'the amount (R)', 'event.category' => 'the category']],
        'leave.requested' => ['label' => 'someone asks for leave', 'module' => 'leave', 'on_job' => false,
            'fields' => ['event.days' => 'how many days', 'event.type' => 'the kind of leave', 'event.person' => 'who asked']],
        'supplier_invoice.confirmed' => ['label' => 'a supplier invoice is confirmed', 'module' => 'purchasing', 'on_job' => false,
            'fields' => ['event.amount' => 'the invoice total (R)', 'event.supplier' => 'the supplier']],
        'goods.received' => ['label' => 'ordered goods arrive', 'module' => 'purchasing', 'on_job' => false,
            'fields' => ['event.amount' => 'the value received (R)', 'event.complete' => 'the whole order arrived (yes or no)']],
        'timesheet.approved' => ['label' => 'a timesheet is approved', 'module' => 'time', 'on_job' => false,
            'fields' => ['event.hours' => 'hours in the week', 'event.person' => 'whose timesheet']],
        'deal.won' => ['label' => 'a deal is won', 'module' => 'sales', 'on_job' => false,
            'fields' => ['event.amount' => 'the deal value (R)', 'event.name' => 'the deal']],
        'client.added' => ['label' => 'a new client is added', 'module' => 'clients', 'on_job' => false, 'fields' => ['event.name' => 'the client’s name']],
        'payrun.finalised' => ['label' => 'a pay run is finalised', 'module' => 'payroll', 'on_job' => false,
            'fields' => ['event.amount' => 'total take-home pay (R)', 'event.label' => 'the pay run']],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::ALL);
    }

    /** Rand from cents, for conditions people write in rand ("at least 50000"). */
    public static function rand(int $cents): float
    {
        return round($cents / 100, 2);
    }
}
