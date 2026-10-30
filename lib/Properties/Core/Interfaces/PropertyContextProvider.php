<?php

namespace Siren\Properties\Core\Interfaces;

/**
 * The active property scope for a request, parallel to {@see \Siren\Organizations\Core\Interfaces\TenantContextProvider}.
 *
 * Property is a scope BELOW org. Two auth contexts populate it:
 *
 *  - **Connection / API-key ingest** sets a single write property (the property
 *    the inbound events belong to). New rows on property-anchored tables are
 *    stamped with it.
 *  - **Dashboard (JWT)** sets the member's accessible property set (which
 *    properties this member may see — an authorization boundary) plus an
 *    optional selected property (the one the user is currently viewing). Reads
 *    of property-anchored tables are constrained to {@see getReadScope()}.
 *
 * Only property-anchored tables (those carrying a `propertyId` column) are
 * affected; org-only tables are untouched. WordPress is single-property, so
 * it binds the default provider and never sets it: nothing is stamped and
 * every read is unrestricted there.
 */
interface PropertyContextProvider
{
    /**
     * The property to stamp on newly-created property-anchored rows, or null to
     * stamp nothing (dashboard writes, or ingest with no property resolved).
     */
    public function getWritePropertyId(): ?int;

    public function setWritePropertyId(?int $propertyId): void;

    /**
     * The properties this member may access. null means unrestricted (every
     * property in the org — the "no membership_properties rows" default).
     *
     * @param int[]|null $propertyIds
     */
    public function setAccessiblePropertyIds(?array $propertyIds): void;

    /**
     * The properties this member may access, whatever property they selected.
     * null means unrestricted. The Properties list and a Property's page use
     * it, so a member limited to some Properties sees only those.
     *
     * @return int[]|null
     */
    public function getAccessiblePropertyIds(): ?array;

    /**
     * The single property the dashboard is currently viewing, or null for the
     * member's full accessible scope ("All properties").
     */
    public function setSelectedPropertyId(?int $propertyId): void;

    /**
     * The property IDs a read is limited to, or null for unrestricted (org-wide).
     *
     * Resolves selection within the accessible set: a selected property outside
     * the accessible set yields an empty list (deny — the caller may not see it).
     *
     * @return int[]|null
     */
    public function getReadScope(): ?array;

    /**
     * Sets whether a restricted read also matches rows that carry no property
     * stamp.
     *
     * A connected site turns this on. It reads its own Property's rows and the
     * rows no Property stamped, such as those made from the dashboard, but
     * never the rows another site stamped. A dashboard member restricted to
     * some properties leaves it off, so unstamped rows stay hidden from them.
     * It has no effect while reads are unrestricted.
     */
    public function setReadsIncludeUnstamped(bool $include): void;

    /**
     * Whether a restricted read also matches rows with no property stamp.
     */
    public function readsIncludeUnstamped(): bool;

    /**
     * Runs work with the read scope lifted, then puts it back.
     *
     * Org scoping still applies, so the work sees every property in the
     * current org and nothing outside it. The write property is left alone.
     * For internal lookups that decide where data goes, such as which
     * connected sites receive a webhook, where the viewer's selected property
     * must not hide the record being looked up.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function withUnrestrictedReads(callable $work): mixed;
}
