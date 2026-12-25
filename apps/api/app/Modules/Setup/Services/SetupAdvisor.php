<?php

declare(strict_types=1);

namespace App\Modules\Setup\Services;

use App\Modules\Compliance\Contracts\ComplianceStarters;
use App\Modules\Workflows\Contracts\WorkflowStarters;
use App\Support\Ai\LanguageModel;
use App\Support\Packs\PackShape;

/**
 * Suggests how a company should start, from the owner's own description of
 * it. With AI switched on, Claude picks the industry pack and adds a few
 * fields and routing words; without it, the pack whose words appear most is
 * chosen. Either way it is only a suggestion: nothing changes until the
 * owner checks it and applies what they want (ADR-0011).
 *
 * Only the owner's description and the list of packs go to the AI provider
 * (POPIA): no client data.
 */
final readonly class SetupAdvisor
{
    public function __construct(private PackCatalogue $packs, private LanguageModel $model, private WorkflowStarters $starters, private ComplianceStarters $compliance) {}

    /** @return array<string, mixed> */
    public function suggest(string $description, ?string $chosen = null): array
    {
        $packs = $this->packs->all();
        $byWords = $this->byWords($description, $packs);
        // Choosing another pack by hand doesn't need the AI again.
        $ai = $chosen === null && $this->model->available() ? $this->askAi($description, $packs) : null;
        $key = $chosen !== null && isset($packs[$chosen]) ? $chosen : ($ai['pack'] ?? $byWords['pack']);
        $pack = $packs[$key] ?? $packs['general'] ?? [];

        $jobTypes = [];
        foreach ((array) ($pack['job_types'] ?? []) as $type) {
            if (is_array($type)) {
                $jobTypes[] = ['key' => self::slug((string) ($type['name'] ?? 'job')), 'name' => (string) ($type['name'] ?? 'Job'), 'statuses' => $type['statuses'] ?? null, 'fields' => array_values((array) ($type['fields'] ?? []))];
            }
        }
        if ($ai !== null && $ai['extra_fields'] !== [] && $jobTypes !== []) {
            $taken = array_column($jobTypes[0]['fields'], 'key');
            foreach ($ai['extra_fields'] as $f) {
                if (! in_array($f['key'], $taken, true)) {
                    $jobTypes[0]['fields'][] = $f;
                    $taken[] = $f['key'];
                }
            }
        }
        $starters = [];
        foreach ($this->starters->starters() as $s) {
            $starters[$s['key']] = $s;
        }
        $wordingKey = $pack['wording'] ?? null;
        $presets = (array) config('uwh.wording_presets');
        $wording = is_string($wordingKey) && isset($presets[$wordingKey]['terms']) ? (array) $presets[$wordingKey]['terms'] : null;
        $routingWords = array_values(array_unique([...array_map(strval(...), (array) ($pack['routing_words'] ?? [])), ...($ai['routing_words'] ?? [])]));

        return [
            'pack' => $key,
            'name' => (string) ($pack['name'] ?? 'General business'),
            'industry' => (string) ($pack['industry'] ?? ''),
            'description' => (string) ($pack['description'] ?? ''),
            // Sprint 27A: what the pack doesn't do, said up front so nobody expects it.
            'not_included' => is_string($pack['not_included'] ?? null) ? $pack['not_included']
                : (is_array($pack['not_included'] ?? null) && $pack['not_included'] !== [] ? implode('; ', array_map(strval(...), $pack['not_included'])) : null),
            // Sprint 44C: the ready-made compliance checks it adds, named before anything happens.
            'checks' => $this->compliance->starterNames(array_values(array_filter((array) ($pack['checks'] ?? []), 'is_string'))),
            'why' => $chosen !== null ? 'You chose this pack.' : $ai['why'] ?? ($byWords['matched'] !== [] ? 'Your description mentions '.implode(', ', array_map(fn (string $w): string => "“{$w}”", array_slice($byWords['matched'], 0, 5))).'.' : 'We couldn’t tell the industry, so this is a simple start you can build on.'),
            'source' => $chosen !== null ? 'chosen' : ($ai !== null ? 'ai' : 'words'),
            'wording' => $wording,
            'job_types' => $jobTypes,
            'workflows' => array_values(array_filter(array_map(fn (mixed $k): ?array => is_string($k) ? ($starters[$k] ?? null) : null, (array) ($pack['workflows'] ?? [])))),
            'roles' => array_values(array_filter((array) ($pack['roles'] ?? []), 'is_array')),
            'dashboard' => (string) ($pack['dashboard'] ?? 'company'),
            'routing_words' => array_slice($routingWords, 0, 20),
            'alternatives' => array_values(array_map(fn (string $k): array => ['key' => $k, 'name' => (string) ($packs[$k]['name'] ?? $k)], array_keys($packs))),
        ];
    }

    /**
     * @param  array<string, array<mixed>>  $packs
     * @return array{pack: string, matched: list<string>}
     */
    private function byWords(string $description, array $packs): array
    {
        $best = 'general';
        $bestMatched = [];
        foreach ($packs as $key => $pack) {
            $matched = [];
            foreach ((array) ($pack['words'] ?? []) as $word) {
                if (is_string($word) && $word !== '' && preg_match('/(?<![\p{L}\p{N}])'.preg_quote($word, '/').'(?![\p{L}\p{N}])/iu', $description) === 1) {
                    $matched[] = $word;
                }
            }
            if (count($matched) > count($bestMatched)) {
                $best = $key;
                $bestMatched = $matched;
            }
        }

        return ['pack' => $best, 'matched' => $bestMatched];
    }

    /**
     * @param  array<string, array<mixed>>  $packs
     * @return array{pack: string, why: string, extra_fields: list<array{key: string, label: string, type: string, required: bool}>, routing_words: list<string>}|null
     */
    private function askAi(string $description, array $packs): ?array
    {
        $list = implode("\n", array_map(fn (string $k): string => "- {$k}: ".(string) ($packs[$k]['name'] ?? $k).' — '.(string) ($packs[$k]['description'] ?? ''), array_keys($packs)));
        $types = implode(', ', array_diff(PackShape::FIELD_TYPES, ['select']));
        $system = <<<TXT
        You help a South African business owner set up a work management app. From their description, choose the best industry pack and suggest up to 4 extra details their team should record on each job, and up to 8 words customers would use when asking this company for help. Reply with JSON only:
        {"pack": "<one key from the list>", "why": "<one short sentence in plain words>", "extra_fields": [{"label": "...", "type": "<one of: {$types}>"}], "routing_words": ["..."]}
        Packs:
        {$list}
        TXT;
        try {
            $answer = $this->model->complete($system, [['role' => 'user', 'content' => mb_substr($description, 0, 2000)]], 800);
        } catch (\Throwable) {
            return null;
        }
        $start = strpos($answer, '{');
        $end = strrpos($answer, '}');
        $json = $start !== false && $end !== false ? json_decode(substr($answer, $start, $end - $start + 1), true) : null;
        if (! is_array($json) || ! is_string($json['pack'] ?? null) || ! isset($packs[$json['pack']])) {
            return null;
        }
        $fields = [];
        foreach (array_slice((array) ($json['extra_fields'] ?? []), 0, 4) as $f) {
            $label = is_array($f) ? trim(strip_tags((string) ($f['label'] ?? ''))) : '';
            $type = is_array($f) ? (string) ($f['type'] ?? '') : '';
            if ($label !== '' && mb_strlen($label) <= 60 && in_array($type, PackShape::FIELD_TYPES, true) && $type !== 'select') {
                $fields[] = ['key' => self::slug($label, '_'), 'label' => $label, 'type' => $type, 'required' => false];
            }
        }
        $words = [];
        foreach (array_slice((array) ($json['routing_words'] ?? []), 0, 8) as $w) {
            if (is_string($w) && trim($w) !== '' && mb_strlen($w) <= 40) {
                $words[] = mb_strtolower(trim(strip_tags($w)));
            }
        }

        return [
            'pack' => $json['pack'],
            'why' => is_string($json['why'] ?? null) ? mb_substr(trim(strip_tags($json['why'])), 0, 300) : '',
            'extra_fields' => $fields,
            'routing_words' => $words,
        ];
    }

    public static function slug(string $text, string $sep = '-'): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', $sep, mb_strtolower($text)), $sep);
        $slug = preg_match('/^[a-z]/', $slug) === 1 ? $slug : 'f'.$sep.$slug;

        return mb_substr($slug, 0, 40);
    }
}
