<?php

namespace Siren\Notes\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Asks what else is known about the collaborators on a record chain.
 *
 * Notes ship in every edition and distributors do not, so the chain asks and
 * an edition that ships distributors answers. With no one to answer, the
 * cards name only the collaborator.
 */
final class RecordChainCollaboratorsRead implements Event
{
    /** @var \ArrayObject<int, array{id: int, name: string}> By collaborator id. */
    private readonly \ArrayObject $distributors;

    /**
     * @param list<int> $collaboratorIds
     */
    public function __construct(private readonly array $collaboratorIds)
    {
        /** @var \ArrayObject<int, array{id: int, name: string}> $distributors */
        $distributors = new \ArrayObject();
        $this->distributors = $distributors;
    }

    /**
     * @return list<int>
     */
    public function collaboratorIds(): array
    {
        return $this->collaboratorIds;
    }

    /**
     * Names the distributor a collaborator works through.
     */
    public function name(int $collaboratorId, int $distributorId, string $distributorName): void
    {
        $this->distributors[$collaboratorId] = ['id' => $distributorId, 'name' => $distributorName];
    }

    /**
     * @return array<int, array{id: int, name: string}> By collaborator id.
     */
    public function distributors(): array
    {
        return $this->distributors->getArrayCopy();
    }

    public static function getId(): string
    {
        return 'record_chain_collaborators_read';
    }
}
