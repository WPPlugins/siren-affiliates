<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Update\Interfaces;

interface StoredVersionDatastore
{
    public function getStoredVersion(): ?string;

    public function updateStoredVersion(string $version): void;
}