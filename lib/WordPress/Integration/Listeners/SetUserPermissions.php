<?php

namespace Siren\WordPress\Integration\Listeners;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Models\Action;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Adapters\ActionToCapabilityAdapter;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Roles\Enums\Platforms;
use Siren\Roles\Enums\Roles;
use Siren\Roles\Grants\RoleGrants;
use Siren\Roles\Grants\WordPressCapabilities;
use WP_User;

/**
 * Writes the Siren capabilities the signed-in user's roles grant, and takes
 * away the ones they no longer grant.
 *
 * Each role's grants come from the per-role grant table
 * ({@see RoleGrants}), the one Siren Cloud answers its action checks from, so
 * both platforms give a role the same list. A user who holds several roles
 * gets every one's grants. WordPress keeps capabilities in user meta, so a
 * capability a role stopped granting, or one a user kept from a role they no
 * longer hold, would outlive the grant without the removal here.
 *
 * A collaborator whose collaborator record isn't active keeps the reads and
 * loses the writes, as on Siren Cloud. That is the server side of the
 * portal's "account has been deactivated" screen.
 */
class SetUserPermissions implements CanHandle
{
    /** The prefix every Siren action capability starts with. */
    public const CAPABILITY_PREFIX = WordPressCapabilities::PREFIX;

    protected ActionToCapabilityAdapter $actionToCapabilityAdapter;

    protected ?CollaboratorDatastore $collaborators;

    /**
     * @param CollaboratorDatastore|null $collaborators Reads the status of the
     *        collaborator a user maps to. Without it a collaborator may only read.
     */
    public function __construct(ActionToCapabilityAdapter $actionToCapabilityAdapter, ?CollaboratorDatastore $collaborators = null)
    {
        $this->actionToCapabilityAdapter = $actionToCapabilityAdapter;
        $this->collaborators = $collaborators;
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        $user = wp_get_current_user();
        $caps = $this->grantedCapabilities($user);

        // This listener fires on every request that touches current_user_can()
        // early in plugins_loaded (EDD does this on bootstrap, so it hits every
        // admin page). WP_User::add_cap() and remove_cap() write user_meta on
        // every call, both wp_capabilities and wp_user_level, and invalidate
        // the user-meta cache, so looping them over ~60+ Siren capabilities
        // produced ~130 SELECT umeta_id queries per page load on customer
        // sites, adding ~1.5s of latency per request.
        //
        // Skip entirely when the user already holds exactly the granted Siren
        // capabilities (the steady state on any user who's loaded a page
        // before). Otherwise add the missing ones and drop the stale ones in a
        // single user_meta write.
        $missing = array_values(array_filter(
            array_keys($caps),
            fn(string $cap) => empty($user->caps[$cap])
        ));

        $stale = array_values(array_filter(
            array_keys($user->caps),
            fn($cap) => is_string($cap) && str_starts_with($cap, self::CAPABILITY_PREFIX) && !isset($caps[$cap])
        ));

        if (empty($missing) && empty($stale)) {
            return;
        }

        foreach ($missing as $cap) {
            $user->caps[$cap] = true;
        }

        foreach ($stale as $cap) {
            unset($user->caps[$cap]);
        }

        update_user_meta($user->ID, $user->cap_key, $user->caps);
        $user->get_role_caps();
        $user->update_user_level_from_caps();
    }

    /**
     * Every Siren capability the user's roles grant, as keys.
     *
     * @return array<string, true>
     */
    protected function grantedCapabilities(WP_User $user): array
    {
        $caps = [];

        foreach (RoleGrants::wordPressRoles() as $role => $wordPressRole) {
            if (!$user->has_cap($wordPressRole)) {
                continue;
            }

            // A collaborator a program pays only in points holds no collaborator
            // capability, as on a standalone store, where they hold no role.
            if ($role === Roles::Collaborator && $this->collaboratorIsPaidOnlyInPoints((int) $user->ID)) {
                continue;
            }

            $readOnly = RoleGrants::writesNeedActiveCollaborator($role) && !$this->collaboratorIsActive((int) $user->ID);

            foreach (RoleGrants::pairs($role, Platforms::WordPress) as [$action, $target]) {
                if ($readOnly && $action !== ActionTypes::Read) {
                    continue;
                }

                $caps[$this->actionToCapabilityAdapter->getCapability(new Action($action, $target))] = true;
            }
        }

        return $caps;
    }

    /**
     * Whether the collaborator the user maps to is active. Fails closed: no
     * datastore, no collaborator, or a failed lookup all answer no.
     */
    protected function collaboratorIsActive(int $userId): bool
    {
        if ($this->collaborators === null || $userId <= 0) {
            return false;
        }

        try {
            $collaborator = $this->collaborators->getCollaboratorFromUserId($userId);
        } catch (RecordNotFoundException | DatastoreErrorException $e) {
            return false;
        }

        return $collaborator instanceof Collaborator && $collaborator->getStatus() === 'active';
    }

    /**
     * Whether Siren Cloud says no program pays the user's collaborator money.
     * An answer that doesn't say, or no collaborator, answers no.
     */
    protected function collaboratorIsPaidOnlyInPoints(int $userId): bool
    {
        if ($this->collaborators === null || $userId <= 0) {
            return false;
        }

        try {
            $collaborator = $this->collaborators->getCollaboratorFromUserId($userId);
        } catch (RecordNotFoundException | DatastoreErrorException $e) {
            return false;
        }

        return $collaborator instanceof Collaborator && $collaborator->paysMoney() === false;
    }
}
