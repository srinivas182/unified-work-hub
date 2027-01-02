<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Services;

/** Starter workflows (data, ADR-0008). Companies copy one and change it; nothing is hard-coded. */
final class Templates
{
    /** @return array<string, array{name: string, description: string, definition: array<string, mixed>}> */
    public static function all(): array
    {
        return [
            'urgent-job' => [
                'name' => 'Urgent jobs: get them moving',
                'description' => 'When an urgent job comes in, the owner gets a task to call the client, the client hears we’re on it, and the supervisor hears if it’s still open after an hour.',
                'definition' => ['steps' => [
                    ['id' => 'start', 'type' => 'trigger', 'event' => 'job.created', 'conditions' => [['field' => 'job.priority', 'op' => 'is', 'value' => 'urgent']], 'next' => 'tell-client'],
                    ['id' => 'tell-client', 'type' => 'message', 'to' => 'client', 'text' => 'Thanks, we’ve logged this as {{job.reference}} and someone is on it now.', 'next' => 'call'],
                    ['id' => 'call', 'type' => 'task', 'title' => 'Call the client about {{job.reference}}', 'assign' => ['kind' => 'job_owner'], 'due_in_minutes' => 30, 'next' => 'escalate'],
                    ['id' => 'escalate', 'type' => 'escalation', 'after_minutes' => 60, 'to' => [['kind' => 'role', 'role' => 'supervisor']], 'text' => 'This urgent job is still open after an hour.', 'next' => null],
                ]],
            ],
            'big-quote' => [
                'name' => 'Big quotes need approval',
                'description' => 'Quotes of R100 000 or more go for approval; once approved the client is told, and if not, the company owner hears about it.',
                'definition' => ['steps' => [
                    ['id' => 'start', 'type' => 'trigger', 'event' => 'job.status_changed', 'conditions' => [['field' => 'event.to', 'op' => 'is', 'value' => 'quoted']], 'next' => 'amount'],
                    ['id' => 'amount', 'type' => 'condition', 'label' => 'Quote is R100 000 or more', 'conditions' => [['field' => 'job.custom.quote_amount', 'op' => 'gte', 'value' => 100000]], 'then' => 'approve', 'else' => null],
                    ['id' => 'approve', 'type' => 'approval', 'subject_type' => 'quote', 'title' => 'Quote for {{job.reference}}: {{job.title}}', 'amount_field' => 'job.custom.quote_amount', 'approved' => 'tell-client', 'rejected' => 'owner'],
                    ['id' => 'tell-client', 'type' => 'message', 'to' => 'client', 'text' => 'Good news: your quote for {{job.reference}} is approved. We’ll be in touch to book the work.', 'next' => null],
                    ['id' => 'owner', 'type' => 'escalation', 'to' => [['kind' => 'role', 'role' => 'company_owner']], 'text' => 'A big quote was not approved. Please decide the next step with the client.', 'next' => null],
                ]],
            ],
            'whatsapp-enquiry' => [
                'name' => 'Enquiries from email and WhatsApp',
                'description' => 'When a message becomes a job, the client gets a reference number and the least busy supervisor gets it.',
                'definition' => ['steps' => [
                    ['id' => 'start', 'type' => 'trigger', 'event' => 'job.created', 'conditions' => [['field' => 'job.source', 'op' => 'is', 'value' => 'inbox']], 'next' => 'tell-client'],
                    ['id' => 'tell-client', 'type' => 'message', 'to' => 'client', 'text' => 'Thanks for your message. Your reference is {{job.reference}}.', 'next' => 'assign'],
                    ['id' => 'assign', 'type' => 'handover', 'to' => ['kind' => 'role', 'role' => 'supervisor'], 'next' => null],
                ]],
            ],
            // R4: starters for events outside jobs.
            'overdue-invoice' => [
                'name' => 'Overdue invoices: follow up',
                'description' => 'When an invoice becomes overdue, finance gets a task to call the client; if it’s R20 000 or more, the company owner is told too.',
                'definition' => ['steps' => [
                    ['id' => 'start', 'type' => 'trigger', 'event' => 'invoice.overdue', 'conditions' => [], 'next' => 'call'],
                    ['id' => 'call', 'type' => 'task', 'title' => 'Call the client about {{job.title}}', 'assign' => ['kind' => 'role', 'role' => 'finance'], 'due_in_minutes' => 480, 'next' => 'big'],
                    ['id' => 'big', 'type' => 'condition', 'label' => 'R20 000 or more still owed', 'conditions' => [['field' => 'event.amount', 'op' => 'gte', 'value' => 20000]], 'then' => 'owner', 'else' => null],
                    ['id' => 'owner', 'type' => 'escalation', 'to' => [['kind' => 'role', 'role' => 'company_owner']], 'text' => 'A big invoice is overdue: {{job.title}}.', 'next' => null],
                ]],
            ],
            'big-expense' => [
                'name' => 'Big expense claims need approval',
                'description' => 'Expense claims of R2 000 or more go for approval by your approval rules; if declined, the person’s supervisor is told.',
                'definition' => ['steps' => [
                    ['id' => 'start', 'type' => 'trigger', 'event' => 'expense.submitted', 'conditions' => [['field' => 'event.amount', 'op' => 'gte', 'value' => 2000]], 'next' => 'approve'],
                    ['id' => 'approve', 'type' => 'approval', 'subject_type' => 'expense', 'title' => '{{job.title}}', 'amount_field' => 'event.amount_cents', 'approved' => null, 'rejected' => 'tell'],
                    ['id' => 'tell', 'type' => 'escalation', 'to' => [['kind' => 'role', 'role' => 'supervisor']], 'text' => 'An expense claim was declined: {{job.title}}.', 'next' => null],
                ]],
            ],
            'long-leave' => [
                'name' => 'Long leave: plan cover',
                'description' => 'When someone asks for more than 5 days of leave, their supervisor gets a task to plan who covers their work.',
                'definition' => ['steps' => [
                    ['id' => 'start', 'type' => 'trigger', 'event' => 'leave.requested', 'conditions' => [['field' => 'event.days', 'op' => 'gt', 'value' => 5]], 'next' => 'cover'],
                    ['id' => 'cover', 'type' => 'task', 'title' => 'Plan cover: {{job.title}}', 'assign' => ['kind' => 'role', 'role' => 'supervisor'], 'due_in_minutes' => 960, 'next' => null],
                ]],
            ],
            'deal-won' => [
                'name' => 'Won deals: start the work',
                'description' => 'When a deal is won, the company owner gets a task to book the work and send the welcome, so nothing falls between sales and delivery.',
                'definition' => ['steps' => [
                    ['id' => 'start', 'type' => 'trigger', 'event' => 'deal.won', 'conditions' => [], 'next' => 'book'],
                    ['id' => 'book', 'type' => 'task', 'title' => 'Book the work and welcome the client: {{job.title}}', 'assign' => ['kind' => 'role', 'role' => 'company_owner'], 'due_in_minutes' => 480, 'next' => null],
                ]],
            ],
        ];
    }
}
