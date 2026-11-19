<?php

namespace Siren\Users\Service\Services;

use Siren\TermsAcceptances\Core\Enums\AcceptanceContext;
use Siren\TermsAcceptances\Core\Services\TermsAcceptanceService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\CollaboratorLinkOutcome;
use Siren\Collaborators\Service\Exceptions\InvalidRegistrationTokenException;
use Siren\Collaborators\Service\Services\CollaboratorAccountService;
use Siren\Collaborators\Service\Services\CollaboratorRegistrationTokens;
use Siren\Memberships\Core\Datastores\Membership\Interfaces\MembershipDatastore;
use Siren\Memberships\Core\Enums\Roles;
use Siren\Memberships\Core\Models\Membership;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastore;
use Siren\Organizations\Core\Models\Org;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Users\Core\Interfaces\CollaboratorAddressLinkSender;
use Siren\Users\Service\Exceptions\CollaboratorLinkForAnotherAccountException;
use Siren\Users\Service\Exceptions\CollaboratorLinkRefusedException;
use Siren\Users\Service\Exceptions\InvalidCollaboratorLinkException;

/**
 * The ways a signed-in person adds collaborators to their Siren account, and
 * takes them off again.
 *
 * The account and its collaborators are tied by the mapping in each org, never
 * by an email address. An address only proves the person should get a link:
 *
 *  1. An invite. The invite email's token proves the reader got mail at the
 *     invited address. Whoever holds it can add that one collaborator to the
 *     account they are signed in to, whatever that account's own address is,
 *     after confirming.
 *  2. Link another email. From the portal, the person names an address and
 *     Siren sends a single-use link to it. Opening the link while signed in to
 *     the same account, and confirming, adds every collaborator under that
 *     address, in every org.
 *
 * An account holds one collaborator per org. When a link would give it a
 * second one, the link is refused with a message that names the org. Merging
 * two collaborator records moves money, codes and history between them, and
 * those records belong to the org, so a merge stays the org's decision. The
 * person can unlink the other collaborator first if the new one is the one
 * they want.
 *
 * Only the account's own address signs in. Linked addresses receive links and
 * nothing else, so an address on a collaborator never becomes a way into an
 * account.
 *
 * @see CollaboratorAccountService The links themselves.
 */
class CollaboratorAccountLinks
{
    public function __construct(
        protected CollaboratorAccountService $accounts,
        protected CollaboratorRegistrationTokens $inviteTokens,
        protected CollaboratorAddressLinkTokens $linkTokens,
        protected CollaboratorAddressLinkSender $sender,
        protected MembershipDatastore $memberships,
        protected OrgDatastore $orgs,
        protected LoggerStrategy $logger,
        protected TenantContextProvider $tenant,
        protected SingleUseTokens $spentTokens,
        protected OrgSessionFloors $sessionFloors,
        protected InviteFloors $inviteFloors,
        protected TermsAcceptanceService $termsAcceptances,
    ) {
    }

    /**
     * What an invite would add to an account, for the confirm screen.
     *
     * @return array{orgId: int, orgName: string, email: string}
     * @throws InvalidRegistrationTokenException
     * @throws DatastoreErrorException
     */
    public function describeInvite(string $token): array
    {
        $invite = $this->resolveInvite($token);

        if ($this->isRetired($invite, $token)) {
            throw new InvalidRegistrationTokenException('This invitation was already used.');
        }

        return [
            'orgId' => $invite['orgId'],
            'orgName' => $this->orgName($invite['orgId']),
            'email' => trim((string) $invite['collaborator']->getEmail()),
        ];
    }

    /**
     * Adds the invited collaborator to the signed-in account.
     *
     * The invite works once. A link spends it, so it can't add the
     * collaborator to another account later, even after this one unlinks it.
     * A link or unlink also retires every other copy signed before it.
     * A refused link leaves it unspent, so the person can unlink the other
     * collaborator and try again. Opening a spent invite from the account it
     * linked answers as already linked.
     *
     * A new link records that the person accepted the Privacy Policy for the
     * inviting org, as a collaborator registering does.
     *
     * @return array{orgId: int, orgName: string, email: string, status: string}
     * @throws InvalidRegistrationTokenException
     * @throws CollaboratorLinkRefusedException
     * @throws DatastoreErrorException
     */
    public function claimInvite(int $userId, string $token): array
    {
        $invite = $this->resolveInvite($token);
        $collaborator = $invite['collaborator'];
        $orgName = $this->orgName($invite['orgId']);
        $spentKey = SingleUseTokens::keyFor($token);

        if ($this->isRetired($invite, $token)) {
            $held = $this->accounts->linkedCollaborator($userId, $invite['orgId']);

            if ($held === null || (int) $held->getId() !== (int) $collaborator->getId()) {
                throw new InvalidRegistrationTokenException('This invitation was already used.');
            }

            return [
                'orgId' => $invite['orgId'],
                'orgName' => $orgName,
                'email' => trim((string) $collaborator->getEmail()),
                'status' => CollaboratorLinkOutcome::ALREADY_LINKED,
            ];
        }

        $outcome = $this->accounts->linkCollaborator($userId, $invite['orgId'], (int) $collaborator->getId());

        if ($outcome->isLinked()) {
            // Spent after the link, which the link lock makes the only one.
            // A spend that loses a race changes nothing: the collaborator is
            // this account's either way.
            $this->spentTokens->spend(CollaboratorRegistrationTokens::SPENT_KIND, $spentKey, $invite['expiresAt']);

            if ($outcome->status === CollaboratorLinkOutcome::LINKED) {
                $this->inviteFloors->raise($invite['orgId'], (int) $collaborator->getId());
            }

            // The confirm screen says adding the collaborator means accepting
            // the Privacy Policy. A collaborator accepts that page only.
            // Never throws: the link stands whatever happens here.
            $this->termsAcceptances->recordQuietly($userId, $invite['orgId'], AcceptanceContext::CollaboratorInvite);
        }

        if (!$outcome->isLinked()) {
            if ($outcome->status === CollaboratorLinkOutcome::FAILED) {
                throw new DatastoreErrorException('The collaborator could not be linked.');
            }

            throw new CollaboratorLinkRefusedException(\esc_html($this->refusal($outcome->status, $orgName)));
        }

        return [
            'orgId' => $invite['orgId'],
            'orgName' => $orgName,
            'email' => trim((string) $collaborator->getEmail()),
            'status' => $outcome->status,
        ];
    }

    /**
     * Sends a single-use link to an address the signed-in person wants to add.
     *
     * The answer is the same whether or not any org has a collaborator under
     * the address, so this can't be used to find out who collaborates where.
     *
     * @throws \InvalidArgumentException When the address isn't an email address.
     * @throws \RuntimeException When the email could not be sent.
     */
    public function requestAddressLink(int $userId, string $address): void
    {
        $address = trim($address);

        if ($address === '' || filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException('Enter a valid email address.');
        }

        $outcome = $this->sender->send($address, $this->linkTokens->issue($userId, $address));

        if (!$outcome->wasSent()) {
            $this->logger->error('[collaborator-links] The link email was not sent: ' . (string) $outcome->getReason());

            throw new \RuntimeException('Siren could not send the email. Try again in a few minutes.');
        }
    }

    /**
     * Spends a link-another-email token and adds every collaborator under
     * its address to the signed-in account.
     *
     * Each org is reported on its own. One refused org doesn't stop the rest.
     *
     * @return array{email: string, links: list<array{orgId: int, orgName: string, status: string, message: ?string}>}
     * @throws InvalidCollaboratorLinkException
     * @throws CollaboratorLinkForAnotherAccountException
     * @throws DatastoreErrorException
     */
    public function confirmAddressLink(int $userId, string $token): array
    {
        $address = $this->linkTokens->redeem($token, $userId);

        $links = [];

        foreach ($this->accounts->linkAddress($userId, $address) as $outcome) {
            $orgName = $this->orgName($outcome->orgId);

            if ($outcome->status === CollaboratorLinkOutcome::LINKED) {
                $this->inviteFloors->raise($outcome->orgId, $outcome->collaboratorId);
            }

            $links[] = [
                'orgId' => $outcome->orgId,
                'orgName' => $orgName,
                'status' => $outcome->status,
                'message' => $outcome->isLinked() ? null : $this->refusal($outcome->status, $orgName),
            ];
        }

        return ['email' => $address, 'links' => $links];
    }

    /**
     * Every collaborator the account holds, one per org.
     *
     * @return list<array{orgId: int, orgName: string, collaboratorId: int, email: string, fullName: string, role: string}>
     * @throws DatastoreErrorException
     */
    public function linkedCollaborators(int $userId): array
    {
        $linked = [];

        foreach ($this->activeMemberships($userId) as $membership) {
            $collaborator = $this->accounts->linkedCollaborator($userId, $membership->getOrgId());

            if (!$collaborator instanceof Collaborator) {
                continue;
            }

            $linked[] = [
                'orgId' => $membership->getOrgId(),
                'orgName' => $this->orgName($membership->getOrgId()),
                'collaboratorId' => (int) $collaborator->getId(),
                'email' => trim((string) $collaborator->getEmail()),
                'fullName' => trim((string) $collaborator->getFullName()),
                'role' => $membership->getRole(),
            ];
        }

        return $linked;
    }

    /**
     * Takes the account's collaborator in an org off the account.
     *
     * Refused when the org's collaborator membership is the only one the
     * account has. An account with no membership can't sign in, so the person
     * would lose the account along with the link.
     *
     * @throws RecordNotFoundException When the account holds no collaborator in the org.
     * @throws CollaboratorLinkRefusedException
     * @throws DatastoreErrorException
     */
    public function unlink(int $userId, int $orgId): void
    {
        $collaborator = $this->accounts->linkedCollaborator($userId, $orgId);

        if ($collaborator === null) {
            throw new RecordNotFoundException('Your account has no collaborator in that organization.');
        }

        $refusal = $this->unlinkRefusal($userId, $orgId);

        if ($refusal !== null) {
            throw new CollaboratorLinkRefusedException(\esc_html($refusal));
        }

        $endsMembership = $this->endsMembership($userId, $orgId);

        if (!$this->accounts->unlink($userId, $orgId)) {
            throw new RecordNotFoundException('Your account has no collaborator in that organization.');
        }

        // The account's tokens for that org were issued for the membership
        // that just ended. Keep them dead even if a later link brings one
        // back. A seat that stays keeps its sessions.
        if ($endsMembership) {
            $this->sessionFloors->raise($userId, $orgId);
        }

        // Every invite sent before the unlink stays dead. Only a new one can
        // link the collaborator again.
        $this->inviteFloors->raise($orgId, (int) $collaborator->getId());
    }

    /**
     * Whether {@see unlink()} would take the account's collaborator in the org
     * off the account. False when the account holds none there, or when it is
     * the account's only organization. My organizations reads this for "Leave",
     * so the button and the route share one rule.
     *
     * @throws DatastoreErrorException
     */
    public function canUnlink(int $userId, int $orgId): bool
    {
        return $this->accounts->linkedCollaborator($userId, $orgId) !== null && $this->unlinkRefusal($userId, $orgId) === null;
    }

    /**
     * The sentence that refuses an unlink, or null when nothing does.
     *
     * @throws DatastoreErrorException
     */
    protected function unlinkRefusal(int $userId, int $orgId): ?string
    {
        if (!$this->endsMembership($userId, $orgId) || count($this->activeMemberships($userId)) > 1) {
            return null;
        }

        return 'This is the only organization on your account, and an account with no organization can\'t sign in. '
            . 'Ask ' . $this->orgName($orgId) . ' to remove you instead.';
    }

    /**
     * Whether unlinking ends the account's collaborator membership in the org.
     * A seat held under another role stays.
     *
     * @throws DatastoreErrorException
     */
    protected function endsMembership(int $userId, int $orgId): bool
    {
        $here = array_values(array_filter(
            $this->activeMemberships($userId),
            fn (Membership $m): bool => $m->getOrgId() === $orgId
        ));

        return $here !== [] && $here[0]->getRole() === Roles::Collaborator;
    }

    /**
     * Whether an invite can no longer link anything: it was used, or the
     * collaborator was linked or unlinked after it was signed.
     *
     * @param array{orgId: int, collaborator: Collaborator, expiresAt: int, issuedAt: int} $invite
     * @throws DatastoreErrorException
     */
    protected function isRetired(array $invite, string $token): bool
    {
        return $this->spentTokens->isSpent(CollaboratorRegistrationTokens::SPENT_KIND, SingleUseTokens::keyFor($token))
            || $this->inviteFloors->refuses($invite['orgId'], (int) $invite['collaborator']->getId(), $invite['issuedAt']);
    }

    /**
     * Resolves an invite without leaving the tenant context pointed at the
     * inviting org. The token resolver points it there, which registration
     * needs and these routes don't: a session's own org must stay its org.
     *
     * @return array{orgId: int, collaborator: Collaborator, expiresAt: int, issuedAt: int}
     * @throws InvalidRegistrationTokenException
     * @throws DatastoreErrorException
     */
    protected function resolveInvite(string $token): array
    {
        try {
            $original = $this->tenant->getOrgId();
        } catch (\Throwable $e) {
            $original = null;
        }

        try {
            return $this->inviteTokens->resolve($token);
        } finally {
            if ($original !== null) {
                $this->tenant->setOrgId($original);
            } elseif (method_exists($this->tenant, 'clearOrgId')) {
                $this->tenant->clearOrgId();
            }
        }
    }

    /**
     * @return Membership[]
     * @throws DatastoreErrorException
     */
    protected function activeMemberships(int $userId): array
    {
        return array_values(array_filter(
            $this->memberships->getByUser($userId),
            fn (Membership $membership): bool => $membership->getStatus() === 'active'
        ));
    }

    protected function refusal(string $status, string $orgName): string
    {
        return match ($status) {
            CollaboratorLinkOutcome::HAS_OTHER_COLLABORATOR => 'Your account already has a collaborator at ' . $orgName
                . '. An account holds one collaborator per organization. Unlink the other one from your account first, '
                . 'or ask ' . $orgName . ' to merge the two records.',
            CollaboratorLinkOutcome::LINKED_TO_ANOTHER_ACCOUNT => 'This collaborator at ' . $orgName
                . ' is already linked to another Siren account. Sign in with that account, or ask ' . $orgName . ' for help.',
            CollaboratorLinkOutcome::TRASHED => 'The collaborator at ' . $orgName
                . ' was removed, so it cannot be linked. Ask ' . $orgName . ' to restore it.',
            CollaboratorLinkOutcome::INVITED => $orgName . ' invited you, and you have not accepted yet. '
                . 'Open the invitation email and accept it first.',
            default => 'Siren could not link the collaborator at ' . $orgName . '. Try again in a few minutes.',
        };
    }

    protected function orgName(int $orgId): string
    {
        try {
            $org = $this->orgs->find($orgId);

            return $org instanceof Org ? $org->getName() : 'the organization';
        } catch (RecordNotFoundException | DatastoreErrorException $e) {
            return 'the organization';
        }
    }
}
