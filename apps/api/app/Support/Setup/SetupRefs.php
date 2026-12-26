<?php

declare(strict_types=1);

namespace App\Support\Setup;

/**
 * Keeps a copied set-up free of people and portable between workspaces (Sprint 48A, ADR-0139).
 */
final class SetupRefs
{
    /** Keys that point at people, inboxes or contact details: never copied. */
    private const PERSONAL_KEYS = ['user_id', 'owner_id', 'person_id', 'created_by', 'edited_by', 'published_by', 'decided_by',
        'requested_by', 'mailbox_id', 'mailbox_ids', 'email', 'phone', 'cell', 'mobile', 'client_id', 'who'];

    /**
     * Replaces company ids with references, drops personal keys, and turns a named
     * person ({kind: user}) into the job's owner so the step still has someone.
     *
     * @param  array<array-key, mixed>  $value
     * @param  array<string, string>  $refs  company id => reference
     * @return array<array-key, mixed>
     */
    public static function out(array $value, array $refs, int &$people = 0): array
    {
        if (($value['kind'] ?? null) === 'user') {
            $people++;

            return ['kind' => 'job_owner'];
        }
        $result = [];
        foreach ($value as $key => $item) {
            if (is_string($key) && in_array($key, self::PERSONAL_KEYS, true)) {
                if ($item !== null && $item !== []) {
                    $people++;
                }

                continue;
            }
            $result[$key] = match (true) {
                is_array($item) => self::out($item, $refs, $people),
                is_string($item) && isset($refs[$item]) => '@company:'.$refs[$item],
                default => $item,
            };
        }

        return array_is_list($value) ? array_values($result) : $result;
    }

    /**
     * Turns references back into this workspace's company ids. Unmatched references become null.
     *
     * @param  array<array-key, mixed>  $value
     * @param  array<string, string>  $companies  reference => company id
     * @return array<array-key, mixed>
     */
    public static function in(array $value, array $companies): array
    {
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = self::in($item, $companies);
            } elseif (is_string($item) && str_starts_with($item, '@company:')) {
                $value[$key] = $companies[substr($item, 9)] ?? null;
            }
        }

        return $value;
    }

    /** Marks an item that belongs to every company in the group. */
    public const GROUP = '@group';

    /**
     * Where an imported item belongs: a company id, null for the whole group, or false when its company wasn't matched.
     *
     * @param  array<string, mixed>  $item
     */
    public static function owner(array $item): string|false|null
    {
        $c = $item['company'] ?? null;

        return match (true) {
            $c === self::GROUP => null,
            is_string($c) && preg_match('/^[0-9a-f-]{36}$/i', $c) === 1 => $c,
            default => false,
        };
    }

    /** A string field from an untrusted item, trimmed to a length. */
    /** @param array<string, mixed> $item */
    public static function text(array $item, string $key, int $max, ?string $default = null): ?string
    {
        $v = $item[$key] ?? null;

        return is_string($v) && trim($v) !== '' ? mb_substr(trim($v), 0, $max) : $default;
    }
}
