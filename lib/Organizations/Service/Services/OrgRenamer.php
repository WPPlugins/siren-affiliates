<?php

namespace Siren\Organizations\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastore;
use Siren\Organizations\Core\Events\OrgRenamed;
use Siren\Organizations\Core\Events\OrgUpdated;
use Siren\Organizations\Core\Exceptions\InvalidOrgNameException;
use Siren\Organizations\Core\Models\Org;

/**
 * Gives an organization a new name.
 *
 * The name is what people see: the org switcher, the sign-in screen, public
 * application pages, and the `{org.name}` merge tag and sender name in every
 * email. Each of those reads the org record when it renders, and the update
 * clears the cached copy of that record, so the new name shows on the next
 * read without anyone signing in again.
 *
 * The slug is left alone. A rename does not touch the public application
 * links or the `?org=` sign-in link built from it. Changing the slug is its
 * own act, with its own warning: {@see OrgSlugChanger}.
 *
 * A rename to the name the org already has writes nothing and announces
 * nothing, so saving the form twice leaves one note.
 */
class OrgRenamer
{
    /** The longest name an admin may give, in characters. */
    public const MAX_LENGTH = 100;

    public function __construct(
        protected OrgDatastore $orgs,
        protected EventStrategy $events,
    ) {
    }

    /**
     * The name as it would be saved: trimmed, and checked.
     *
     * @throws InvalidOrgNameException When the name can't be used. The message says why.
     */
    public function normalize(mixed $name): string
    {
        if ($name === null) {
            throw new InvalidOrgNameException('Enter a name for the organization.');
        }

        if (!is_string($name)) {
            throw new InvalidOrgNameException('The organization name must be text.');
        }

        $trimmed = trim($name);

        // A line break or other control character inside the name would reach
        // the sender name of every email. A name that isn't valid UTF-8 makes
        // the pattern fail, and is refused the same way.
        if (preg_match('/[\x{0000}-\x{001F}\x{007F}]/u', $trimmed) !== 0) {
            throw new InvalidOrgNameException('The organization name can only hold one line of ordinary text.');
        }

        if ($trimmed === '') {
            throw new InvalidOrgNameException('Enter a name for the organization.');
        }

        if (mb_strlen($trimmed) > self::MAX_LENGTH) {
            throw new InvalidOrgNameException(\esc_html(sprintf('The organization name can be up to %d characters.', self::MAX_LENGTH)));
        }

        return $trimmed;
    }

    /**
     * Renames the org and announces it.
     *
     * @param int $orgId The org to rename.
     * @param mixed $name The new name, as the request sent it.
     * @param int $actingUserId Who renamed it. Zero when no person did.
     * @return Org The org as it reads after the rename.
     * @throws InvalidOrgNameException When the name can't be used.
     * @throws RecordNotFoundException When the org does not exist.
     * @throws DatastoreErrorException When the org can't be read or written.
     */
    public function rename(int $orgId, mixed $name, int $actingUserId): Org
    {
        $newName = $this->normalize($name);
        $before = $this->find($orgId);
        $previousName = $before->getName();

        if ($previousName === $newName) {
            return $before;
        }

        $this->orgs->update($orgId, ['name' => $newName]);
        $after = $this->find($orgId);

        $this->events->broadcast(new OrgRenamed($after, $previousName, $actingUserId));
        $this->events->broadcast(new OrgUpdated($after));

        return $after;
    }

    /**
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    protected function find(int $orgId): Org
    {
        $org = $this->orgs->find($orgId);

        // The datastore contract types the found model as the base DataModel.
        // Anything other than an Org is a datastore failure.
        if (!$org instanceof Org) {
            throw new DatastoreErrorException('The org record has an unexpected shape.');
        }

        return $org;
    }
}
