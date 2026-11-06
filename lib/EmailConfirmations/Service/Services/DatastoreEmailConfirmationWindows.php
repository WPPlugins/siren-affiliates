<?php

namespace Siren\EmailConfirmations\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\EmailConfirmations\Core\Datastores\ConfirmationWindow\Interfaces\ConfirmationWindowDatastore;
use Siren\EmailConfirmations\Core\Models\ConfirmationWindow;
use Siren\Configs\Core\Enums\FeatureFlag;
use Siren\Configs\Core\Interfaces\FeatureFlags;
use Siren\Users\Core\Interfaces\EmailConfirmationWindows;

/**
 * Confirmation windows kept in the database.
 *
 * A window opens only for an organization with the onboarding wizard flag
 * on. Everyone else confirms before their first session, as before. The
 * flag is read for the org in the tenant context, which signup points at the
 * new org before it registers the founder. A new org has the flags the
 * platform turns on for new orgs by then.
 * {@see \Siren\FeatureFlagDefaults\Core\Services\NewOrgFeatureFlags}
 */
class DatastoreEmailConfirmationWindows implements EmailConfirmationWindows
{
    public function __construct(
        protected ConfirmationWindowDatastore $windows,
        protected FeatureFlags $flags
    ) {
    }

    /** @inheritDoc */
    public function open(int $userId, int $orgId, ?string $createdLoginId = null): ?ConfirmationWindow
    {
        if (!$this->flags->isOn(FeatureFlag::ONBOARDING_WIZARD)) {
            return null;
        }

        $existing = $this->windows->findForUser($userId);
        if ($existing !== null) {
            return $existing;
        }

        try {
            $created = $this->windows->create([
                'userId' => $userId,
                'orgId' => $orgId,
                'openedAt' => time(),
                'warnedAt' => null,
                'createdLoginId' => $createdLoginId,
            ]);
        } catch (DuplicateEntryException $e) {
            // Opened by a concurrent request for the same founder.
            return $this->windows->findForUser($userId);
        }

        return $created instanceof ConfirmationWindow ? $created : $this->windows->findForUser($userId);
    }

    /** @inheritDoc */
    public function find(int $userId): ?ConfirmationWindow
    {
        return $this->windows->findForUser($userId);
    }

    /** @inheritDoc */
    public function close(int $userId): void
    {
        $window = $this->windows->findForUser($userId);

        if ($window === null) {
            return;
        }

        try {
            $this->windows->delete($window->getId());
        } catch (RecordNotFoundException $e) {
            // Closed by a concurrent request.
        }
    }
}
