<?php

namespace Siren\Programs\Core\Models;

use DateTimeImmutable;

/**
 * One open sweep: a change that touched everyone one program or distributor
 * reaches, waiting to be read through in batches.
 *
 * - `kind` is {@see self::FLIP} when the record started paying money, so the
 *   sweep raises a flip for each member whose answer turned yes, or
 *   {@see self::RELEASE} when it stopped, so the sweep deletes the claim of
 *   each member whose answer turned no.
 * - `source` is the record, or the one group binding, the change was about.
 *   An {@see self::ADD} sweep has none.
 * - {@see self::ADD} is a change that added named collaborators to records
 *   (`added`), such as a program, a distributor or a group. The sweep reads
 *   only `collaboratorIds`, in id order, and answers for each what she was paid
 *   before the add by leaving every added record out.
 * - `cause` is what each flip is named for.
 * - `cursor` is the last collaborator id done. The batch after it starts
 *   above it.
 * - `attempts`, `nextAttemptAt` and `deadAt` work as on
 *   {@see MoneyFlipClaim}.
 */
final class MoneyFlipSweep
{
    public const FLIP = 'flip';
    public const RELEASE = 'release';
    public const ADD = 'add';

    /**
     * @param self::FLIP|self::RELEASE|self::ADD $kind
     * @param list<int> $collaboratorIds Who an ADD sweep reads, ascending.
     * @param list<MoneyCause> $added What an ADD sweep added them to.
     */
    public function __construct(
        public readonly int $id,
        public readonly string $kind,
        public readonly ?MoneyAssumption $source,
        public readonly MoneyCause $cause,
        public readonly int $cursor,
        public readonly DateTimeImmutable $openedAt,
        public readonly int $attempts,
        public readonly ?DateTimeImmutable $nextAttemptAt,
        public readonly ?DateTimeImmutable $deadAt,
        public readonly array $collaboratorIds = [],
        public readonly array $added = [],
    ) {
    }
}
