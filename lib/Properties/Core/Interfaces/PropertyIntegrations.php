<?php

namespace Siren\Properties\Core\Interfaces;

/**
 * What each Property of the org is connected to.
 *
 * A Property is a site or business location. It is connected to the WordPress
 * connector, to Shopify, to Stripe, to the hosted tracker, or to several of
 * them at once. It has no platform of its own, so this is how a screen or a
 * check learns what a Property connects to.
 *
 * Each integration is described by:
 *
 * - `source`: what it connects to, `wordpress` for the connector or the slug of
 *   an inbound source such as `shopify`.
 * - `label`: the name a person knows it by.
 * - `kind`: `connector` for the WordPress connector, `inbound` for a source that
 *   sends Siren its orders.
 * - `connected`: whether it is working. A connector is connected while its
 *   grant stands. An inbound source is connected once it has a signing secret,
 *   and is only waiting for one until then.
 * - `testMode`: whether the source also has a test connection (inbound only).
 * - `preview`: true, and only there, on an integration shown for the
 *   integration preview ({@see \Siren\StoreRecords\Core\Interfaces\IntegrationPreview}).
 *   A preview is never connected, and only a screen asks for previews.
 * - `runs`: on the WordPress connector only, what its site runs, such as
 *   WooCommerce and Gravity Forms, each with its `id`, `name` and the features
 *   it `supports`. WordPress itself is not listed. Left out until the site
 *   reports, and empty when it reported no plugins Siren works with.
 *
 * The integrations of other orgs are never returned: the lookup runs in the
 * current org.
 */
interface PropertyIntegrations
{
    /**
     * @param int[] $propertyIds The Properties to describe.
     * @param bool $withPreviews Whether to add, for an org with the integration preview on, each integration a Property doesn't have.
     * @return array<int, list<array{source: string, label: string, kind: string, connected: bool, testMode: bool, preview?: true, runs?: list<array{id: string, name: string, supports: list<string>}>}>> The integrations of each Property, by Property id. A Property with none has an empty list.
     */
    public function forProperties(array $propertyIds, bool $withPreviews = false): array;

    /**
     * @param bool $withPreviews Whether to add, for an org with the integration preview on, each integration the Property doesn't have.
     * @return list<array{source: string, label: string, kind: string, connected: bool, testMode: bool, preview?: true, runs?: list<array{id: string, name: string, supports: list<string>}>}>
     */
    public function forProperty(int $propertyId, bool $withPreviews = false): array;

    /**
     * Whether any of the org's Properties is connected to the WordPress connector.
     */
    public function orgHasConnector(): bool;
}
