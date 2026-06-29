<?php

namespace Siren\Fields\Core\Services;

use stdClass;

/**
 * Decodes and coerces JSON payload columns whose contract is "map or null"
 * or "map with a known shape." Encapsulates the tricky bits that adapters
 * kept reinventing:
 *
 * - `JSON_THROW_ON_ERROR` so malformed content is a catchable signal rather
 *   than indistinguishable from a stored `null` or `false`.
 * - Empty-array → `stdClass` coercion so `json_encode` emits `{}` not `[]`.
 * - Map-vs-list discrimination via `array_is_list` for adapters that need
 *   to reject JSON arrays.
 */
class JsonMapService
{
    /**
     * Decodes a JSON string into a map suitable for JSON response output.
     * Returns the decoded array for populated maps, a `stdClass` for empty
     * maps (so `json_encode` emits `{}`), or `null` for malformed JSON,
     * JSON lists, or non-map scalars.
     *
     * @return array<string, mixed>|stdClass|null
     */
    public function decodeMap(string $raw): array|stdClass|null
    {
        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return null;
        }

        if ($decoded === []) {
            return new stdClass();
        }

        // Deliberately not array_is_list(): WordPress 6.5 polyfills it, so
        // Plugin Check flags the call against our 6.4 minimum even though
        // PHP 8.1+ provides it natively. Don't "simplify" this back.
        if (is_array($decoded) && array_keys($decoded) !== range(0, count($decoded) - 1)) {
            return $decoded;
        }

        return null;
    }

    /**
     * Decodes a JSON string into an array, falling back to `$default` for
     * malformed or non-array input. Use when the caller expects a known
     * shape (e.g. `['fields' => []]`) and will read or mutate the result
     * further.
     *
     * @param array<array-key, mixed> $default
     * @return array<array-key, mixed>
     */
    public function decodeArray(string $raw, array $default = []): array
    {
        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return $default;
        }

        return is_array($decoded) ? $decoded : $default;
    }

    /**
     * Coerces an empty array to `stdClass` so `json_encode` emits `{}`.
     * Pass-through for populated arrays and non-array values. Use on
     * nested fields whose contract is "map, possibly empty."
     */
    public function coerceEmptyMap(mixed $value): mixed
    {
        return $value === [] ? new stdClass() : $value;
    }
}
