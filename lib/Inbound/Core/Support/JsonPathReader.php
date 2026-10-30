<?php

namespace Siren\Inbound\Core\Support;

/**
 * Reads dot-notation paths out of a decoded webhook body.
 *
 * Inbound recipes address payload fields declaratively, `data.object.amount_total`
 * for Stripe and `note_attributes[name=siren_tracking_id].value` for Shopify. This
 * reader walks those paths over an already-decoded associative array, returning the
 * default (null) the moment any segment is missing or an intermediate value is not
 * an array. Probing a deeper path than the data supports is therefore always safe.
 *
 * The grammar:
 *
 * - `a.b.c` walks keys, as before.
 * - `a[field=value]` steps into the list at `a` and picks the first entry that is
 *   an object whose `field` equals `value`. Platforms send name/value lists this
 *   way: Shopify's `note_attributes` and line item `properties` are lists of
 *   `{name, value}`, and GraphQL `customAttributes` are lists of `{key, value}`.
 *   The comparison is on the string form of a scalar field, so `[id=7]` matches
 *   both `7` and `"7"`. The value may hold any character except `]`, dots included.
 * - Filters can follow a key or stand alone (`[name=x]` filters the current list),
 *   and a dot after the filter continues into the entry it found.
 *
 * Paths without brackets read exactly as they always have.
 *
 * This is a domain helper, not a static utility: {@see \Siren\Inbound\Service\Sources\GenericCommerceSource}
 * and {@see \Siren\Inbound\Service\Services\DefaultCommerceMappingService} depend on
 * it by type, so it can be swapped or stubbed like any other collaborator.
 *
 * @see \Siren\Inbound\Core\Models\SourceDefinition
 * @see \Siren\Inbound\Core\Models\OutcomeMapping
 */
final class JsonPathReader
{
    /**
     * Reads the value at the given path from a decoded body.
     *
     * @param array<string, mixed> $data The decoded payload (or a sub-tree of it).
     * @param string $path Path such as 'data.object.amount_total' or 'note_attributes[name=siren_tracking_id].value'.
     * @param mixed $default Value returned when the path does not resolve.
     * @return mixed The resolved value, or $default when any segment is missing.
     */
    public function get(array $data, string $path, $default = null)
    {
        $steps = $this->parse($path);

        if ($steps === null) {
            return $default;
        }

        $cursor = $data;

        foreach ($steps as $step) {
            if (!is_array($cursor)) {
                return $default;
            }

            if ($step[0] === 'key') {
                if (!array_key_exists($step[1], $cursor)) {
                    return $default;
                }

                $cursor = $cursor[$step[1]];

                continue;
            }

            $match = $this->findEntry($cursor, $step[1], $step[2]);

            if ($match === null) {
                return $default;
            }

            $cursor = $match;
        }

        return $cursor;
    }

    /**
     * The steps a path walks, as [kind, key or field, filter value], or null
     * for a malformed path. {@see PayloadProjection} walks the same steps to
     * keep only what a path reads.
     *
     * @return list<array{0: 'key', 1: string, 2: string}|array{0: 'filter', 1: string, 2: string}>|null
     */
    public function steps(string $path): ?array
    {
        return $this->parse($path);
    }

    /**
     * Finds the first entry of a list whose field equals the value.
     *
     * @param array<mixed> $list The list to search.
     * @param string $field The field each entry is compared on.
     * @param string $value The value the field must equal, compared as a string.
     * @return array<mixed>|null The matching entry, or null when none matches.
     */
    protected function findEntry(array $list, string $field, string $value): ?array
    {
        foreach ($list as $entry) {
            if (!is_array($entry) || !array_key_exists($field, $entry)) {
                continue;
            }

            $candidate = $entry[$field];

            if (is_bool($candidate) || !is_scalar($candidate)) {
                continue;
            }

            if ((string) $candidate === $value) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * Splits a path into key and filter steps.
     *
     * @param string $path The path.
     * @return list<array{0: 'key', 1: string, 2: string}|array{0: 'filter', 1: string, 2: string}>|null
     *         The steps, as [kind, key or field, filter value], or null when the path is malformed
     *         (an unclosed bracket, a filter with no `=`).
     */
    protected function parse(string $path): ?array
    {
        $steps = [];
        $length = strlen($path);
        $key = '';
        $offset = 0;

        while ($offset < $length) {
            $char = $path[$offset];

            if ($char === '.') {
                $steps[] = ['key', $key, ''];
                $key = '';
                $offset++;

                continue;
            }

            if ($char !== '[') {
                $key .= $char;
                $offset++;

                continue;
            }

            $close = strpos($path, ']', $offset);

            if ($close === false) {
                return null;
            }

            $filter = substr($path, $offset + 1, $close - $offset - 1);
            $equals = strpos($filter, '=');

            if ($equals === false || $equals === 0) {
                return null;
            }

            if ($key !== '') {
                $steps[] = ['key', $key, ''];
                $key = '';
            }

            $steps[] = ['filter', substr($filter, 0, $equals), substr($filter, $equals + 1)];

            $offset = $close + 1;

            // A dot that follows a filter starts the next key. It is not an empty key.
            if ($offset < $length && $path[$offset] === '.') {
                $offset++;
            }
        }

        if ($key !== '' || $steps === [] || $path === '' || substr($path, -1) === '.') {
            $steps[] = ['key', $key, ''];
        }

        return $steps;
    }
}
