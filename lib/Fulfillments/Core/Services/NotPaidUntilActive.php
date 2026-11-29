<?php

namespace Siren\Fulfillments\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Services\CollaboratorAvailabilityService;
use Siren\Collaborators\Core\Services\CollaboratorLabelService;
use Siren\Obligations\Core\Models\Obligation;

/**
 * Names the approved rewards a payout run leaves for people on their way in,
 * and for people turned away before they were ever active, and says why in
 * the words a manager reads.
 *
 * A person whose email isn't confirmed, who waits for review or who was
 * invited earns like anyone, and is paid once they are active
 * ({@see CollaboratorAvailabilityService::mayBePaidNow()}). Generation leaves
 * their approved rewards approved. A person turned away before they were
 * ever active is never paid what they hold, whether the cancel has reached
 * a reward yet or not, as for one entered by hand after the turn-away. The
 * routes that start or preview a payout run use this to tell the manager
 * who was left and why, so nothing is left out without a reason.
 *
 * @see \Siren\Fulfillments\Service\Services\FulfillmentGenerationService
 */
class NotPaidUntilActive
{
    public function __construct(
        protected CollaboratorAvailabilityService $availability,
        protected CollaboratorDatastore $collaborators,
        protected CollaboratorLabelService $labels
    ) {
    }

    /**
     * What a manager reads when a person on their way in was not paid.
     */
    public static function message(string $name): string
    {
        return "{$name} isn't active yet, so this wasn't paid. It will be once they're active.";
    }

    /**
     * What a manager reads when a person turned away before they were ever
     * active holds an approved reward.
     */
    public static function turnedAwayMessage(string $name): string
    {
        return "{$name} was turned away before they were ever active, so this won't be paid.";
    }

    /**
     * The people among these rewards' collaborators who aren't active yet,
     * one entry for each person and currency, with what they are owed.
     *
     * @param Obligation[] $obligations
     * @return list<array{collaboratorId: int, collaboratorName: string, currency: string, value: int, obligationIds: list<int>, message: string}>
     * @throws DatastoreErrorException
     */
    public function among(array $obligations): array
    {
        return $this->entries($obligations, CollaboratorAvailabilityService::NOT_PAID_NOT_YET_ACTIVE);
    }

    /**
     * The people among these rewards' collaborators who were turned away
     * before they were ever active, one entry for each person and currency,
     * with what they hold that won't be paid.
     *
     * @param Obligation[] $obligations
     * @return list<array{collaboratorId: int, collaboratorName: string, currency: string, value: int, obligationIds: list<int>, message: string}>
     * @throws DatastoreErrorException
     */
    public function turnedAwayAmong(array $obligations): array
    {
        return $this->entries($obligations, CollaboratorAvailabilityService::NOT_PAID_TURNED_AWAY);
    }

    /**
     * @param Obligation[] $obligations
     * @param CollaboratorAvailabilityService::NOT_PAID_* $why
     * @return list<array{collaboratorId: int, collaboratorName: string, currency: string, value: int, obligationIds: list<int>, message: string}>
     * @throws DatastoreErrorException
     */
    protected function entries(array $obligations, string $why): array
    {
        $notPaid = $this->availability->notPaidNow(array_map(static fn(Obligation $o): int => $o->getCollaboratorId(), $obligations));
        $held = [];

        foreach ($obligations as $obligation) {
            $collaboratorId = $obligation->getCollaboratorId();

            if (($notPaid[$collaboratorId] ?? null) !== $why) {
                continue;
            }

            $key = $collaboratorId . '|' . $obligation->getAwardType();
            $held[$key] ??= ['collaboratorId' => $collaboratorId, 'currency' => $obligation->getAwardType(), 'value' => 0, 'obligationIds' => []];
            $held[$key]['value'] += $obligation->getValue();
            $held[$key]['obligationIds'][] = $obligation->getId();
        }

        $names = [];
        $answer = [];

        foreach ($held as $entry) {
            $name = $names[$entry['collaboratorId']] ??= $this->name($entry['collaboratorId']);
            $answer[] = [
                'collaboratorId' => $entry['collaboratorId'],
                'collaboratorName' => $name,
                'currency' => $entry['currency'],
                'value' => $entry['value'],
                'obligationIds' => $entry['obligationIds'],
                'message' => $why === CollaboratorAvailabilityService::NOT_PAID_TURNED_AWAY ? self::turnedAwayMessage($name) : self::message($name),
            ];
        }

        return $answer;
    }

    /**
     * The collaborator's name as the screens show it.
     */
    public function name(int $collaboratorId): string
    {
        try {
            $collaborator = $this->collaborators->find($collaboratorId);
        } catch (RecordNotFoundException|DatastoreErrorException) {
            $collaborator = null;
        }

        return $this->labels->label($collaborator instanceof Collaborator ? $collaborator : null, $collaboratorId) ?? 'This collaborator';
    }
}
