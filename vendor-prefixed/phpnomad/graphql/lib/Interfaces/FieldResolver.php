<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\GraphQL\Interfaces;

interface FieldResolver
{
    public function resolve(mixed $rootValue, array $args, ResolverContext $context): mixed;
}
