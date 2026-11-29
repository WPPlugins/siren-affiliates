<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Asks which of some places of one kind a collaborator is still in by some
 * other path, after their own row at each was deleted. A collaborator group
 * bound to a distributor is one such path.
 *
 * The domain that owns the kind answers for it, as with
 * {@see CollaboratorMembershipsNaming}, so the collaborators code names
 * nothing in that domain. A build without the domain answers nothing, and
 * every place counts as left.
 *
 * A listener that cannot read throws, and the asker lets the error through.
 *
 * @see \Siren\Collaborators\Core\Services\CollaboratorLeaves Asks it for distributors.
 * @see \Siren\Distributions\Service\Listeners\AnswerDistributorsStillGiven Answers it for distributors.
 */
final class PlacesStillGivenRequested implements Event
{
    /** @var \ArrayObject<int, true> */
    private readonly \ArrayObject $given;

    /**
     * @param string $placeType One of the MembershipPlace types.
     * @param list<int> $placeIds The places the collaborator's own rows were deleted from.
     */
    public function __construct(
        public readonly int $collaboratorId,
        public readonly string $placeType,
        public readonly array $placeIds
    ) {
        /** @var \ArrayObject<int, true> $given */
        $given = new \ArrayObject();
        $this->given = $given;
    }

    /**
     * Marks places the collaborator is still in. A place that was not asked
     * about is ignored.
     */
    public function stillGiven(int ...$placeIds): void
    {
        foreach ($placeIds as $placeId) {
            $this->given[$placeId] = true;
        }
    }

    /**
     * @return list<int> The asked places marked as still given, in the order they were asked.
     */
    public function getStillGiven(): array
    {
        return array_values(array_filter($this->placeIds, fn(int $placeId): bool => isset($this->given[$placeId])));
    }

    public static function getId(): string
    {
        return 'places_still_given_requested';
    }
}
