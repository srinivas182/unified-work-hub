<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Support\Ai\LanguageModel;

/**
 * Turns what someone said into the phone's keyboard microphone after a visit
 * or call into a tidy note, a next step and, where it's clear, the stage the
 * deal has reached (Sprint 21E). A suggestion only: the person saves it.
 */
final readonly class VisitNotes
{
    private const KINDS = ['call', 'visit', 'meeting', 'note'];

    public function __construct(private LanguageModel $ai) {}

    /**
     * @param  list<array{id: string, name: string}>  $stages  the deal's open stages, for the suggestion
     * @return array{kind: string, body: string, next_step: string|null, stage_id: string|null, from_ai: bool}
     */
    public function tidy(string $text, array $stages): array
    {
        $text = trim($text);
        $fallback = ['kind' => self::guessKind($text), 'body' => $text, 'next_step' => null, 'stage_id' => null, 'from_ai' => false];
        if (! $this->ai->available() || mb_strlen($text) < 10) {
            return $fallback;
        }
        try {
            $names = implode(', ', array_map(fn (array $s): string => $s['name'], $stages));
            $answer = $this->ai->complete(
                'A salesperson dictated this after talking to a client. Tidy it into a short note in plain English, keep every fact and amount, and invent nothing. '
                .'Reply with JSON only: {"kind": "call|visit|meeting|note", "body": "the tidy note", "next_step": "one short next step or null", "stage": "one of: '.$names.', or null if unclear"}.',
                [['role' => 'user', 'content' => mb_substr($text, 0, 4000)]],
                500,
            );
            $json = json_decode((string) preg_replace('/^[^{]*|[^}]*$/', '', $answer), true);
            if (! is_array($json) || ! is_string($json['body'] ?? null) || trim($json['body']) === '') {
                return $fallback;
            }
            $stage = null;
            foreach ($stages as $s) {
                if (is_string($json['stage'] ?? null) && strcasecmp(trim($json['stage']), $s['name']) === 0) {
                    $stage = $s['id'];
                }
            }

            return [
                'kind' => in_array($json['kind'] ?? null, self::KINDS, true) ? (string) $json['kind'] : $fallback['kind'],
                'body' => mb_substr(trim($json['body']), 0, 5000),
                'next_step' => is_string($json['next_step'] ?? null) && trim($json['next_step']) !== '' ? mb_substr(trim($json['next_step']), 0, 200) : null,
                'stage_id' => $stage,
                'from_ai' => true,
            ];
        } catch (\Throwable) {
            return $fallback;
        }
    }

    private static function guessKind(string $text): string
    {
        $t = strtolower($text);

        return match (true) {
            str_contains($t, 'visit') || str_contains($t, 'on site') || str_contains($t, 'went to') => 'visit',
            str_contains($t, 'meeting') || str_contains($t, 'met ') => 'meeting',
            str_contains($t, 'call') || str_contains($t, 'phoned') || str_contains($t, 'spoke') => 'call',
            default => 'note',
        };
    }
}
