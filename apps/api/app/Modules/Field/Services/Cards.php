<?php

declare(strict_types=1);

namespace App\Modules\Field\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Field\Models\CardTemplate;
use App\Modules\Field\Models\Visit;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;

/**
 * Job cards as data (Sprint 42B, ADR-0119, and ADR-0008): the questions a
 * technician answers on site, per job type, with a sensible built-in card
 * until a company makes its own.
 */
final readonly class Cards
{
    public const TYPES = ['text', 'longtext', 'number', 'yes_no', 'choice', 'checklist', 'photo'];

    public const SIGNATURE = ['required', 'optional', 'off'];

    public function __construct(private FieldAccess $access, private Jobs $jobs, private AuditTrail $audit) {}

    /**
     * The built-in card, used until a company has one of its own.
     *
     * @return array{id: null, name: string, job_type_key: null, signature: string, fields: list<array<string, mixed>>}
     */
    public static function builtIn(): array
    {
        return ['id' => null, 'name' => 'Service report', 'job_type_key' => null, 'signature' => 'required', 'fields' => [
            ['key' => 'work_done', 'label' => 'What was done', 'type' => 'longtext', 'required' => true],
            ['key' => 'tested', 'label' => 'Tested and working', 'type' => 'yes_no', 'required' => true],
            ['key' => 'photos', 'label' => 'Photos of the work', 'type' => 'photo', 'required' => false],
            ['key' => 'follow_up', 'label' => 'Anything to come back for', 'type' => 'longtext', 'required' => false],
        ]];
    }

    /** @return list<array<string, mixed>> */
    public function list(string $companyId): array
    {
        $this->access->assertDispatch($companyId);
        $mine = CardTemplate::query()->where('company_id', $companyId)->orderByRaw('job_type_key is not null')->orderBy('name')->get();

        return $mine->isEmpty() ? [self::builtIn()] : array_values($mine->map(fn (CardTemplate $t): array => self::present($t))->all());
    }

    /**
     * @param  array{name: string, job_type_key: string|null, signature: string, fields: list<array<string, mixed>>}  $d
     * @return array<string, mixed>
     */
    public function save(string $companyId, ?string $id, array $d): array
    {
        $this->access->assertDispatch($companyId);
        $fields = self::clean($d['fields']);
        $t = $id !== null ? CardTemplate::query()->where('company_id', $companyId)->find($id) : new CardTemplate(['company_id' => $companyId]);
        if (! $t instanceof CardTemplate) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That job card isn’t there.');
        }
        $key = $d['job_type_key'] !== null && trim($d['job_type_key']) !== '' ? trim($d['job_type_key']) : null;
        if (CardTemplate::query()->where('company_id', $companyId)->where('job_type_key', $key)->when($t->exists, fn ($q) => $q->whereKeyNot($t->id))->exists()) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', $key === null ? 'There’s already a card for any job type.' : 'There’s already a card for this job type.',
                ['errors' => ['job_type_key' => ['Already has a card.']]]);
        }
        $t->fill(['name' => trim($d['name']), 'job_type_key' => $key, 'fields' => $fields, 'signature' => $d['signature']])->save();
        $this->audit->record('field.card.saved', 'company', $companyId, $companyId, ['after' => ['name' => $t->name, 'fields' => count($fields)]]);

        return self::present($t);
    }

    public function delete(string $companyId, string $id): void
    {
        $this->access->assertDispatch($companyId);
        CardTemplate::query()->where('company_id', $companyId)->whereKey($id)->delete();
    }

    /**
     * The card for a visit: one for its job type, else the company's general one, else the built-in.
     *
     * @return array{id: string|null, name: string, job_type_key: string|null, signature: string, fields: list<array<string, mixed>>}
     */
    public function forVisit(Visit $v): array
    {
        $type = $this->jobs->brief($v->job_id)?->typeKey;
        $t = CardTemplate::query()->where('company_id', $v->company_id)->where(fn ($q) => $q->where('job_type_key', $type)->orWhereNull('job_type_key'))
            ->orderByRaw('job_type_key is null')->first();

        return $t instanceof CardTemplate ? self::present($t) : self::builtIn();
    }

    /**
     * Checks the questions: up to 30, each with a plain key, a label and a known type; choices need 2 to 12 options.
     *
     * @param  list<array<string, mixed>>  $fields
     * @return list<array{key: string, label: string, type: string, required: bool, options?: list<string>}>
     */
    public static function clean(array $fields): array
    {
        if ($fields === [] || count($fields) > 30) {
            throw self::invalid('Add between 1 and 30 questions.');
        }
        $out = [];
        $keys = [];
        foreach ($fields as $i => $f) {
            $label = trim((string) ($f['label'] ?? ''));
            $type = (string) ($f['type'] ?? '');
            if ($label === '' || mb_strlen($label) > 120 || ! in_array($type, self::TYPES, true)) {
                throw self::invalid('Question '.($i + 1).' needs a label and a type.');
            }
            $key = (string) ($f['key'] ?? '');
            $key = preg_match('/^[a-z][a-z0-9_]{0,39}$/', $key) === 1 ? $key : substr(trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($label)), '_'), 0, 40);
            $key = preg_match('/^[a-z]/', $key) === 1 ? $key : 'q_'.$key;
            $base = $key;
            for ($n = 2; in_array($key, $keys, true); $n++) {
                $key = $base.'_'.$n;
            }
            $keys[] = $key;
            $row = ['key' => $key, 'label' => $label, 'type' => $type, 'required' => (bool) ($f['required'] ?? false)];
            if (in_array($type, ['choice', 'checklist'], true)) {
                $options = array_values(array_unique(array_filter(array_map(fn ($o): string => mb_substr(trim((string) $o), 0, 80), (array) ($f['options'] ?? [])), fn (string $o): bool => $o !== '')));
                if (count($options) < ($type === 'choice' ? 2 : 1) || count($options) > 12) {
                    throw self::invalid('“'.$label.'” needs '.($type === 'choice' ? '2' : '1').' to 12 options.');
                }
                $row['options'] = $options;
            }
            $out[] = $row;
        }

        return $out;
    }

    /** @return array{id: string|null, name: string, job_type_key: string|null, signature: string, fields: list<array<string, mixed>>} */
    private static function present(CardTemplate $t): array
    {
        return ['id' => $t->id, 'name' => $t->name, 'job_type_key' => $t->job_type_key, 'signature' => $t->signature, 'fields' => $t->fields];
    }

    private static function invalid(string $message): ProblemException
    {
        return new ProblemException(422, 'validation', 'Some details need fixing', $message, ['errors' => ['fields' => [$message]]]);
    }
}
