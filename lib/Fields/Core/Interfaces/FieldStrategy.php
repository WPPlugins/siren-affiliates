<?php

namespace Siren\Fields\Core\Interfaces;

/**
 * Strategy for rendering a field's value into its output-ready form.
 *
 * One implementation per supported output shape (map, collection, temporal,
 * etc.). Registered per field via {@see \Siren\Fields\Core\Events\FieldStrategyRegistryInitiated}
 * and invoked by `JsonFieldRenderInterceptor` when building a response.
 *
 * Implementations return native PHP values that the downstream JSON encoder
 * can serialize directly — they do not produce JSON strings themselves.
 */
interface FieldStrategy
{
    public function render(mixed $value): mixed;
}
