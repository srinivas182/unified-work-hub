<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Catalogue;

use App\Modules\Integrations\Data\CheckResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * A provider connected with keys pasted into the Integrations page. Each
 * describes its fields and the steps to find the keys in plain words, and
 * checks the keys against the provider's real API.
 *
 * Fields marked `public` (merchant numbers, server names, from addresses) are
 * kept as settings and shown again when editing; every other value is a
 * secret, encrypted at rest and never shown again.
 */
abstract class KeyProvider
{
    abstract public function key(): string;

    /** payments | email_out */
    abstract public function category(): string;

    /**
     * name, summary, best_for, mark (initials + colour), steps, dashboard_url, fields.
     *
     * @return array{name: string, summary: string, best_for: string, mark: array{initials: string, color: string}, steps: list<string>, dashboard_url: string|null, fields: list<array<string, mixed>>, tip?: string, presets?: list<array<string, mixed>>}
     */
    abstract public function definition(): array;

    /**
     * Checks the keys with the provider.
     *
     * @param  array<string, string>  $values  every field, secrets included
     */
    abstract public function check(array $values): CheckResult;

    /**
     * test or live, from the keys themselves or the chosen mode.
     *
     * @param  array<string, string>  $values
     */
    public function mode(array $values): string
    {
        return ($values['mode'] ?? 'live') === 'test' ? 'test' : 'live';
    }

    /** @return list<array<string, mixed>> */
    public function fields(): array
    {
        return $this->definition()['fields'];
    }

    /**
     * Field values that may be shown again (not secrets).
     *
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    public function publicValues(array $values): array
    {
        $out = [];
        foreach ($this->fields() as $field) {
            $key = (string) $field['key'];
            if (($field['public'] ?? false) === true && isset($values[$key])) {
                $out[$key] = $values[$key];
            }
        }

        return $out;
    }

    /**
     * Problems with the values before anything is sent anywhere.
     *
     * @param  array<string, string>  $values
     * @return array<string, string> field => problem
     */
    public function problems(array $values): array
    {
        $problems = [];
        foreach ($this->fields() as $field) {
            $key = (string) $field['key'];
            $value = trim($values[$key] ?? '');
            if ($value === '') {
                if (($field['required'] ?? false) === true) {
                    $problems[$key] = 'Fill this in.';
                }

                continue;
            }
            if (isset($field['options']) && is_array($field['options']) && ! in_array($value, array_column($field['options'], 'value'), true)) {
                $problems[$key] = 'Pick one of the options.';
            } elseif (isset($field['pattern']) && preg_match('/'.$field['pattern'].'/', $value) !== 1) {
                $problems[$key] = (string) ($field['pattern_hint'] ?? 'That doesn’t look right.');
            } elseif (strlen($value) > 500) {
                $problems[$key] = 'That’s too long.';
            }
        }

        return $problems;
    }

    protected function http(): PendingRequest
    {
        return Http::acceptJson()->timeout(10)->connectTimeout(5);
    }

    /** Runs a provider call, turning network trouble into a plain message. */
    protected function attempt(callable $call): CheckResult
    {
        try {
            $result = $call();

            return $result instanceof CheckResult ? $result : CheckResult::failed('Something went wrong.');
        } catch (ConnectionException) {
            return CheckResult::failed('We couldn’t reach '.$this->definition()['name'].' just now. Try again in a minute.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected static function secret(string $key, string $label, string $help = '', ?string $pattern = null, ?string $hint = null, string $placeholder = ''): array
    {
        return array_filter(['key' => $key, 'label' => $label, 'kind' => 'secret', 'required' => true, 'help' => $help, 'pattern' => $pattern, 'pattern_hint' => $hint, 'placeholder' => $placeholder], fn ($v): bool => $v !== null && $v !== '');
    }

    /**
     * @return array<string, mixed>
     */
    protected static function text(string $key, string $label, string $help = '', ?string $pattern = null, ?string $hint = null, string $placeholder = '', bool $required = true): array
    {
        return array_filter(['key' => $key, 'label' => $label, 'kind' => 'text', 'public' => true, 'required' => $required, 'help' => $help, 'pattern' => $pattern, 'pattern_hint' => $hint, 'placeholder' => $placeholder], fn ($v): bool => $v !== null && $v !== '');
    }

    /**
     * @param  list<array{value: string, label: string}>  $options
     * @return array<string, mixed>
     */
    protected static function choice(string $key, string $label, array $options, string $default, string $help = ''): array
    {
        return array_filter(['key' => $key, 'label' => $label, 'kind' => 'select', 'public' => true, 'required' => true, 'options' => $options, 'default' => $default, 'help' => $help], fn ($v): bool => $v !== '');
    }

    /** @return array<string, mixed> */
    protected static function testOrLive(): array
    {
        return self::choice('mode', 'Mode', [
            ['value' => 'test', 'label' => 'Test (no real money)'],
            ['value' => 'live', 'label' => 'Live'],
        ], 'live', 'Start with test keys if you want to try it first.');
    }
}
