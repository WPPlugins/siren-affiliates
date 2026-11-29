<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Models\Collaborator;

/**
 * A form signup that made its new collaborator `active` at once, such as a
 * Gravity Forms feed or a Ninja Forms action set to make new people active.
 * Those forms have no review step, so no approval is announced and no
 * {@see CollaboratorAccountReady} is raised. This says the application was
 * approved on its own.
 *
 * No rule trigger lists it, so the rule trigger dispatch never hands it to a
 * notification rule or a portal notice, and no email, note or webhook
 * listens to it. The enroller engine listens to it, where it runs, to start
 * enrollers on "Approved". Whatever else may come to listen must keep what
 * WordPress does for these forms: no approved email, webhook or note.
 *
 * Siren's own form holds a new person `unvalidated` until they confirm, and
 * approves on signup through its confirmation link, which raises
 * {@see CollaboratorAccountReady}, so it never raises this. Accepting an
 * invitation is no form signup, so it never raises this either.
 *
 * The submission service raises it, after the signup's programs are added.
 * A connected site hands its signups to Siren Cloud, which raises it there.
 */
final class CollaboratorApprovedOnSignup implements Event
{
    /**
     * @param list<int> $programIds The programs the form gave.
     * @param string $source The form's source, such as `gravity_forms`.
     */
    public function __construct(
        public readonly Collaborator $collaborator,
        public readonly array $programIds,
        public readonly string $source
    ) {
    }

    /**
     * Names this happening. A signup creates a person once, so the person
     * names it, and a redelivery is the same happening.
     */
    public function happeningId(): string
    {
        return 'signup:' . $this->collaborator->getId();
    }

    public static function getId(): string
    {
        return 'collaborator_approved_on_signup';
    }
}
