<?php

namespace Siren\Programs\Core\Models;

/**
 * What a change's money answers were before it was written, taken by
 * {@see \Siren\Programs\Core\Services\MoneyFlips} before the write and
 * handed back to it after.
 *
 * It holds one of two things:
 *
 * - **Answers** for a few collaborators, read before the write
 *   (`$answers`, by collaborator id). A change that touches named
 *   collaborators takes these: adding her to a program, a distributor or a
 *   group, approving her.
 * - **A source's verdict** for a change that touches everyone a program or
 *   distributor reaches: whether the record paid money before the write
 *   (`$sourcePaidBefore`), and what to leave out of each collaborator's
 *   answer to read it as it stood (`$without`). Each collaborator's own
 *   answer is read later, in batches, by
 *   {@see \Siren\Programs\Core\Services\MoneyFlips::sweep()}.
 */
final class MoneyBefore
{
    /**
     * @param array<int, bool> $answers By collaborator id.
     */
    private function __construct(
        public readonly array $answers,
        public readonly ?bool $sourcePaidBefore,
        public readonly ?MoneyAssumption $without,
    ) {
    }

    /**
     * @param array<int, bool> $answers By collaborator id.
     */
    public static function answers(array $answers): self
    {
        return new self($answers, null, null);
    }

    public static function source(bool $paidBefore, MoneyAssumption $without): self
    {
        return new self([], $paidBefore, $without);
    }

    public function isSource(): bool
    {
        return $this->without !== null;
    }
}
