<?php

namespace Siren\EventForwarding\Core\Exceptions;

use Exception;

/**
 * A forwarded event names a record that the receiving side does not have.
 *
 * Events that carry a model, such as the transaction behind a refund, travel
 * as a reference, and the receiving side looks the record up in its own
 * datastores. This is thrown when that look finds nothing. Nothing was
 * recorded when this is thrown.
 *
 * A missing transaction usually means the sale it belongs to has not arrived
 * yet, so the sender should try again later. A missing opportunity or
 * collaborator is less likely to appear later.
 *
 * @see \Siren\EventForwarding\Core\Interfaces\EventCodec::decode()
 */
class EventReferenceNotFoundException extends Exception
{
    /** The `reason` a REST answer carries for a record that was not found. */
    public const REASON = 'reference_not_found';

    protected string $field;

    public function __construct(string $field, string $message)
    {
        $this->field = $field;

        parent::__construct($message);
    }

    /**
     * The path of the reference that found nothing, such as `data.transaction`.
     */
    public function getField(): string
    {
        return $this->field;
    }
}
