<?php

namespace Siren\Collaborators\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskDispatchFailedException;
use Siren\Collaborators\Core\Interfaces\CollaboratorAccountCheck;
use Siren\Collaborators\Core\Interfaces\CollaboratorInvitationSender;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\CollaboratorInvitation;
use Siren\Configs\Core\Enums\FeatureFlag;
use Siren\Configs\Core\Interfaces\FeatureFlags;
use Siren\Organizations\Core\Interfaces\OrganizationOutreachGate;

/**
 * Emails the people an import brings in a link to set up their account, as
 * an invitation ({@see CollaboratorInvitations}), so it is the same email,
 * with the merchant's own words, that the Collaborators screen sends.
 *
 * Someone the import made invited joins when they accept. Someone it added
 * directly gets the same email, and accepting sets up their account and
 * keeps the status they were given.
 *
 * The same rules hold as for any invitation:
 *
 * - Nothing goes out until the organization's email is confirmed. Each
 *   email is a job that holds until then, and confirming sends the held
 *   ones at once.
 * - Nobody is emailed twice: not someone with a live invitation, and not
 *   someone who already has an account.
 * - It needs a platform that sends invitations, and the invitation work
 *   switched on, as the invite form does.
 */
class ImportedCollaboratorEmails
{
    /** The email was queued. */
    public const QUEUED = 'queued';

    /** The email would be queued. Used by the preview. */
    public const SEND = 'send';

    /** They have a live invitation, so no second email goes. */
    public const ALREADY_INVITED = 'alreadyInvited';

    /** They have an account already, so they sign in instead. */
    public const HAS_ACCOUNT = 'hasAccount';

    /** This site sends no invitation emails. */
    public const UNAVAILABLE = 'unavailable';

    public function __construct(
        protected CollaboratorInvitationSender $sender,
        protected FeatureFlags $flags,
        protected CollaboratorInvitations $invitations,
        protected CollaboratorAccountCheck $accounts,
        protected OrganizationOutreachGate $gate
    ) {
    }

    /**
     * Whether this site can send the emails at all.
     */
    public function isAvailable(): bool
    {
        return $this->sender->isAvailable() && $this->flags->isOn(FeatureFlag::ONBOARDING_WIZARD);
    }

    /**
     * Whether the emails wait for the organization to confirm its email.
     */
    public function isHeld(): bool
    {
        return !$this->gate->canReachPeople();
    }

    /**
     * What would become of an email to each address, for the preview. An
     * address with an existing record is checked for an account too.
     *
     * @param array<string, Collaborator|null> $people The address, and the record it already has, if any.
     * @return array<string, string> By address as given: {@see SEND}, {@see ALREADY_INVITED} or {@see HAS_ACCOUNT}.
     * @throws DatastoreErrorException
     */
    public function plan(array $people): array
    {
        if ($people === []) {
            return [];
        }

        $invited = array_flip(array_map('strtolower', $this->invitations->alreadyInvited(array_map('strval', array_keys($people)))));
        $states = [];

        foreach ($people as $email => $existing) {
            $email = (string) $email;

            if (isset($invited[strtolower($email)])) {
                $states[$email] = self::ALREADY_INVITED;
            } elseif ($existing !== null && $this->accounts->hasAccount($existing->getId())) {
                $states[$email] = self::HAS_ACCOUNT;
            } else {
                $states[$email] = self::SEND;
            }
        }

        return $states;
    }

    /**
     * Queues the email for one collaborator the import brought in.
     *
     * @param string|null $message The merchant's own words, as plain text.
     * @param string $statusOnAccept The status accepting gives: what an invited person joins as, or the status someone added directly already has.
     * @return string {@see QUEUED}, {@see ALREADY_INVITED}, {@see HAS_ACCOUNT} or {@see UNAVAILABLE}.
     * @throws DatastoreErrorException
     * @throws TaskDispatchFailedException
     */
    public function send(Collaborator $collaborator, ?string $message, string $statusOnAccept): string
    {
        if (!$this->isAvailable()) {
            return self::UNAVAILABLE;
        }

        $email = (string) $collaborator->getEmail();

        if ($this->invitations->alreadyInvited([$email]) !== []) {
            return self::ALREADY_INVITED;
        }

        if ($this->accounts->hasAccount($collaborator->getId())) {
            return self::HAS_ACCOUNT;
        }

        $this->invitations->queue([new CollaboratorInvitation(
            $email,
            [],
            [],
            [],
            in_array($statusOnAccept, CollaboratorInvitation::statuses(), true) ? $statusOnAccept : CollaboratorInvitation::ACTIVATE,
            CollaboratorInvitation::cleanMessage($message)
        )]);

        return self::QUEUED;
    }
}
