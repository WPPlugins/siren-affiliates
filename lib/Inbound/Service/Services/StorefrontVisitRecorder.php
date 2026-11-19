<?php

namespace Siren\Inbound\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Core\Core\Interfaces\CurrentRequestStrategy;
use Siren\Events\Core\Factories\SiteVisitedFactory;
use Siren\Inbound\Core\Support\InternalRequest;

/**
 * Records a referral visit for a tracking code, the way a `site-visited`
 * event from the API is recorded.
 *
 * Used by the public storefront visit endpoint, when a shopper lands with an
 * affiliate link, and by the landing-page fallback, when a paid order arrives
 * with no other carrier and its landing URL names a collaborator. Either way
 * the visit is built from a tracking code and nothing else, so no caller can
 * name a collaborator by id or map a platform user to the opportunity.
 *
 * Which existing opportunity the visit adds to is decided by the visitor
 * opportunity locators, as for every visit. On the public endpoint the
 * platform guard leaves them only a signed visit token's opportunity.
 *
 * @see \Siren\Events\Core\Factories\SiteVisitedFactory
 * @see \Siren\Inbound\Core\Interfaces\StorefrontVisitGuard
 */
class StorefrontVisitRecorder
{
    /** The longest tracking code an alias can hold. */
    public const MAX_CODE_LENGTH = 191;

    protected const TRACKING_ALIAS = 'tracking';

    protected CollaboratorAliasesDatastore $aliases;
    protected SiteVisitedFactory $visits;
    protected CurrentRequestStrategy $requestStrategy;

    public function __construct(
        CollaboratorAliasesDatastore $aliases,
        SiteVisitedFactory           $visits,
        CurrentRequestStrategy       $requestStrategy
    ) {
        $this->aliases = $aliases;
        $this->visits = $visits;
        $this->requestStrategy = $requestStrategy;
    }

    /**
     * Whether a value could be a tracking code worth a lookup.
     *
     * @param mixed $code
     * @return bool
     */
    public function isPlausibleCode($code): bool
    {
        return is_string($code) && trim($code) !== '' && strlen(trim($code)) <= self::MAX_CODE_LENGTH;
    }

    /**
     * The collaborator a visit with this code would credit, without recording anything.
     *
     * @param string $code The tracking code from the referral link.
     * @return int|null The collaborator id, or null when the code names no active collaborator.
     * @throws DatastoreErrorException When the code could not be looked up.
     */
    public function creditableCollaborator(string $code): ?int
    {
        $collaboratorId = $this->collaboratorFor($code);

        if ($collaboratorId === null) {
            return null;
        }

        $refusal = $this->visits->refusal(new InternalRequest(['collaboratorId' => $collaboratorId, 'userId' => null]));

        return $refusal === null ? $collaboratorId : null;
    }

    /**
     * Records a visit for the collaborator who owns a tracking code. The
     * visit's request carries the code as `linkKey`.
     *
     * @param string $code The tracking code from the referral link.
     * @return int|null The opportunity the visit was recorded on, or null when the code names no active collaborator.
     * @throws DatastoreErrorException When the visit could not be saved.
     */
    public function record(string $code): ?int
    {
        $collaboratorId = $this->collaboratorFor($code);

        if ($collaboratorId === null) {
            return null;
        }

        // The code resolved to this collaborator's own tracking alias, so it
        // travels with the visit as its link key. Attribution reads only the
        // collaborator id. Siren Cloud keeps the key beside the engagement.
        $request = new InternalRequest(['collaboratorId' => $collaboratorId, 'userId' => null, 'linkKey' => trim($code)]);

        // The engagement trigger finds the collaborator on the current request.
        $this->requestStrategy->setCurrentRequest($request);

        $outcome = $this->visits->ingest($request);
        $opportunityId = $outcome['opportunityId'] ?? null;

        if (!is_int($opportunityId) || ($outcome['status'] ?? null) === SiteVisitedFactory::STATUS_NOT_ATTRIBUTED) {
            return null;
        }

        return $opportunityId;
    }

    /**
     * @param string $code The tracking code.
     * @return int|null The id of the collaborator who owns it, or null.
     * @throws DatastoreErrorException When the code could not be looked up.
     */
    protected function collaboratorFor(string $code): ?int
    {
        $code = trim($code);

        if (!$this->isPlausibleCode($code)) {
            return null;
        }

        try {
            return $this->aliases->getAliasByCode($code, self::TRACKING_ALIAS)->getCollaboratorId();
        } catch (RecordNotFoundException $e) {
            return null;
        }
    }
}
