<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\GraphQL\Interfaces;

interface HasTypeDefinitions
{
    /**
     * @return class-string<TypeDefinition>[]
     */
    public function getTypeDefinitions(): array;
}
