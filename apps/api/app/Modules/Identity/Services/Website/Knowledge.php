<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services\Website;

use App\Support\Text\Similar;

/**
 * What the website bot may say (Sprint 30E, ADR-0081): answers written in HQ
 * and sent with the keys, plus the prices on sale. Nothing else.
 */
final class Knowledge
{
    /** Used until HQ publishes its own, so the bot works on a new install. */
    private const DEFAULTS = [
        ['id' => 'what', 'question' => 'What is Unified Work Hub?', 'answer' => 'One place for your WhatsApp, email, chat, jobs, calendars, approvals and time targets, for one company or a group of companies. You set it up yourself by describing your business.'],
        ['id' => 'trial', 'question' => 'Is there a free trial? Do I need a card?', 'answer' => 'Yes. You can try it free without a card. Describe your business on this page and we build a working hub for you to try straight away.'],
        ['id' => 'whatsapp', 'question' => 'Does it work with WhatsApp?', 'answer' => 'Yes. Your WhatsApp Business number comes into the shared inbox with your email, so the team answers from one place and nothing gets lost on someone’s phone.'],
        ['id' => 'data', 'question' => 'Where is my data kept? Is it POPIA compliant?', 'answer' => 'Your data is kept for your business only, apart from every other customer, and we follow POPIA: we collect the least personal data we can and never use your customers’ details to train AI.'],
        ['id' => 'pay', 'question' => 'How do I pay?', 'answer' => 'By card or debit order, in rand, with a VAT invoice each month. You can change or stop your package any time.'],
        ['id' => 'group', 'question' => 'Can I run more than one company?', 'answer' => 'Yes. A group of companies shares one hub: each company keeps its own branding, people and work, and work can be sent between companies.'],
        ['id' => 'phone', 'question' => 'Is there a phone app?', 'answer' => 'Yes. There’s a phone app for staff in the field, with photos that wait and send when you have signal.'],
        ['id' => 'setup', 'question' => 'How long does setup take?', 'answer' => 'A few minutes. Describe your business and the hub suggests job types, forms and workflows. Nothing changes until you say yes.'],
    ];

    /** @return list<array{id: string, question: string, answer: string}> */
    public function answers(): array
    {
        $published = json_decode((string) config('uwh.website.answers', '[]'), true);
        $list = is_array($published) ? array_values(array_filter($published, fn (mixed $a): bool => is_array($a) && isset($a['id'], $a['question'], $a['answer']))) : [];

        /** @var list<array{id: string, question: string, answer: string}> */
        return $list !== [] ? $list : self::DEFAULTS;
    }

    /**
     * The packages on sale as plain sentences, from HQ's prices.
     *
     * @return array{id: string, question: string, answer: string}|null
     */
    public function prices(): ?array
    {
        $packages = json_decode((string) config('uwh.website.packages', '[]'), true);
        if (! is_array($packages) || $packages === []) {
            return null;
        }
        $parts = [];
        foreach ($packages as $p) {
            if (is_array($p) && isset($p['name'], $p['price_per_seat'])) {
                $rand = (int) $p['price_per_seat'] / 100;
                $parts[] = $rand > 0 ? "{$p['name']} is R".number_format($rand, 0, '.', ' ').' per person a month before VAT' : "{$p['name']} is free";
            }
        }

        return $parts === [] ? null : ['id' => 'prices', 'question' => 'Prices: how much it costs per person, packages, plans and fees', 'answer' => implode('; ', $parts).'. Guests like clients and contractors are free.'];
    }

    /**
     * The answers closest to the question, best first.
     *
     * @return list<array{id: string, question: string, answer: string, score: float}>
     */
    public function closest(string $question, int $limit = 4): array
    {
        $all = $this->answers();
        if (($prices = $this->prices()) !== null) {
            $all[] = $prices;
        }
        $scored = [];
        foreach ($all as $a) {
            $score = max(Similar::score($question, $a['question']), 0.6 * Similar::score($question, $a['answer']));
            if ($score > 0) {
                $scored[] = ['id' => $a['id'], 'question' => $a['question'], 'answer' => $a['answer'], 'score' => round($score, 3)];
            }
        }
        usort($scored, fn (array $x, array $y): int => $y['score'] <=> $x['score']);

        return array_slice($scored, 0, $limit);
    }
}
