<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Auth\Interfaces;

interface HasPermissionBindings
{
    /**
     * Retrieves the permission bindings array.
     *
     * This method returns an array that contains the permission bindings.
     *
     * @return array The permission bindings array.
     */
    public function getPermissionBindings(): array;
}