<?php

namespace Siren\Utilities\Core\Interfaces;

/**
 * Contributes a named status section to the Utilities → Status & Repair screen.
 *
 * Rows are scalar label/value pairs with a status chip ('ok' | 'warn' |
 * 'error' | 'info') and optional detail / repair action references. The
 * UI renders each section as a card, WooCommerce-Status style.
 *
 * Each StatusRow is a plain associative array so contributors can stay
 * light-weight (no nested value objects) and the REST projection is just
 * the array verbatim.
 *
 * @phpstan-type StatusRow array{
 *     label: string,
 *     value: string,
 *     status: 'ok'|'warn'|'error'|'info',
 *     detail?: string|null,
 *     repairId?: string|null
 * }
 */
interface StatusContributor
{
    public function getKey(): string;

    public function getLabel(): string;

    /**
     * @return list<StatusRow>
     */
    public function getRows(): array;
}
