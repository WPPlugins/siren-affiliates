<?php

namespace Siren\Core\Core\Exceptions;

use InvalidArgumentException;
use Throwable;

/**
 * A bulk permanent delete stopped partway, because deleting one record was
 * refused after the earlier ones were already gone.
 *
 * The message says which records were deleted, which one was refused and why,
 * and which were not tried and stay as they were. It extends
 * InvalidArgumentException, as the refusal it wraps does, so a route that
 * answers a refusal still answers this one.
 */
class BulkDeleteInterruptedException extends InvalidArgumentException
{
    /**
     * @param string[] $deleted Labels of the records that were deleted.
     * @param string $refused Label of the record whose deletion was refused.
     * @param string[] $untouched Labels of the records that were not tried.
     */
    public function __construct(
        protected array $deleted,
        protected string $refused,
        protected array $untouched,
        Throwable $refusal,
    ) {
        $message = 'Only part of this list was deleted. ';
        $message .= $deleted === [] ? 'Deleted: nobody. ' : 'Deleted: ' . implode(', ', $deleted) . '. ';
        $message .= 'Refused: ' . $refused . '. ' . $refusal->getMessage();

        if ($untouched !== []) {
            $message .= ' Not tried, and left as they were: ' . implode(', ', $untouched) . '.';
        }

        parent::__construct($message, 0, $refusal);
    }

    /** @return string[] */
    public function getDeleted(): array
    {
        return $this->deleted;
    }

    public function getRefused(): string
    {
        return $this->refused;
    }

    /** @return string[] */
    public function getUntouched(): array
    {
        return $this->untouched;
    }
}
