<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Registry\Interfaces;

interface CanGet
{
    /**
     * @param string $id
     * @return ?object
     */
    public function get(string $id): ?object;

    /**
     * Gets all items.
     *
     * @return array
     */
    public function getAll(): array;

    /**
     * Gets all keys
     *
     * @return string[]
     */
    public function getKeys(): array;
}