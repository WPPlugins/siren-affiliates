<?php

namespace Siren\RuleTriggers\Core\Interfaces;

/**
 * A {@see RuleTrigger} implements this when its name does not read as the
 * end of a sentence that starts with "When". "Stops matching a condition
 * set" says what happens and not to whom, so "When stops matching a
 * condition set" is not a sentence.
 *
 * {@see getWhenClause()} gives the clause with its subject, such as
 * "someone stops matching a condition set". A consumer that words a rule as
 * a sentence reads it in place of the name. The trigger names no consumer,
 * and no consumer names a trigger id.
 */
interface HasWhenClause
{
    /** The happening as a clause that follows "When", in lower case and with no final stop. */
    public function getWhenClause(): string;
}
