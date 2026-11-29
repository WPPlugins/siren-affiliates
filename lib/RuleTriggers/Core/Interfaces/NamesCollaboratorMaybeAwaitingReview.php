<?php

namespace Siren\RuleTriggers\Core\Interfaces;

/**
 * A marker a {@see RuleTrigger} implements when the collaborator a subject
 * names may still be awaiting review when it happens, as an applicant whose
 * form waits for a manager is.
 *
 * A consumer that acts on such a person while only active people earn, as
 * enrollers do, reads it to tell the person setting up a rule that the
 * person is acted on at once and earns once they are active. A consumer
 * that tells someone, such as a notification, has nothing to say about it.
 * The trigger names no consumer, and no consumer names a trigger id.
 */
interface NamesCollaboratorMaybeAwaitingReview
{
}
