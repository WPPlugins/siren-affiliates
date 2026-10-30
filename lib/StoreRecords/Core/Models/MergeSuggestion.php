<?php

namespace Siren\StoreRecords\Core\Models;

use DateTime;
use InvalidArgumentException;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * Siren's suggestion that two of its records of one kind may be the same
 * thing, such as two coupons with the same code at different stores.
 *
 * Siren never merges on its own. It keeps one row for each pair of records,
 * the lower id first, with the signal that matched and how strong it is, and
 * the merchant merges or dismisses. A dismissed pair stays dismissed, because
 * its row stays and the pair is unique. Every kind keeps these rows in its
 * own `{kind}MergeSuggestions` table with these columns.
 */
final class MergeSuggestion implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;
    use WithModifiedDate;

    public const STATE_OPEN = 'open';
    public const STATE_DISMISSED = 'dismissed';

    /** The unique index on the pair, which keeps one row for each pair. */
    public const PAIR_KEY_INDEX = 'pairKey';

    /** The longest signal name, such as `same_code`. */
    public const SIGNAL_LENGTH = 50;

    /**
     * @param int $recordId The lower of the two record ids.
     * @param int $otherRecordId The higher of the two record ids.
     * @param string $signal What matched, such as `same_code`. Each kind names its own.
     * @param int $strength How strongly the signal suggests a match. Higher ranks first.
     * @param string $state {@see self::STATE_OPEN} or {@see self::STATE_DISMISSED}.
     */
    public function __construct(
        int $id,
        protected int $recordId,
        protected int $otherRecordId,
        protected string $signal,
        protected int $strength,
        protected string $state,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null
    ) {
        $this->id = $id;
        $this->createdDate = $createdDate ?? new DateTime();
        $this->modifiedDate = $modifiedDate ?? clone $this->createdDate;
    }

    /**
     * The two ids of a pair in the order a row keeps them, lower first.
     *
     * @return array{0: int, 1: int}
     * @throws InvalidArgumentException When both ids are the same record.
     */
    public static function orderedPair(int $first, int $second): array
    {
        if ($first === $second) {
            throw new InvalidArgumentException('A record is never suggested as a match for itself.');
        }

        return $first < $second ? [$first, $second] : [$second, $first];
    }

    public function getRecordId(): int
    {
        return $this->recordId;
    }

    public function getOtherRecordId(): int
    {
        return $this->otherRecordId;
    }

    public function getSignal(): string
    {
        return $this->signal;
    }

    public function getStrength(): int
    {
        return $this->strength;
    }

    public function getState(): string
    {
        return $this->state;
    }

    public function isDismissed(): bool
    {
        return $this->state === self::STATE_DISMISSED;
    }
}
