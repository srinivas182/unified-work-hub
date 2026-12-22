<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Clients\Contracts\ClientDirectory;
use App\Modules\Sales\Contracts\Leads;
use App\Modules\Sales\Permissions;
use App\Support\Ai\LanguageModel;

/**
 * Leads from the inbox (Sprint 21D). The AI reads the message and suggests
 * a title, the client's name and a value; the person checks and confirms.
 * Customer text is sent to the AI provider only to draft this, never for
 * training (POPIA).
 */
final readonly class LeadService implements Leads
{
    public function __construct(private LanguageModel $ai, private Deals $deals, private ClientDirectory $clients, private SalesAccess $access) {}

    public function draft(string $subject, string $text, ?string $contactName, ?string $contactEmail): array
    {
        $fallback = [
            'title' => mb_substr(trim($subject) !== '' ? trim($subject) : (strtok(trim($text), "\n") ?: 'New enquiry'), 0, 160),
            'client_name' => self::guessName($contactName, $contactEmail),
            'value_minor' => self::guessValue($subject.' '.$text),
            'from_ai' => false,
        ];
        if (! $this->ai->available()) {
            return $fallback;
        }
        try {
            $answer = $this->ai->complete(
                'You read a customer message sent to a small South African business and suggest a sales lead. '
                .'Reply with JSON only: {"title": "what they need, 3 to 8 words", "client_name": "the business or person asking", "value_rand": number or null}. '
                .'Only give value_rand if the message states an amount or budget. Never invent one.',
                [['role' => 'user', 'content' => "From: {$contactName} <{$contactEmail}>\nSubject: {$subject}\n\n".mb_substr($text, 0, 3000)]],
                300,
            );
            $json = json_decode((string) preg_replace('/^[^{]*|[^}]*$/', '', $answer), true);
            if (! is_array($json)) {
                return $fallback;
            }
            $title = is_string($json['title'] ?? null) && trim($json['title']) !== '' ? mb_substr(trim($json['title']), 0, 160) : $fallback['title'];
            $name = is_string($json['client_name'] ?? null) && trim($json['client_name']) !== '' ? mb_substr(trim($json['client_name']), 0, 120) : $fallback['client_name'];
            $value = is_numeric($json['value_rand'] ?? null) && (float) $json['value_rand'] > 0 ? (int) round((float) $json['value_rand'] * 100) : $fallback['value_minor'];

            return ['title' => $title, 'client_name' => $name, 'value_minor' => $value, 'from_ai' => true];
        } catch (\Throwable) {
            return $fallback;
        }
    }

    public function create(string $companyId, array $lead, string $sourceModule, string $sourceId): array
    {
        $this->access->assert(Permissions::MANAGE, $companyId, 'You can’t add deals for this company.');
        $client = $this->clients->remember($lead['client_name'], $lead['contact_email'], $lead['contact_phone'], $companyId);
        $deal = $this->deals->create($companyId, [
            'title' => $lead['title'], 'value_minor' => $lead['value_minor'], 'client_id' => $client->id,
            'owner_id' => $lead['owner_id'], 'expected_close_on' => null, 'stage_id' => null,
            'source_module' => $sourceModule, 'source_id' => $sourceId,
        ]);

        return ['id' => (string) $deal['id'], 'title' => (string) $deal['title'], 'client_id' => $client->id];
    }

    private static function guessName(?string $contactName, ?string $email): string
    {
        if ($contactName !== null && trim($contactName) !== '') {
            return mb_substr(trim($contactName), 0, 120);
        }
        $domain = $email !== null ? strtolower((string) substr(strrchr($email, '@') ?: '', 1)) : '';
        $free = ['gmail.com', 'yahoo.com', 'outlook.com', 'hotmail.com', 'icloud.com', 'live.com', 'mweb.co.za', 'telkomsa.net'];
        if ($domain !== '' && ! in_array($domain, $free, true)) {
            return ucwords(str_replace(['-', '_'], ' ', explode('.', $domain)[0]));
        }

        return $email ?? 'New client';
    }

    /** "R45 000", "R 12,500.00", "budget of 30000 rand". */
    private static function guessValue(string $text): ?int
    {
        if (preg_match('/\bR\s?(\d{1,3}(?:[ ,]\d{3})+|\d+)(?:[.,](\d{2}))?\b/u', $text, $m) === 1
            || preg_match('/\b(\d{1,3}(?:[ ,]\d{3})+|\d{3,})\s?(?:rand|zar)\b/iu', $text, $m) === 1) {
            $rand = (int) preg_replace('/\D/', '', $m[1]);

            return $rand > 0 ? $rand * 100 + (int) ($m[2] ?? 0) : null;
        }

        return null;
    }
}
