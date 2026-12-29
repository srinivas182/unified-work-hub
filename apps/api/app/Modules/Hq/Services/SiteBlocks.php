<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services;

use App\Support\Http\ProblemException;

/**
 * The building blocks of website pages (Sprint 55C, ADR-0155), stored as data and checked here,
 * whether a person or the AI content engine wrote them. Text is plain (tags removed); the
 * "text" block takes Markdown, rendered safely. Links are relative or https only.
 */
final class SiteBlocks
{
    public const TYPES = ['hero', 'text', 'features', 'steps', 'stats', 'faq', 'cta'];

    public const TONES = ['emerald', 'indigo', 'amber', 'rose', 'sky'];

    /** @var array<string, array{fields: array<string, int>, required: list<string>, items?: array{max: int, fields: array<string, int>, required: list<string>}}> */
    private const SHAPES = [
        'hero' => ['fields' => ['eyebrow' => 80, 'title' => 120, 'accent' => 120, 'body' => 400, 'cta_label' => 40, 'cta_url' => 300], 'required' => ['title']],
        'text' => ['fields' => ['heading' => 140, 'markdown' => 12000], 'required' => ['markdown']],
        'features' => ['fields' => ['heading' => 140, 'intro' => 400], 'required' => [], 'items' => ['max' => 9, 'fields' => ['title' => 80, 'text' => 300], 'required' => ['title', 'text']]],
        'steps' => ['fields' => ['heading' => 140], 'required' => [], 'items' => ['max' => 6, 'fields' => ['title' => 80, 'text' => 300], 'required' => ['title', 'text']]],
        'stats' => ['fields' => ['heading' => 140], 'required' => [], 'items' => ['max' => 4, 'fields' => ['value' => 20, 'label' => 80], 'required' => ['value', 'label']]],
        'faq' => ['fields' => ['heading' => 140], 'required' => [], 'items' => ['max' => 12, 'fields' => ['q' => 200, 'a' => 1200], 'required' => ['q', 'a']]],
        'cta' => ['fields' => ['title' => 120, 'body' => 300, 'label' => 40, 'url' => 300], 'required' => ['title']],
    ];

    /**
     * @param  mixed  $blocks  raw input
     * @return list<array<string, mixed>>
     *
     * @throws ProblemException when a block doesn't fit
     */
    public static function normalise(mixed $blocks): array
    {
        if (! is_array($blocks) || ! array_is_list($blocks) || count($blocks) > 30) {
            throw self::bad('Blocks must be a list of at most 30.');
        }
        $out = [];
        foreach ($blocks as $i => $block) {
            $n = $i + 1;
            if (! is_array($block) || ! is_string($block['type'] ?? null) || ! isset(self::SHAPES[$block['type']])) {
                throw self::bad("Block {$n} has an unknown type.");
            }
            $type = $block['type'];
            $shape = self::SHAPES[$type];
            $clean = ['type' => $type];
            $tone = $block['tone'] ?? null;
            if (is_string($tone) && in_array($tone, self::TONES, true)) {
                $clean['tone'] = $tone;
            }
            foreach ($shape['fields'] as $field => $max) {
                $clean[$field] = self::text($block[$field] ?? null, $max, $field === 'markdown');
            }
            foreach ($shape['required'] as $field) {
                if (($clean[$field] ?? '') === '') {
                    throw self::bad("Block {$n} ({$type}) needs a {$field}.");
                }
            }
            foreach (['cta_url', 'url'] as $link) {
                if (isset($clean[$link]) && $clean[$link] !== '' && ! self::safeUrl((string) $clean[$link])) {
                    throw self::bad("Block {$n} has a link that isn’t a page on this site or an https address.");
                }
            }
            if (isset($shape['items'])) {
                $items = $block['items'] ?? [];
                if (! is_array($items) || ! array_is_list($items) || $items === [] || count($items) > $shape['items']['max']) {
                    throw self::bad("Block {$n} ({$type}) needs 1 to {$shape['items']['max']} items.");
                }
                $clean['items'] = [];
                foreach ($items as $item) {
                    $row = [];
                    foreach ($shape['items']['fields'] as $field => $max) {
                        $row[$field] = self::text(is_array($item) ? ($item[$field] ?? null) : null, $max);
                    }
                    foreach ($shape['items']['required'] as $field) {
                        if (($row[$field] ?? '') === '') {
                            throw self::bad("An item in block {$n} ({$type}) needs a {$field}.");
                        }
                    }
                    $clean['items'][] = $row;
                }
            }
            $out[] = $clean;
        }

        return $out;
    }

    /**
     * Words a reader sees, for the length check and reading time.
     *
     * @param  array<mixed>  $blocks
     */
    public static function wordCount(array $blocks): int
    {
        $text = '';
        array_walk_recursive($blocks, function (mixed $v, int|string $k) use (&$text): void {
            if (is_string($v) && ! in_array($k, ['type', 'tone', 'cta_url', 'url'], true)) {
                $text .= ' '.$v;
            }
        });

        return str_word_count(strip_tags($text));
    }

    public static function safeUrl(string $url): bool
    {
        return (str_starts_with($url, '/') && ! str_starts_with($url, '//')) || (str_starts_with($url, 'https://') && filter_var($url, FILTER_VALIDATE_URL) !== false);
    }

    private static function text(mixed $value, int $max, bool $multiline = false): string
    {
        if (! is_string($value)) {
            return '';
        }
        $value = $multiline ? str_replace("\r\n", "\n", $value) : (string) preg_replace('/\s+/u', ' ', $value);
        // Markdown keeps its own syntax; raw HTML is stripped everywhere.
        $value = trim(strip_tags($value));

        return mb_substr($value, 0, $max);
    }

    private static function bad(string $detail): ProblemException
    {
        return new ProblemException(422, 'block-invalid', 'A block needs fixing', $detail);
    }
}
