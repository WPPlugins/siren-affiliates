<?php

namespace Siren\EventForwarding\Core\Exceptions;

use Exception;

/**
 * A forwarded event names no opportunity the receiving side accepts.
 *
 * The site sent no tracking token, or one the receiving side does not
 * accept. Nothing was recorded, and the event can be sent again later. The
 * ingestion endpoint answers `unattributed`, as sale ingestion does for a
 * `trackingId` that matches no opportunity.
 *
 * @see \Siren\EventForwarding\Core\Interfaces\TrackingTokenResolver
 */
class EventUnattributedException extends Exception
{
    public function __construct(protected string $field, string $message)
    {
        parent::__construct($message);
    }

    /**
     * The path of the field that named no opportunity, such as `data.trackingToken`.
     */
    public function getField(): string
    {
        return $this->field;
    }
}
