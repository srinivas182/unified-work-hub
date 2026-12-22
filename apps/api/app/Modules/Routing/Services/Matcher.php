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
        $haystack = $request['subject']."\n".$request['text'];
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
