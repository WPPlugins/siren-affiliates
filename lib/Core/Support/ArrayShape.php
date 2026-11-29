<?php

namespace Siren\Core\Support;

/**
 * Tells a list from a map, exactly as PHP's array_is_list() does.
 *
 * PHP 8.1 and later always provide array_is_list(), and Siren needs PHP 8.2.
 * WordPress only added a polyfill for it in 6.5, so Plugin Check flags every
 * call against the free plugin's WordPress 6.4 minimum. Shared code calls
 * this instead.
 */
final class ArrayShape
{
    /**
     * Whether the keys are 0, 1, 2 and so on, in that order. An empty array
     * is a list.
     *
     * @param array<array-key, mixed> $value
     */
    public static function isList(array $value): bool
    {
        $expected = 0;

        foreach ($value as $key => $unused) {
            if ($key !== $expected) {
                return false;
            }

            $expected++;
        }

        return true;
    }
}
