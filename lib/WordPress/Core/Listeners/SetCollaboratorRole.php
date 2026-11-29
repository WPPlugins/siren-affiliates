<?php

namespace Siren\WordPress\Core\Listeners;

use Siren\Vendor\PHPNomad\Auth\Events\UserPermissionsInitialized;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Roles\Enums\Roles;
use Siren\WordPress\Core\Interfaces\CollaboratorRolePolicy;
use Siren\WordPress\Core\Interfaces\RoleRefusalLastsUntilMoney;
use WP_User;

/**
 * Gives a WordPress account mapped to a collaborator the collaborator role,
 * on every permission check, which WordPress then keeps.
 *
 * Packet S15-P4 adds the policy: an account that already holds the role is
 * left as it is, with no question asked, and otherwise the role is added
 * only when {@see CollaboratorRolePolicy::mayHoldRole()} says yes for the
 * mapped collaborator. A role the account already holds is never taken
 * away here. The policy is every collaborator on Lite and Essentials, and
 * only paid collaborators on Plus and Pro
 * (docs/architecture/enrollers-buyers.md, rule 6).
 *
 * A "no" is kept on the account, in the user meta
 * {@see self::ROLE_REFUSED_META}, which WordPress reads with the account's
 * roles, so a points-only buyer's later page loads ask the policy nothing
 * and run none of the money reader's statements. It stands until the
 * person starts earning money: then
 * {@see \Siren\WordPress\Integration\Buyers\Listeners\GrantRoleWhenEarningMoney}
 * gives the role and clears it. Only a policy that is a
 * {@see RoleRefusalLastsUntilMoney}, Plus's, has its "no" kept or read. A
 * policy that can't tell (null) keeps nothing, so the next permission check
 * asks again.
 *
 * @extends CanHandle<UserPermissionsInitialized>
 */
class SetCollaboratorRole implements CanHandle
{
    /** The user meta that keeps the policy's "no" until the person starts earning money. */
    public const ROLE_REFUSED_META = 'siren_collaborator_role_refused';

    protected MappingDatastore $mappings;
    protected LoggerStrategy $logger;

    protected CollaboratorRolePolicy $policy;

    public function __construct(MappingDatastore $datastore, LoggerStrategy $loggerStrategy, CollaboratorRolePolicy $policy)
    {
        $this->logger = $loggerStrategy;
        $this->mappings = $datastore;
        $this->policy = $policy;
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof UserPermissionsInitialized) {
            return;
        }

        $user = $event->getUser()->getId();

        try {
            // This throws an exception if not found.
            $collaboratorId = $this->mappings->getByExternalId($user, 'user', 'collaborator')->getLocalId();
            $account = new WP_User($event->getUser()->getId());
            $accountId = $account->ID;
            $role = 'siren_' . Roles::Collaborator;

            // A role the account holds is kept, and its record is not asked about.
            if (in_array($role, $account->roles, true)) {
                return;
            }

            // A "no" kept from an earlier check stands until the money flip.
            $keeps = $this->policy instanceof RoleRefusalLastsUntilMoney;

            if ($keeps && (string) get_user_meta($accountId, self::ROLE_REFUSED_META, true) !== '') {
                return;
            }

            $may = $this->policy->mayHoldRole($collaboratorId);

            if ($may === true) {
                $account->add_role($role);
            } elseif ($may === false && $keeps) {
                update_user_meta($accountId, self::ROLE_REFUSED_META, '1');
            }
        } catch (RecordNotFoundException $e) {
            // Ignore.
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}