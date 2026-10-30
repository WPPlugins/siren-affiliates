<?php

namespace Siren\Customers\Service\Services;

use DateTimeInterface;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Customers\Core\Datastores\CustomerIdentity\Interfaces\CustomerIdentityDatastore;
use Siren\Customers\Core\Datastores\CustomerOpportunity\Interfaces\CustomerOpportunityDatastore;
use Siren\Customers\Core\Kinds\CustomerRecordKind;
use Siren\Customers\Core\Models\Customer;
use Siren\StoreRecords\Core\Models\MergeSuggestion;
use Siren\Customers\Core\Models\CustomerIdentity;
use Siren\StoreRecords\Core\Support\Rows;

/**
 * A customer as the merchant's routes answer it: its identities with their
 * store, integration, store id and name, the collaborators it is linked to,
 * and how many opportunities it has.
 *
 * Only merchant routes use it. An email hash never leaves Siren, so an
 * identity says only whether it has one.
 */
class CustomerPresenter
{
    /** The most identities one customer lists. */
    public const MAX_IDENTITIES = 100;

    public function __construct(
        protected CustomerIdentityDatastore $identities,
        protected CustomerOpportunityDatastore $opportunities,
        protected CustomerLinkService $links,
        protected CustomerRecordKind $kind
    ) {
    }

    /**
     * @return array<string, mixed>
     * @throws DatastoreErrorException
     */
    public function present(Customer $customer): array
    {
        $identities = Rows::of($this->identities->andWhere(
            [['column' => 'customerId', 'operator' => '=', 'value' => $customer->getId()]],
            self::MAX_IDENTITIES,
            null,
            'lastSeenAt',
            'DESC'
        ), CustomerIdentity::class);

        $name = null;

        foreach ($identities as $identity) {
            if (!$identity->isDeleted() && $identity->getName() !== '') {
                $name = $identity->getName();
                break;
            }
        }

        return [
            'id' => $customer->getId(),
            'label' => self::label($customer->getId()),
            'name' => $name,
            'mergedIntoId' => $customer->getMergedIntoId(),
            'lastSeenAt' => self::date($customer->getLastSeenAt()),
            'identities' => array_map(static fn(CustomerIdentity $identity): array => [
                'id' => $identity->getId(),
                'propertyId' => $identity->getPropertyId(),
                'integration' => $identity->getIntegration(),
                'platformId' => $identity->getPlatformId(),
                'name' => $identity->getName() === '' ? null : $identity->getName(),
                'hasEmail' => $identity->hasEmail(),
                'guest' => $identity->isGuest(),
                'deleted' => $identity->isDeleted(),
                'lastSeenAt' => self::date($identity->getLastSeenAt()),
            ], $identities),
            'collaboratorIds' => $this->links->linksOf($customer->getId()),
            'opportunityCount' => $this->opportunities->countAndWhere([['column' => 'customerId', 'operator' => '=', 'value' => $customer->getId()]]),
            'openSuggestions' => $this->openSuggestions($customer->getId()),
        ];
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function openSuggestions(int $customerId): int
    {
        $count = 0;

        foreach (['recordId', 'otherRecordId'] as $column) {
            $count += $this->kind->getSuggestions()->countAndWhere([
                ['column' => $column, 'operator' => '=', 'value' => $customerId],
                ['column' => 'state', 'operator' => '=', 'value' => MergeSuggestion::STATE_OPEN],
            ]);
        }

        return $count;
    }

    /**
     * The name a customer goes by where no store reported one.
     */
    public static function label(int $customerId): string
    {
        return 'Customer #' . $customerId;
    }

    protected static function date(?DateTimeInterface $date): ?string
    {
        return $date?->format(DATE_ATOM);
    }
}
