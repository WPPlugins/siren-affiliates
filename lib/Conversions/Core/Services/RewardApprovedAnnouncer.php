<?php

namespace Siren\Conversions\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Events\RewardApproved;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Obligations\Core\Interfaces\ObligationProperties;
use Siren\Utilities\Core\Interfaces\MomentLedger;

/**
 * Announces the conversions one approval action approved, as one
 * {@see RewardApproved} per collaborator.
 *
 * The collaborator comes from each conversion's engagement. Each conversion
 * is announced once ever: its moment, `reward-approved:{conversion}:{collaborator}`,
 * is recorded the first time, so approving it again after it was moved back
 * to pending announces nothing.
 *
 * Each announcement names the property the rewards belong to, when the
 * platform's rewards carry one ({@see ObligationProperties}).
 */
class RewardApprovedAnnouncer
{
    public function __construct(
        protected EngagementDatastore $engagements,
        protected MomentLedger $moments,
        protected EventStrategy $events,
        protected LoggerStrategy $logger,
        protected ObligationProperties $properties
    ) {
    }

    /**
     * @param Conversion[] $approved The conversions the action approved, as they stand after the change.
     */
    public function announce(array $approved): void
    {
        if ($approved === []) {
            return;
        }

        try {
            /** @var Engagement[] $engagements */
            $engagements = $this->engagements->findMultiple(array_values(array_unique(array_map(
                static fn(Conversion $conversion): int => $conversion->getEngagementId(),
                $approved
            ))));
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, 'The approved rewards could not be announced.');

            return;
        }

        $byId = [];
        foreach ($engagements as $engagement) {
            $byId[$engagement->getId()] = $engagement;
        }

        /** @var array<int, array{conversions: list<Conversion>, programIds: array<int, int>}> $byCollaborator */
        $byCollaborator = [];

        foreach ($approved as $conversion) {
            $engagement = $byId[$conversion->getEngagementId()] ?? null;

            if (!$engagement instanceof Engagement) {
                continue;
            }

            $collaboratorId = $engagement->getCollaboratorId();

            if (!$this->moments->first(self::key($conversion, $collaboratorId))) {
                continue;
            }

            $byCollaborator[$collaboratorId]['conversions'][] = $conversion;
            $byCollaborator[$collaboratorId]['programIds'][$engagement->getProgramId()] = $engagement->getProgramId();
        }

        foreach ($byCollaborator as $collaboratorId => $rewards) {
            $this->events->broadcast(new RewardApproved(
                $collaboratorId,
                $rewards['conversions'],
                array_values($rewards['programIds']),
                $this->propertyOf(array_map(static fn(Conversion $conversion): int => (int) $conversion->getObligationId(), $rewards['conversions']))
            ));
        }
    }

    /**
     * The property the rewards belong to. A property that cannot be read
     * leaves the rewards with none, and never stops the announcement.
     *
     * @param int[] $obligationIds
     */
    protected function propertyOf(array $obligationIds): ?int
    {
        try {
            return $this->properties->sharedBy($obligationIds);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, 'The property of the approved rewards could not be read.');

            return null;
        }
    }

    /**
     * The moment's key: the conversion and the collaborator it rewards.
     */
    public static function key(Conversion $conversion, int $collaboratorId): string
    {
        return 'reward-approved:' . $conversion->getId() . ':' . $collaboratorId;
    }
}
