<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Template\Interfaces;

interface CanResolvePaths
{
    /**
     * @param string $assetName
     * @return string
     */
    public function getPath(string $assetName = ''): string;
}