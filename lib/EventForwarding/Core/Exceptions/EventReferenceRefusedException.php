<?php

namespace Siren\EventForwarding\Core\Exceptions;

use Exception;

/**
 * A forwarded event names a record that exists here and that the sender may
 * never act on, such as an order another store in the organization recorded.
 *
 * Unlike {@see EventReferenceNotFoundException}, waiting does not help, so
 * the sender must not send the event again.
 */
class EventReferenceRefusedException extends Exception
{
    public function __construct(protected string $field, string $message)
    {
        parent::__construct($message);
    }

    /**
     * The path of the reference that was refused, such as `data.transaction`.
     */
    public function getField(): string
    {
        return $this->field;
    }
}
