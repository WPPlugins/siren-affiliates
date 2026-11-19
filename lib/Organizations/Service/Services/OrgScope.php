<?php

namespace Siren\Organizations\Service\Services;

use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;

/**
 * Runs work inside one org's tenant context and puts back exactly the
 * context the caller had: its org, or its lack of one, and its whole
 * property context.
 *
 * Portal v2 person routes read Siren's own tables one proven org at a time
 * (to-dos, links, the org hub). Each read goes through {@see self::inOrg()},
 * so an org's rows are read only under that org's tenant, and nothing a
 * reader did in one org reaches the next. The body moves here from
 * {@see \Siren\Collaborators\Service\Services\CollaboratorAccountService::inOrg()},
 * which delegates to this class once the packet lands, so the rule lives
 * once (KB 589 D9).
 *
 * Packet pkt/1075-v2-session.
 */
class OrgScope
{
    public function __construct(
        protected TenantContextProvider $tenant,
        protected PropertyContextProvider $properties,
    ) {
    }

    /**
     * Runs the callback with the tenant set to the org and every property
     * scope cleared: no write property, no accessible properties (null), no
     * selected property, unstamped reads off, and no record read
     * restrictions. Afterwards it restores the caller's org, or clears the
     * tenant when the caller had none, and restores the caller's property
     * context exactly as it was, never wider. A caller restricted to one
     * property is still restricted to it afterwards, since the middleware
     * reads null as the whole org. It restores when the callback throws, and
     * the exception still reaches the caller.
     *
     * The property context interface has no getter for the selected
     * property or the read restrictions, so the build wraps the callback in
     * {@see PropertyContextProvider::withUnrestrictedReads()}, which clears
     * and restores those with the accessible list, and saves and restores
     * the write property and unstamped reads itself.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function inOrg(int $orgId, callable $callback): mixed
    {
        $callerOrg = $this->currentOrgId();
        $writeProperty = $this->properties->getWritePropertyId();
        $includeUnstamped = $this->properties->readsIncludeUnstamped();

        try {
            return $this->properties->withUnrestrictedReads(function () use ($orgId, $callback): mixed {
                $this->properties->setWritePropertyId(null);
                $this->properties->setReadsIncludeUnstamped(false);
                $this->tenant->setOrgId($orgId);

                return $callback();
            });
        } finally {
            $this->properties->setWritePropertyId($writeProperty);
            $this->properties->setReadsIncludeUnstamped($includeUnstamped);

            if ($callerOrg === null) {
                $this->tenant->clearOrgId();
            } else {
                $this->tenant->setOrgId($callerOrg);
            }
        }
    }

    /** The caller's org, or null when it has none (getOrgId() throws on Siren Cloud then). */
    protected function currentOrgId(): ?int
    {
        try {
            return $this->tenant->getOrgId();
        } catch (\Throwable $e) {
            return null;
        }
    }
}
