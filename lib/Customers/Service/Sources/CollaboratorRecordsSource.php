<?php

namespace Siren\Customers\Service\Sources;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Events\CollaboratorDeleted;
use Siren\Collaborators\Core\Events\CollaboratorDeleting;
use Siren\Collaborators\Core\Exceptions\CollaboratorDeletionRefusedException;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Services\CollaboratorDeletionGuard;
use Siren\Customers\Core\Interfaces\CustomerDataSource;
use Siren\Customers\Core\Models\CustomerDataItem;
use Siren\Customers\Core\Models\CustomerDataSubject;
use Siren\Customers\Core\Models\CustomerErasureOutcome;

/**
 * The collaborator record of the person a request names by exact email.
 *
 * A person who earns through the program is a collaborator, and what Siren
 * keeps about them is their name, nickname and email, their tracking and
 * coupon codes, the payout account they gave, the stores that sent their
 * address, their application answers and the account they sign in with.
 *
 * Erasure removes all of it the way a permanent delete does, and keeps the
 * collaborator's row so their payouts, earnings and credit stay on record.
 * The row is renamed "Deleted collaborator #N" and holds no address, so it
 * shows nothing about who the person was. It stays deleted, so it earns
 * nothing more. Erasing twice changes nothing, because the address is gone
 * after the first time.
 *
 * It refuses, and removes nothing, while a payout to the collaborator is
 * unpaid, processing or failed. The merchant pays or cancels those payouts
 * first and the request is sent again.
 */
class CollaboratorRecordsSource implements CustomerDataSource
{
    public const GROUP_ID = 'siren-collaborator-record';

    public function __construct(
        protected CollaboratorDatastore $collaborators,
        protected EventStrategy $events
    ) {
    }

    public static function getId(): string
    {
        return 'collaborator-record';
    }

    /**
     * @throws DatastoreErrorException
     */
    public function export(CustomerDataSubject $subject): array
    {
        $collaborator = $this->collaboratorOf($subject);

        if ($collaborator === null) {
            return [];
        }

        return [
            new CustomerDataItem(
                self::GROUP_ID,
                'Referral program: collaborator record',
                'collaborator-' . $collaborator->getId(),
                [
                    'Name' => $collaborator->getFullName() ?? '',
                    'Nickname' => $collaborator->getNickname() ?? '',
                    'Email address' => $collaborator->getEmail() ?? '',
                    'Status' => $collaborator->getStatus() ?? '',
                    'Joined' => $collaborator->getCreatedDate()->format('Y-m-d H:i:s'),
                ]
            ),
        ];
    }

    public function erase(CustomerDataSubject $subject): CustomerErasureOutcome
    {
        try {
            $collaborator = $this->collaboratorOf($subject);

            if ($collaborator === null) {
                return CustomerErasureOutcome::nothing();
            }

            $id = $collaborator->getId();
            $name = 'Deleted collaborator #' . $id;

            // A collaborator who is still owed money keeps the payout account
            // that money goes to, so nothing is removed until it is settled.
            (new CollaboratorDeletionGuard($this->events))->assertCanDelete($id);

            // Everything kept about the person outside their row goes first,
            // while the links that lead to it still exist.
            $this->events->broadcast(new CollaboratorDeleting($id));

            $this->collaborators->update($id, [
                'status' => 'deleted',
                'fullName' => $name,
                'nickname' => $name,
                'email' => 'deleted-collaborator-' . $id . '@erased.invalid',
            ]);

            $this->events->broadcast(new CollaboratorDeleted($id));
        } catch (CollaboratorDeletionRefusedException $e) {
            // Nothing was changed. The message says what to settle first, and it names no one.
            return CustomerErasureOutcome::failure($e->getMessage());
        } catch (\Throwable $e) {
            // A listener that fails throws, and the source reports it so the request can be sent again.
            return CustomerErasureOutcome::failure('Siren could not erase this person\'s collaborator record. Send the request again to finish it.');
        }

        return new CustomerErasureOutcome(1, 1, ['The collaborator\'s payouts, earnings and credit stay on record for the merchant\'s accounting, under the name "Deleted collaborator #' . $id . '".']);
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function collaboratorOf(CustomerDataSubject $subject): ?Collaborator
    {
        $email = $subject->getEmail();

        if ($email === null) {
            return null;
        }

        try {
            return $this->collaborators->getByEmail($email);
        } catch (RecordNotFoundException $e) {
            return null;
        }
    }
}
