<?php

namespace Siren\Programs\Service\Services;

use DateTimeInterface;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Engagements\Core\Services\EngagementExpiryService;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Utilities\Core\Services\UpgradeFindings;

/**
 * Gives every program whose engagement expiry existed before enforcement
 * one expiry window before it ends any engagement, and keeps each program
 * for a notice that says when it starts.
 *
 * Before 3.6.256 an expiry was saved but never enforced, and 3.6.256 began
 * ending every engagement past it at the customer's next purchase. A store
 * that updates gets one window of notice for those expiries. An expiry saved
 * after this runs gets none, as 3.6.256 intended.
 *
 * @see EngagementExpiryService::getExpiredEngagements() for where the window applies.
 */
class ExpiryGrace
{
    /** The notice the programs belong to. */
    public const NOTICE = 'expiry-grace';

    public function __construct(
        protected ProgramDatastore $programs,
        protected EngagementExpiryService $expiry,
        protected UpgradeFindings $findings
    ) {
    }

    /**
     * @param DateTimeInterface $from When enforcement begins for the store.
     * @param DateTimeInterface|null $createdBefore Only programs created before this, or every program.
     * @return int How many programs got a window.
     * @throws DatastoreErrorException
     */
    public function start(DateTimeInterface $from, ?DateTimeInterface $createdBefore = null): int
    {
        try {
            /** @var Program[] $programs */
            $programs = $this->programs->andWhere([]);
        } catch (RecordNotFoundException $e) {
            return 0;
        }

        $started = 0;

        foreach ($programs as $program) {
            if ($createdBefore !== null && $program->getCreatedDate() >= $createdBefore) {
                continue;
            }

            $until = $this->expiry->startGrace($program->getId(), $from);

            if ($until !== null) {
                $this->findings->record(self::NOTICE, (string) $program->getId(), ['programId' => $program->getId(), 'until' => $until]);
                $started++;
            }
        }

        return $started;
    }
}
