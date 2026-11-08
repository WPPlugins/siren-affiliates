<?php

namespace Siren\EngineActivity\Service\Services;

use Siren\Core\Core\Interfaces\CurrentRequestStrategy;
use Siren\Core\Services\OccurredAtContext;
use Siren\EngineActivity\Core\Models\PausedIngest;
use Siren\Inbound\Core\Support\InboundPropertyContext;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;

/**
 * Puts back, for one replay, the request context the event arrived with.
 *
 * Three things carry over from the original request:
 *
 * - The time it arrived. A transaction and an engagement are dated by it, and
 *   its usage counts toward that month ({@see OccurredAtContext}), as a
 *   connected store's own event times already did. The month an event arrived
 *   in is when the activity happened, and last month's backlog must not spend
 *   this month's allowance. A time older than the context keeps is dated now.
 * - The property it was received for. Rows the replay writes are stamped
 *   with it, as they would have been live.
 * - The opportunity it belongs to. The visitor opportunity locators read it
 *   from the `X-Siren-Oid` header, so the replayed visit adds to the
 *   opportunity the endpoint reserved and handed back to the sender, rather
 *   than starting a new one the sender never heard of.
 *
 * The hosted platform's request context reads headers and cookies from the
 * superglobals ({@see \Siren\Testing\Strategies\SuperglobalHttpRequestContext}),
 * which is why the header is set there. The storefront guard sets the same
 * header the same way. Any opportunity header or cookie already present is
 * removed for the replay and restored afterwards, so one replay cannot point
 * the next at its opportunity.
 *
 * A replay also sets the current request ({@see CurrentRequestStrategy}),
 * because the visit's collaborator locator reads the collaborator from it.
 * That strategy is a singleton that lives as long as the process, so the
 * request in place before the replay is put back afterwards, even when there
 * was none. Without that, a task worker that drains one org's queue keeps the
 * last replayed visit as its current request, and the next site visit it
 * records, for any org, is credited to that visit's collaborator ahead of the
 * one the visit's own referral names.
 */
class PausedIngestReplayScope
{
    protected const HEADER = 'HTTP_X_SIREN_OID';
    protected const RAW_HEADER = 'X_SIREN_OID';
    protected const COOKIE = 'oid';

    public function __construct(
        protected PropertyContextProvider $properties,
        protected CurrentRequestStrategy $requests,
        protected ?InboundPropertyContext $inboundProperty = null,
        protected ?OccurredAtContext $occurredAt = null
    ) {
    }

    /**
     * @template T
     * @param PausedIngest $event
     * @param callable(): T $work
     * @return T
     */
    public function run(PausedIngest $event, callable $work)
    {
        $previousProperty = $this->properties->getWritePropertyId();
        $previousInbound = $this->inboundProperty?->propertyId();
        $previousRequest = $this->requests->getCurrentRequest();
        $previousHeader = $_SERVER[self::HEADER] ?? null;
        $previousRawHeader = $_SERVER[self::RAW_HEADER] ?? null;
        $previousCookie = $_COOKIE[self::COOKIE] ?? null;

        $this->clearOpportunity();

        if ($event->getOpportunityId() !== null) {
            $_SERVER[self::HEADER] = (string) $event->getOpportunityId();
        }

        $this->properties->setWritePropertyId($event->getWritePropertyId());
        // The event waited on a Property's connection, so the replay reads and
        // signs for that Property, as the request that queued it did.
        $this->inboundProperty?->set($event->getWritePropertyId());

        try {
            return $this->occurredAt !== null ? $this->occurredAt->runAt($event->getCreatedDate(), $work) : $work();
        } finally {
            $this->properties->setWritePropertyId($previousProperty);
            $this->inboundProperty?->set($previousInbound);
            $this->requests->setCurrentRequest($previousRequest);
            $this->clearOpportunity();

            if ($previousHeader !== null) {
                $_SERVER[self::HEADER] = $previousHeader;
            }

            if ($previousRawHeader !== null) {
                $_SERVER[self::RAW_HEADER] = $previousRawHeader;
            }

            if ($previousCookie !== null) {
                $_COOKIE[self::COOKIE] = $previousCookie;
            }
        }
    }

    /**
     * Removes any opportunity header or cookie from the request context.
     */
    protected function clearOpportunity(): void
    {
        unset($_SERVER[self::HEADER], $_SERVER[self::RAW_HEADER], $_COOKIE[self::COOKIE]);
    }
}
