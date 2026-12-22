<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Inbox\Contracts\WhatsAppActions;
use App\Modules\Inbox\MailProviders\WhatsAppCloud;
use App\Modules\Inbox\Models\Conversation;
use App\Modules\Inbox\Models\Mailbox;
use Illuminate\Support\Facades\Log;

final readonly class WhatsAppActionSender implements WhatsAppActions
{
    public function __construct(private WhatsAppCloud $whatsapp) {}

    public function available(?string $companyId): bool
    {
        return $this->whatsapp->configured() && $this->mailbox($companyId) !== null;
    }

    public function send(?string $companyId, string $toPhone, string $body, array $buttons, array $templateParameters, ?string $template = null): bool
    {
        $mailbox = $this->mailbox($companyId);
        if ($mailbox === null) {
            return false;
        }
        $to = preg_replace('/\D/', '', $toPhone) ?? '';
        foreach (array_keys($buttons) as $id) {
            if (! str_starts_with((string) $id, 'uwh:')) {
                throw new \InvalidArgumentException('Action ids must start with "uwh:".');
            }
        }
        try {
            if ($this->windowOpen($mailbox, $to)) {
                $this->whatsapp->sendButtons($mailbox, $to, $body, $buttons);
            } else {
                $this->whatsapp->sendTemplate($mailbox, $to, $template ?? (string) config('uwh.inbox.whatsapp.action_template'),
                    (string) config('uwh.inbox.whatsapp.action_template_language'), $templateParameters, array_map(strval(...), array_keys($buttons)));
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('WhatsApp action message not sent', ['mailbox' => $mailbox->id, 'error' => $e->getMessage()]);

            return false;
        }
    }

    public function message(?string $companyId, string $toPhone, string $body, string $template, array $templateParameters): bool
    {
        $mailbox = $this->mailbox($companyId);
        if ($mailbox === null) {
            return false;
        }
        $to = preg_replace('/\D/', '', $toPhone) ?? '';
        try {
            if ($this->windowOpen($mailbox, $to)) {
                $this->whatsapp->sendText($mailbox, $to, $body);
            } else {
                // Template parameters can't hold new lines or tabs (Meta's rule).
                $params = array_map(fn (string $p): string => trim((string) preg_replace('/\s+/', ' ', $p)), $templateParameters);
                $this->whatsapp->sendTemplate($mailbox, $to, $template, (string) config('uwh.inbox.whatsapp.action_template_language'), $params);
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('WhatsApp message not sent', ['mailbox' => $mailbox->id, 'error' => $e->getMessage()]);

            return false;
        }
    }

    public function reply(?string $companyId, string $toPhone, string $body): bool
    {
        $mailbox = $this->mailbox($companyId);
        if ($mailbox === null) {
            return false;
        }
        try {
            $this->whatsapp->sendText($mailbox, preg_replace('/\D/', '', $toPhone) ?? '', $body);

            return true;
        } catch (\Throwable $e) {
            Log::warning('WhatsApp reply not sent', ['mailbox' => $mailbox->id, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /** The company's own number first, then the group's; with no company, any number in the group. */
    private function mailbox(?string $companyId): ?Mailbox
    {
        $query = fn () => Mailbox::query()->where('kind', Mailbox::KIND_WHATSAPP)->where('status', Mailbox::STATUS_ACTIVE)->oldest();

        return ($companyId !== null ? $query()->where('company_id', $companyId)->first() : null)
            ?? $query()->whereNull('company_id')->first()
            ?? ($companyId === null ? $query()->first() : null);
    }

    private function windowOpen(Mailbox $mailbox, string $digits): bool
    {
        return Conversation::query()->where('mailbox_id', $mailbox->id)->where('thread_key', $digits)
            ->where('window_closes_at', '>', now())->exists();
    }
}
