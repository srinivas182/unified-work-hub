<?php

declare(strict_types=1);

namespace App\Modules\Setup\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use App\Support\Setup\SetupRefs;
use App\Support\Setup\SetupSection;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;

/**
 * Copies how a workspace is set up to another workspace (Sprint 48A, ADR-0139):
 * from staging to production, for example. A bundle holds settings, never people,
 * clients, messages or files. The owner sees every change before it's made.
 */
final readonly class SetupBundles
{
    public const FORMAT = 'uwh-setup';

    public const VERSION = 1;

    private const MAX_ITEMS = 500;

    public function __construct(private Container $app, private Access $access, private Organisations $organisations, private AuditTrail $audit) {}

    /** @return array<string, mixed> */
    public function export(): array
    {
        $this->authorise();
        $names = $this->organisations->companyNames();
        $refs = [];
        $companies = [];
        foreach (array_keys($names) as $n => $id) {
            $refs[$id] = 'c'.($n + 1);
            $companies[] = ['ref' => 'c'.($n + 1), 'name' => $names[$id]];
        }
        $sections = [];
        foreach ($this->sections() as $section) {
            $sections[$section->key()] = $section->export($refs);
        }
        $bundle = ['format' => self::FORMAT, 'version' => self::VERSION, 'made_at' => now()->toIso8601String(), 'workspace' => $this->organisations->currentGroup()?->name,
            'companies' => $companies, 'sections' => $sections];
        $bundle['checksum'] = self::checksum($bundle);
        $this->audit->record('setup.bundle.exported', 'group', (string) $this->organisations->currentGroup()?->id, changes: ['after' => ['items' => array_sum(array_map('count', $sections))]]);

        return $bundle;
    }

    /**
     * What would change, with this workspace's companies matched to the bundle's by name.
     *
     * @param  array<string, mixed>  $bundle
     * @return array{made_at: string|null, from: string|null, companies: list<array{ref: string, name: string, match: string|null}>, here: list<array{id: string, name: string}>, sections: list<array{key: string, label: string, count: int, lines: list<string>}>}
     */
    public function preview(array $bundle): array
    {
        $this->authorise();
        $this->check($bundle);
        $here = $this->organisations->companyNames();
        $byName = array_change_key_case(array_flip($here), CASE_LOWER);
        $companies = array_map(fn (array $c): array => ['ref' => (string) $c['ref'], 'name' => (string) $c['name'], 'match' => $byName[mb_strtolower((string) $c['name'])] ?? null], $this->companies($bundle));
        $sections = [];
        foreach ($this->sections() as $section) {
            $items = $this->items($bundle, $section->key());
            if ($items !== []) {
                $sections[] = ['key' => $section->key(), 'label' => $section->label(), 'count' => count($items), 'lines' => array_slice($section->describe($items), 0, 50)];
            }
        }

        return ['made_at' => is_string($bundle['made_at'] ?? null) ? $bundle['made_at'] : null, 'from' => is_string($bundle['workspace'] ?? null) ? mb_substr($bundle['workspace'], 0, 120) : null,
            'companies' => $companies, 'here' => array_map(fn (string $id): array => ['id' => $id, 'name' => $here[$id]], array_keys($here)), 'sections' => $sections];
    }

    /**
     * Adds the bundle's set-up to this workspace.
     *
     * @param  array<string, mixed>  $bundle
     * @param  array<string, string|null>  $map  bundle company reference => this workspace's company id, or null to skip it
     * @return list<array{key: string, label: string, added: int, skipped: int, notes: list<string>}>
     */
    public function apply(array $bundle, array $map): array
    {
        $this->authorise();
        $this->check($bundle);
        $here = $this->organisations->companyNames();
        $refs = array_column($this->companies($bundle), 'ref');
        $companies = [];
        foreach ($map as $ref => $id) {
            if ($id === null) {
                continue;
            }
            if (! in_array($ref, $refs, true) || ! isset($here[$id])) {
                throw new ProblemException(422, 'validation', 'Some details need fixing', 'Match each company to one of yours, or leave it out.', ['errors' => ['companies' => ['Match each company to one of yours, or leave it out.']]]);
            }
            $companies[$ref] = $id;
        }
        if ($companies === []) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Match at least one company.', ['errors' => ['companies' => ['Match at least one company.']]]);
        }

        $results = DB::transaction(function () use ($bundle, $companies): array {
            $results = [];
            foreach ($this->sections() as $section) {
                $items = $this->items($bundle, $section->key());
                if ($items === []) {
                    continue;
                }
                /** @var list<array<string, mixed>> $mapped */
                $mapped = array_values(array_map(fn (array $i): array => SetupRefs::in($i, $companies), $items));
                $results[] = ['key' => $section->key(), 'label' => $section->label(), ...$section->import($mapped)];
            }

            return $results;
        });
        $this->audit->record('setup.bundle.applied', 'group', (string) $this->organisations->currentGroup()?->id,
            changes: ['after' => ['from' => $bundle['workspace'] ?? null, 'added' => array_sum(array_column($results, 'added')), 'companies' => count($companies)]]);

        return $results;
    }

    /** @param array<string, mixed> $bundle */
    public static function checksum(array $bundle): string
    {
        unset($bundle['checksum']);

        return hash('sha256', json_encode([$bundle['companies'] ?? [], $bundle['sections'] ?? []], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /** @return list<SetupSection> */
    private function sections(): array
    {
        /** @var iterable<SetupSection> $tagged */
        $tagged = $this->app->tagged(SetupSection::TAG);
        $sections = [];
        foreach ($tagged as $s) {
            $sections[] = $s;
        }
        // Companies first (modules on before job types and workflows that use them).
        usort($sections, fn (SetupSection $a, SetupSection $b): int => [$a->key() !== 'companies', $a->key()] <=> [$b->key() !== 'companies', $b->key()]);

        return $sections;
    }

    private function authorise(): void
    {
        if (! $this->access->allowsGroupWide('setup.company.run')) {
            throw new AuthorizationException('Only the group’s owner or admins can copy the whole set-up.');
        }
    }

    /** @param array<string, mixed> $bundle */
    private function check(array $bundle): void
    {
        $fail = fn (string $why) => throw new ProblemException(422, 'bad-bundle', 'This file can’t be used', $why);
        if (($bundle['format'] ?? null) !== self::FORMAT) {
            $fail('Choose a set-up file downloaded from Unified Work Hub (Settings → Copy set-up).');
        }
        if (($bundle['version'] ?? null) !== self::VERSION) {
            $fail('This set-up file is from a different version. Download it again.');
        }
        if (! is_string($bundle['checksum'] ?? null) || ! hash_equals(self::checksum($bundle), $bundle['checksum'])) {
            $fail('The file was changed or damaged after it was downloaded. Download it again.');
        }
        foreach ((array) ($bundle['sections'] ?? []) as $items) {
            if (! is_array($items) || count($items) > self::MAX_ITEMS) {
                $fail('This file is larger than a set-up can be.');
            }
        }
        if ($this->companies($bundle) === []) {
            $fail('This set-up file has no companies.');
        }
    }

    /**
     * @param  array<string, mixed>  $bundle
     * @return list<array{ref: string, name: string}>
     */
    private function companies(array $bundle): array
    {
        $out = [];
        foreach (array_slice((array) ($bundle['companies'] ?? []), 0, 50) as $c) {
            if (is_array($c) && is_string($c['ref'] ?? null) && preg_match('/^c\d{1,3}$/', $c['ref']) === 1 && is_string($c['name'] ?? null)) {
                $out[] = ['ref' => $c['ref'], 'name' => mb_substr($c['name'], 0, 120)];
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $bundle
     * @return list<array<string, mixed>>
     */
    private function items(array $bundle, string $key): array
    {
        $items = ((array) ($bundle['sections'] ?? []))[$key] ?? [];

        return is_array($items) ? array_values(array_filter($items, 'is_array')) : [];
    }
}
