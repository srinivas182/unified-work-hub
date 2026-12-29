<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services;

/**
 * Search and answer-engine readiness for a page (Sprint 55C): plain checks HQ sees while writing,
 * and a score out of 100. Answer engines quote clear questions and answers, so a FAQ counts.
 */
final class SiteSeo
{
    /**
     * @param  list<array<string, mixed>>  $blocks
     * @return array{score: int, checks: list<array{key: string, label: string, ok: bool, hint: string}>}
     */
    public static function review(string $kind, string $slug, string $title, string $description, ?string $keyword, array $blocks): array
    {
        $types = array_column($blocks, 'type');
        $words = SiteBlocks::wordCount($blocks);
        $minWords = $kind === 'blog' ? 600 : 300;
        $firstText = '';
        foreach ($blocks as $b) {
            if ($b['type'] === 'hero' || $b['type'] === 'text') {
                $firstText .= ' '.($b['title'] ?? '').' '.($b['body'] ?? '').' '.($b['markdown'] ?? '');
            }
        }
        $kw = $keyword !== null ? mb_strtolower(trim($keyword)) : '';
        $checks = [
            ['key' => 'title', 'label' => 'Title is 30 to 60 characters', 'ok' => mb_strlen($title) >= 30 && mb_strlen($title) <= 60,
                'hint' => 'Search results cut long titles; short ones say too little. Now '.mb_strlen($title).'.'],
            ['key' => 'description', 'label' => 'Description is 70 to 160 characters', 'ok' => mb_strlen($description) >= 70 && mb_strlen($description) <= 160,
                'hint' => 'This is the grey text under the title in search results. Now '.mb_strlen($description).'.'],
            ['key' => 'slug', 'label' => 'Web address is short and readable', 'ok' => preg_match('/^[a-z0-9]+(-[a-z0-9]+){0,7}$/', $slug) === 1,
                'hint' => 'Lowercase words joined by dashes, up to 8 words.'],
            ['key' => 'hero', 'label' => 'Starts with a hero (the page’s main heading)', 'ok' => ($types[0] ?? null) === 'hero',
                'hint' => 'One clear main heading helps people and search engines.'],
            ['key' => 'length', 'label' => "At least {$minWords} words", 'ok' => $words >= $minWords,
                'hint' => "Pages that answer the question fully do better. Now {$words}."],
            ['key' => 'faq', 'label' => 'Has questions and answers', 'ok' => in_array('faq', $types, true),
                'hint' => 'Google and AI assistants quote clear answers to real questions.'],
            ['key' => 'cta', 'label' => 'Ends with a call to action', 'ok' => in_array('cta', $types, true),
                'hint' => 'Tell the reader what to do next: start free, book a demo.'],
            ['key' => 'keyword', 'label' => 'Main search phrase is in the title and opening', 'ok' => $kw !== '' && str_contains(mb_strtolower($title), $kw) && str_contains(mb_strtolower($firstText), $kw),
                'hint' => $kw === '' ? 'Add the phrase people search for, for example "job card app South Africa".' : 'Use “'.$keyword.'” in the title and the first paragraph.'],
        ];
        $passed = count(array_filter($checks, static fn (array $c): bool => $c['ok']));

        return ['score' => (int) round($passed / count($checks) * 100), 'checks' => $checks];
    }
}
