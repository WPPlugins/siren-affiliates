<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\GraphQL\Interfaces;

interface GraphQLStrategy
{
    public function registerTypeDefinition(callable $definitionGetter): void;

    public function execute(string $query, array $variables, ResolverContext $context): array;
}
