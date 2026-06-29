<?php

namespace Siren\Fields\Service\Interceptors;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Interceptor;
use Siren\Fields\Core\Interfaces\FieldStrategyResolver;

/**
 * Applies declared field strategies to the response body before it reaches
 * the global {@see \Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor}.
 *
 * Walks the response tree; when a key has a strategy registered, delegates
 * rendering to it. Keys without a declared strategy pass through unchanged —
 * the heuristic normalizer that runs globally catches the DateTime and
 * re-keying cases.
 *
 * Designed to run ahead of the normalizer: an empty map-strategy value
 * becomes `stdClass`, the normalizer's `!is_array($value)` guard passes it
 * through, and `json_encode` emits `{}`.
 *
 * @see \Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor
 */
class JsonFieldRenderInterceptor implements Interceptor
{
    protected FieldStrategyResolver $strategies;

    public function __construct(FieldStrategyResolver $strategies)
    {
        $this->strategies = $strategies;
    }

    public function process(Request $request, Response $response): void
    {
        $data = $response->getJson();

        // Preserve empty / 204-style bodies unchanged. `[null]` is what
        // controllers that called `setJson(null)` degrade into after
        // `ListResponseWrapperInterceptor` lifts a null body into a
        // single-element list.
        if (empty($data) || $data === [null]) {
            return;
        }

        $response->setJson($this->walk($data, null));
    }

    /**
     * @param string|null $fieldName Key under which this value is nested, or null at the response root.
     */
    protected function walk(mixed $value, ?string $fieldName): mixed
    {
        // Declared strategy for this field name wins over recursion into children.
        if ($fieldName !== null) {
            $strategy = $this->strategies->getStrategy($fieldName);
            if ($strategy !== null) {
                return $strategy->render($value);
            }
        }

        // No strategy declared at this node. Recurse into children so a
        // declared strategy on a nested key still applies.
        if (!is_array($value) || $value === []) {
            return $value;
        }

        $result = [];
        foreach ($value as $key => $child) {
            $childField = is_string($key) ? $key : null;
            $result[$key] = $this->walk($child, $childField);
        }

        return $result;
    }
}
