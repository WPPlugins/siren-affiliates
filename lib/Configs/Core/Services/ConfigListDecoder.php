<?php

namespace Siren\Configs\Core\Services;

/**
 * Decodes a config value that holds a list of string ids.
 *
 * The store round-trips the list as a JSON string, but a value can also arrive already-decoded
 * (e.g. straight off a request body before persistence). Centralising the decode keeps read
 * sites (resolvers, filters, recipe exporters) from each re-implementing the json_decode + shape
 * guard. Injected as a service rather than mixed in as a trait so it can be tested and swapped on
 * its own.
 */
class ConfigListDecoder
{
    /**
     * @param mixed $raw A stored JSON string, an already-decoded array, or garbage.
     * @return string[] The list of string ids; empty for anything unparseable.
     */
    public function decode($raw): array
    {
        if (is_array($raw)) {
            return array_values(array_filter($raw, 'is_string'));
        }

        $decoded = json_decode((string) $raw, true);

        return is_array($decoded) ? array_values(array_filter($decoded, 'is_string')) : [];
    }
}
