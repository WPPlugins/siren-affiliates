<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Template\Interfaces;

interface CanResolveUrls
{
    /**
     * @param string $assetName
     * @return string
     */
    public function getUrl(string $assetName): string;
}