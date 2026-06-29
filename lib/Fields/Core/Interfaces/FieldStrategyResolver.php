<?php

namespace Siren\Fields\Core\Interfaces;

/**
 * Lookup interface for declared field-output strategies.
 *
 * Consumers (render interceptors, schema describers) bind to this interface
 * rather than the underlying registry so lazy-init and event-dispatch
 * mechanics stay out of their concern.
 */
interface FieldStrategyResolver
{
    public function getStrategy(string $fieldName): ?FieldStrategy;
}
