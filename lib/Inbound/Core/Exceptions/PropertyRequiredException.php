<?php

namespace Siren\Inbound\Core\Exceptions;

use RuntimeException;

/**
 * An inbound connection was asked for without saying which Property, and the
 * organization has more than one that could be meant.
 */
final class PropertyRequiredException extends RuntimeException
{
    /**
     * @param int[] $propertyIds The Properties that could be meant.
     */
    public function __construct(private readonly array $propertyIds = [], string $message = 'This organization has more than one property. Choose which property this is for.')
    {
        parent::__construct($message);
    }

    /**
     * @return int[]
     */
    public function getPropertyIds(): array
    {
        return $this->propertyIds;
    }
}
