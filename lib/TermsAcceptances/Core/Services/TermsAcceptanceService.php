<?php

namespace Siren\TermsAcceptances\Core\Services;

use DateTimeInterface;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\TermsAcceptances\Core\Datastores\TermsAcceptance\Interfaces\TermsAcceptanceDatastore;
use Siren\TermsAcceptances\Core\Enums\AcceptanceContext;
use Siren\TermsAcceptances\Core\Interfaces\TermsVersionProvider;
use Siren\TermsAcceptances\Core\Models\TermsAcceptance;

/**
 * Records that a person accepted Siren Cloud's legal pages.
 *
 * Each record holds the version accepted, the time, the person's user id and
 * the organization's id. A collaborator accepts the Privacy Policy only, so
 * their record has no Terms of Service version. Nothing about the request is
 * kept: no IP address and no browser details.
 *
 * The account the acceptance belongs to already exists when this runs, so a
 * failed write must not undo the sign-up or the invite. {@see self::recordQuietly()}
 * logs the failure with the ids only and lets the person continue.
 */
class TermsAcceptanceService
{
    public function __construct(
        protected TermsAcceptanceDatastore $acceptances,
        protected TermsVersionProvider $versions,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Records an acceptance of the current version, as of now.
     *
     * @param string $context One of {@see AcceptanceContext}.
     * @throws DatastoreErrorException
     */
    public function record(int $userId, int $orgId, string $context): TermsAcceptance
    {
        return $this->recordVersion($userId, $orgId, $context, $this->versions->getTermsVersion(), time());
    }

    /**
     * Records an acceptance of a version the person saw somewhere else, such
     * as the checkout where they bought a plan, at the time they accepted it.
     *
     * @param string $context One of {@see AcceptanceContext}.
     * @throws DatastoreErrorException
     */
    public function recordAccepted(int $userId, int $orgId, string $context, string $version, DateTimeInterface $acceptedAt): TermsAcceptance
    {
        return $this->recordVersion($userId, $orgId, $context, $version, $acceptedAt->getTimestamp());
    }

    /**
     * Records an acceptance of the current version, and logs a failure
     * instead of throwing it.
     *
     * @param string $context One of {@see AcceptanceContext}.
     * @return bool Whether the record was written.
     */
    public function recordQuietly(int $userId, int $orgId, string $context): bool
    {
        try {
            $this->record($userId, $orgId, $context);

            return true;
        } catch (\Throwable $e) {
            // Ids only. An address never goes in the log.
            $this->logger->error('Could not record the terms acceptance for user ' . $userId . ' in organization ' . $orgId . ' (' . $context . '): ' . $e->getMessage());

            return false;
        }
    }

    /**
     * Every acceptance recorded for an organization, oldest first.
     *
     * @return list<TermsAcceptance>
     * @throws DatastoreErrorException
     */
    public function forOrg(int $orgId): array
    {
        return $this->acceptances->getByOrg($orgId);
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function recordVersion(int $userId, int $orgId, string $context, string $version, int $acceptedAt): TermsAcceptance
    {
        if (!AcceptanceContext::isValid($context)) {
            throw new \InvalidArgumentException(\esc_html('Unknown terms acceptance context: ' . $context));
        }

        $created = $this->acceptances->create([
            'orgId' => $orgId,
            'userId' => $userId,
            'context' => $context,
            'termsVersion' => AcceptanceContext::includesTerms($context) ? $version : null,
            'privacyVersion' => $version,
            'acceptedAt' => $acceptedAt,
        ]);

        if (!$created instanceof TermsAcceptance) {
            throw new DatastoreErrorException('The terms acceptance was not saved.');
        }

        return $created;
    }
}
