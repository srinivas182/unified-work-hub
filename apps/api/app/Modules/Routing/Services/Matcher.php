<?php

declare(strict_types=1);

namespace App\Modules\Routing\Services;

use App\Modules\Routing\Models\RoutingRule;

/**
 * Which rules fit a request. Pure: no database, so routing tests and the
 * "try a message" box give the same answer as live routing.
 */
final class Matcher
{
    /**
     * @param  iterable<RoutingRule>  $rules  in order
     * @param  array{channel: string, mailbox_id: string|null, subject: string, text: string}  $request
     * @return list<array{rule: RoutingRule, because: string}>
     */
    public function matches(iterable $rules, array $request): array
    {
        $haystack = self::withoutAddresses($request['subject']."\n".$request['text']);
        $out = [];
        foreach ($rules as $rule) {
            if (! $rule->active) {
                continue;
            }
            if ($rule->channels !== [] && ! in_array($request['channel'], $rule->channels, true)) {
                continue;
            }
            if ($rule->mailbox_ids !== [] && ! in_array($request['mailbox_id'], $rule->mailbox_ids, true)) {
                continue;
            }
            $because = $rule->channels !== [] ? 'came in on '.implode(' or ', array_map(fn (string $c): string => $c === 'whatsapp' ? 'WhatsApp' : 'email', $rule->channels)) : 'came in';
            if ($rule->words !== []) {
                $found = $this->firstWord($rule->words, $haystack);
                if ($found === null) {
                    continue;
                }
                $because = "mentions “{$found}”";
            }
            $out[] = ['rule' => $rule, 'because' => $because];
        }

        return $out;
    }

    /**
     * Web links, email addresses and bare web addresses are taken out before
     * matching, so a signature link such as app.example.co.za (or the report
     * link under our own emails) can't match the word "app".
     */
    public static function withoutAddresses(string $text): string
    {
        $text = (string) preg_replace('~\b(?:https?://|www\.)\S+~iu', ' ', $text);
        $text = (string) preg_replace('~[\p{L}\p{N}._%+-]+@[\p{L}\p{N}.-]+\.\p{L}{2,}~u', ' ', $text);

        // Bare addresses end in a lower-case country code or common ending, so
        // a missed space ("down.Please") is left alone.
        return (string) preg_replace('~(?<![\p{L}\p{N}@-])(?:[\p{L}\p{N}-]+\.)+(?:[a-z]{2}|com|net|org|info|biz|app|dev|africa|online|site|shop|tech|cloud)(?:/\S*)?(?![\p{L}\p{N}])~u', ' ', $text);
    }

    /**
     * The first of the words that appears as a whole word or phrase, any case.
     *
     * @param  list<string>  $words
     */
    public function firstWord(array $words, string $text): ?string
    {
        foreach ($words as $word) {
            $word = trim($word);
            if ($word === '') {
                continue;
            }
            $pattern = '/(?<![\p{L}\p{N}])'.preg_quote($word, '/').'(?![\p{L}\p{N}])/iu';
            if (preg_match($pattern, $text) === 1) {
                return $word;
            }
        }

        return null;
    }
}
