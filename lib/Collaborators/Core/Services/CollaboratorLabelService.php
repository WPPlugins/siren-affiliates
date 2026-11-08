<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Collaborators\Core\Models\Collaborator;

/**
 * Gives the name to show for a collaborator on another record.
 *
 * Money records outlive the people they belong to. An obligation, a payout or
 * a conversion still has to say whose it is after the collaborator went to
 * the trash, and after the collaborator was deleted for good.
 *
 * A collaborator in the trash is shown by the plain name, with no marker. The
 * record keeps its status and the link to it still works, so its own screen
 * says it is in the trash. A deleted one has no name left to give, so the
 * answer is null. The screens read a missing
 * name as "the record is gone": they say "Deleted collaborator" in the
 * reader's language and leave out the link to a profile that no longer exists.
 */
class CollaboratorLabelService
{
    /**
     * @param Collaborator|null $collaborator The record, or null when it no longer exists.
     * @param int|null $collaboratorId The id the other record holds.
     * @return string|null Null when the collaborator no longer exists, or the other record names none.
     */
    public function label(?Collaborator $collaborator, ?int $collaboratorId): ?string
    {
        if ($collaborator === null) {
            return null;
        }

        return CollaboratorDisplayName::forMerchant($collaborator);
    }
}
