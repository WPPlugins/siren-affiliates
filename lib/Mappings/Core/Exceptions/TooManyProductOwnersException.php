<?php

namespace Siren\Mappings\Core\Exceptions;

use RuntimeException;
use Siren\Mappings\Core\Services\ProductOwnerService;

/**
 * A change named more owners than one product may have
 * ({@see ProductOwnerService::MAX_OWNERS}). Nothing was written.
 */
class TooManyProductOwnersException extends RuntimeException
{
    public function __construct(public readonly int $count)
    {
        parent::__construct(sprintf(
            'A product can have up to %d owners, and this change names %d.',
            ProductOwnerService::MAX_OWNERS,
            $count
        ));
    }
}
