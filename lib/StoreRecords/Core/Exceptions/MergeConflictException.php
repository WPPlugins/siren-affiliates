<?php

namespace Siren\StoreRecords\Core\Exceptions;

use Siren\StoreRecords\Core\Models\MergeConflict;

/**
 * The merge has questions the merchant hasn't answered, or answered with a
 * choice it doesn't offer. Nothing was merged. A route answers 409 with the
 * questions, so the dialog can ask them.
 */
class MergeConflictException extends MergeRefusedException
{
    /**
     * @param list<MergeConflict> $conflicts The questions still open.
     */
    public function __construct(private array $conflicts, string $message = 'Answer the merge\'s questions before merging.')
    {
        parent::__construct($message);
    }

    /**
     * @return list<MergeConflict>
     */
    public function getConflicts(): array
    {
        return $this->conflicts;
    }
}
