<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Auth\Interfaces;

interface PlatformContextProvider
{
    public function getAdminUrl(): ?string;

    public function getPlatformName(): string;

    public function getPlatformLogoSrc(): string;

    public function getSiteUrl(): string;
}