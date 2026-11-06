<?php

namespace Siren\Organizations\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastore;
use Siren\Organizations\Core\Events\OrgSlugChanged;
use Siren\Organizations\Core\Events\OrgUpdated;
use Siren\Organizations\Core\Exceptions\InvalidOrgSlugException;
use Siren\Organizations\Core\Exceptions\OrgSlugTakenException;
use Siren\Organizations\Core\Models\Org;

/**
 * Gives an organization a new slug.
 *
 * A slug is only an address in a public link: `/apply/{slug}/{form}` and
 * `?org={slug}` on the sign-in screen. Nothing inside Siren identifies an org
 * by it. Sessions, API keys, connected sites, memberships and every stored
 * record point at the org's id, so a change breaks no running session and no
 * key. It does break every link already shared, and Siren keeps no redirect.
 * The old slug is free at once, and any other org may take it.
 *
 * Slugs are unique across all orgs, so a taken slug is reported as taken. That
 * is all a check reveals about another org.
 *
 * A change to the slug the org already has writes nothing and announces
 * nothing.
 */
class OrgSlugChanger
{
    public const MIN_LENGTH = 3;
    public const MAX_LENGTH = 63;

    /** What a slug looks like: lowercase words joined by hyphens. */
    public const PATTERN = '/^[a-z0-9]+(-[a-z0-9]+)*$/';

    /**
     * Slugs nobody may choose, because they read as the app's own addresses or
     * as official names.
     */
    public const RESERVED = [
        'about', 'account', 'accounts', 'admin', 'administrator', 'api', 'app', 'apply', 'assets', 'auth',
        'billing', 'blog', 'cdn', 'checkout', 'collaborators', 'connect', 'dashboard', 'dev', 'docs', 'edit',
        'email', 'embed', 'forms', 'help', 'home', 'invite', 'legal', 'login', 'logout', 'mail', 'members',
        'new', 'null', 'oauth', 'org', 'orgs', 'password', 'portal', 'pricing', 'privacy', 'programs',
        'provisioning', 'register', 'root', 'settings', 'signin', 'signup', 'siren', 'static', 'status',
        'support', 'system', 'terms', 'test', 'undefined', 'verify', 'webhooks', 'www',
    ];

    public function __construct(
        protected OrgDatastore $orgs,
        protected EventStrategy $events,
    ) {
    }

    /**
     * Why a slug can't be used, or null when its shape is fine. Whether
     * another org holds it is {@see self::isTaken()}.
     */
    public static function problem(mixed $slug): ?string
    {
        if (!is_string($slug) || $slug === '') {
            return 'Enter a slug for the organization.';
        }

        if (strlen($slug) < self::MIN_LENGTH || strlen($slug) > self::MAX_LENGTH) {
            return sprintf('The slug must be %d to %d characters.', self::MIN_LENGTH, self::MAX_LENGTH);
        }

        if (!preg_match(self::PATTERN, $slug)) {
            return 'The slug must be lowercase letters and numbers, joined by single hyphens.';
        }

        if (in_array($slug, self::RESERVED, true)) {
            return 'That slug is reserved. Choose another.';
        }

        return null;
    }

    /**
     * Whether an org other than this one holds the slug.
     *
     * @throws DatastoreErrorException
     */
    public function isTaken(string $slug, int $exceptOrgId): bool
    {
        try {
            return $this->orgs->getBySlug($slug)->getId() !== $exceptOrgId;
        } catch (RecordNotFoundException $e) {
            return false;
        }
    }

    /**
     * Checks a slug the way a change would, without changing anything.
     *
     * @throws InvalidOrgSlugException When the slug's shape is refused.
     * @throws OrgSlugTakenException When another org holds it.
     * @throws DatastoreErrorException
     */
    public function assertAvailable(mixed $slug, int $orgId): string
    {
        $problem = self::problem($slug);

        if ($problem !== null) {
            throw new InvalidOrgSlugException(\esc_html($problem));
        }

        if ($this->isTaken($slug, $orgId)) {
            throw new OrgSlugTakenException('That slug is already taken. Choose another.');
        }

        return $slug;
    }

    /**
     * Changes the slug and announces it.
     *
     * @param int $orgId The org to change.
     * @param mixed $slug The new slug, as the request sent it.
     * @param mixed $confirmSlug The org's current slug, typed by the admin to confirm.
     * @param int $actingUserId Who changed it. Zero when no person did.
     * @throws InvalidOrgSlugException When the slug or the confirmation is refused.
     * @throws OrgSlugTakenException When another org holds the slug, now or after the check.
     * @throws RecordNotFoundException When the org does not exist.
     * @throws DatastoreErrorException
     */
    public function change(int $orgId, mixed $slug, mixed $confirmSlug, int $actingUserId): Org
    {
        $before = $this->find($orgId);

        if ($slug === $before->getSlug()) {
            return $before;
        }

        if ($confirmSlug !== $before->getSlug()) {
            throw new InvalidOrgSlugException('Type the current slug to confirm the change.');
        }

        $slug = $this->assertAvailable($slug, $orgId);

        try {
            $this->orgs->update($orgId, ['slug' => $slug]);
        } catch (DuplicateEntryException $e) {
            // Another org took it between the check and the write.
            throw new OrgSlugTakenException('That slug is already taken. Choose another.');
        } catch (DatastoreErrorException $e) {
            // A lost race can also fail as a plain query error. Ask again.
            if ($this->isTaken($slug, $orgId)) {
                throw new OrgSlugTakenException('That slug is already taken. Choose another.');
            }

            throw $e;
        }

        $after = $this->find($orgId);

        $this->events->broadcast(new OrgSlugChanged($after, $before->getSlug(), $actingUserId));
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

        if (!$org instanceof Org) {
            throw new DatastoreErrorException('The org record has an unexpected shape.');
        }

        return $org;
    }
}
