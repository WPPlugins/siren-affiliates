<?php

namespace Siren\EventForwarding\Core\Exceptions;

use Exception;

/**
 * A forwarded event's payload does not have the shape its wire format needs.
 *
 * The message names the field, such as `data.transaction.id`, so a sender
 * can tell what to fix. Nothing was recorded when this is thrown.
 *
 * @see \Siren\EventForwarding\Core\Interfaces\EventCodec::decode()
 */
class InvalidEventPayloadException extends Exception
{
    protected string $field;

    public function __construct(string $field, string $message)
    {
        $this->field = $field;

        parent::__construct($message);
    }

    /**
     * The path of the field that was refused, such as `data.opportunityId`.
     */
    public function getField(): string
    {
        return $this->field;
    }
}
