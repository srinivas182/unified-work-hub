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
        ];
    }
}
