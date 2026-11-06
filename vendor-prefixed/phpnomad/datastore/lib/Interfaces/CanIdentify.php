<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Datastore\Interfaces;

interface CanIdentify
{
    /**
     * @return array<string, int> Identifiers for this item, keyed by the field name.
     */
    public function getIdentity(): array;
}