<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Loader\Interfaces;
interface HasClassDefinitions
{
    /**
     * Specifies class definitions
     *
     * @return array<class-string,class-string|class-string[]> One or multiple interfaces that are implemented by the key.
     */
    public function getClassDefinitions(): array;
}