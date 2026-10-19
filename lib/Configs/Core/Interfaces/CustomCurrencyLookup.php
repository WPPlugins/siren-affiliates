<?php

namespace Siren\Configs\Core\Interfaces;

use Siren\Commerce\Models\Currency;

/**
 * The currencies the current org defined itself, such as points.
 *
 * Custom currencies are an Essentials feature. Without them a site has only
 * the currencies the registry holds, which is what
 * {@see \Siren\Configs\Core\Services\NoCustomCurrencies} answers. The
 * Essentials initializer binds the real lookup over it.
 */
interface CustomCurrencyLookup
{
    /**
     * Whether this edition has custom currencies at all.
     */
    public function supported(): bool;

    /**
     * The org's own currency with this upper-case code, or null when it has none.
     */
    public function find(string $code): ?Currency;

    /**
     * Every currency the org defined itself, keyed by code.
     *
     * @return array<string, Currency>
     */
    public function all(): array;
}
