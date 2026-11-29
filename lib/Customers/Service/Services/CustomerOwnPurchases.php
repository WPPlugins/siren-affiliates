<?php

namespace Siren\Customers\Service\Services;

use Siren\Collaborators\Core\Services\CollaboratorAvailabilityService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Commerce\Models\CustomerFact;
use Siren\Configs\Core\Exceptions\ConfigValueUnreadableException;
use Siren\Customers\Core\Datastores\Customer\Interfaces\CustomerDatastore;
use Siren\Customers\Core\Datastores\CustomerIdentity\Interfaces\CustomerIdentityDatastore;
use Siren\Customers\Core\Datastores\CustomerOpportunity\Interfaces\CustomerOpportunityDatastore;
use Siren\Customers\Core\Datastores\CustomerTransaction\Interfaces\CustomerTransactionDatastore;
use Siren\Customers\Core\Interfaces\CustomerEmailKeys;
use Siren\Customers\Core\Interfaces\OwnPurchases;
use Siren\Customers\Core\Models\Customer;
use Siren\Customers\Core\Models\CustomerIdentity;
use Siren\Customers\Core\Models\CustomerOpportunity;
use Siren\Customers\Core\Models\CustomerTransaction;
use Siren\Customers\Core\Models\OwnPurchaseAnswer;
use Siren\Customers\Core\Services\UnrecordedSaleCustomers;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Enums\BuyerMarkTypes;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Mappings\Core\Models\Mapping;
use Siren\StoreRecords\Core\Support\Rows;

/**
 * {@see OwnPurchases} from Siren's customer records.
 *
 * What one sale reads, each time it is asked, is a short ordered list of
 * signals ({@see SIGNALS}). Each adds what it knows about the buyer to the
 * sale's evidence, and may leave it alone because an earlier one already
 * answered. One more signal joins as one more method and one more entry.
 *
 * 1. The transaction's customer link. When there is one, it is the buyer,
 *    and the opportunity's signals read nothing.
 * 2. Otherwise the opportunity's account links, in one read: the WordPress
 *    user a signed-in visit mapped it to (`user`, the sign-in rule's
 *    signal), and a connected site's user Siren Cloud linked it to. Exactly
 *    one account is the buyer's. More than one is a shared browser, and the
 *    links tell nothing.
 * 3. Otherwise the opportunity's customer link. The recorder keeps an
 *    opportunity's first customer, so this is whoever bought on the browser
 *    first. Several links, which only a store record written outside the
 *    recorder could leave, tell nothing.
 * 4. The buyer customer's identities, deleted ones included, since a store
 *    may have deleted the account after the order. A customer is followed
 *    through any merge first.
 *
 * Then, for the collaborators asked about, one read of their account, site-user and folded mappings and, only when the buyer has
 * an email identity, one read of their collaborator rows. The email keys
 * are read only when an email is compared.
 *
 * A store account is compared with the store it belongs to. A plain mapping
 * (`user`, or a plain folded mark) names an account of the store Siren runs
 * on, which its identities hold under Property 0. A qualified one names an
 * account of that Property's store.
 *
 * A sale whose named customer this process could not record is unknown,
 * not a sale that names nobody, so it throws ({@see UnrecordedSaleCustomers}).
 * The sale rules read the stored mark when they judge a renewal.
 *
 * Nothing is held between asks. Siren Cloud's worker scores sales for every
 * org in one long-lived process, and a customer or an account recorded in
 * another process must reach its next check of the same sale. The datastores
 * keep the rows they fetched in the shared cache.
 */
class CustomerOwnPurchases implements OwnPurchases
{
    /** How many merges are followed before a chain is taken as broken. */
    protected const MAX_MERGE_HOPS = 10;

    /**
     * The signals that gather what a sale's buyer holds, in the order they
     * run. Each is a method taking the opportunity, the transaction and the
     * evidence so far.
     */
    protected const SIGNALS = [
        'transactionCustomer',
        'opportunityAccounts',
        'opportunityCustomer',
        'customerIdentities',
    ];

    public function __construct(
        protected CustomerTransactionDatastore $customerTransactions,
        protected CustomerOpportunityDatastore $customerOpportunities,
        protected CustomerDatastore $customers,
        protected CustomerIdentityDatastore $identities,
        protected MappingDatastore $mappings,
        protected CollaboratorDatastore $collaborators,
        protected CustomerEmailKeys $keys,
        protected ?UnrecordedSaleCustomers $unrecorded = null
    ) {
    }

    /** @inheritDoc */
    public function buyersAmong(int $opportunityId, ?int $transactionId, array $collaboratorIds): array
    {
        return $this->answer($opportunityId, $transactionId, $collaboratorIds)->getBuyers();
    }

    /** @inheritDoc */
    public function answer(int $opportunityId, ?int $transactionId, array $collaboratorIds): OwnPurchaseAnswer
    {
        $asked = [];

        foreach ($collaboratorIds as $collaboratorId) {
            if ($collaboratorId > 0) {
                $asked[$collaboratorId] = true;
            }
        }

        if ($asked === []) {
            return new OwnPurchaseAnswer([], []);
        }

        // The sale named a customer this process could not record, so the
        // records cannot say who bought it. A later request judging the sale
        // again, as a renewal does, reads the stored mark in the sale rules.
        if ($transactionId !== null && $this->unrecorded?->markedHere($transactionId)) {
            throw new DatastoreErrorException('The customer this sale named could not be recorded, so who bought it is unknown.');
        }

        $buyer = $this->readBuyer($opportunityId, $transactionId);
        $bought = $this->decide($buyer, array_keys($asked));

        return new OwnPurchaseAnswer(
            array_values(array_filter(
                array_keys($asked),
                static fn(int $collaboratorId): bool => $bought[$collaboratorId] ?? false
            )),
            array_map('strval', array_keys($buyer['accounts']))
        );
    }

    /**
     * {@inheritDoc}
     *
     * One read of the collaborators' account, site-user and folded mappings
     * whose type and account could name one of the buyer's, each row then
     * checked against the buyer's accounts store by store, as
     * {@see accountsOf()} reads them for the candidates. When a row matches,
     * one more read asks whether any collaborator it names earns, active or
     * on their way in ({@see CollaboratorAvailabilityService::EARNS}), so a
     * rejected, inactive or trashed one does not count.
     */
    public function isHeldByACollaborator(OwnPurchaseAnswer $answer): bool
    {
        $wanted = array_fill_keys($answer->getAccounts(), true);

        if ($wanted === []) {
            return false;
        }

        $types = [];
        $ids = [];

        foreach (array_keys($wanted) as $held) {
            [$propertyId, $account] = explode(':', (string) $held, 2);
            $propertyId = (int) $propertyId;
            $ids[$account] = true;

            if ($propertyId === 0) {
                $types[ForwardedBinding::USER_TYPE] = true;
                $types[BuyerMarkTypes::FOLDED] = true;
            } else {
                $types[ForwardedBinding::qualify(ForwardedBinding::SITE_USER_TYPE, $propertyId)] = true;
                $types[ForwardedBinding::qualify(BuyerMarkTypes::FOLDED, $propertyId)] = true;
            }
        }

        $holders = [];

        foreach (Rows::of($this->mappings->andWhere([
            ['column' => 'localType', 'operator' => '=', 'value' => 'collaborator'],
            ['column' => 'externalType', 'operator' => 'IN', 'value' => array_map('strval', array_keys($types))],
            ['column' => 'externalId', 'operator' => 'IN', 'value' => array_map('strval', array_keys($ids))],
        ]), Mapping::class) as $mapping) {
            $type = $mapping->getExternalType();
            $plain = ForwardedBinding::unqualify($type);
            $propertyId = ForwardedBinding::propertyOf($type);
            $known = $type === ForwardedBinding::USER_TYPE
                || $type === BuyerMarkTypes::FOLDED
                || ($propertyId !== null && ($plain === ForwardedBinding::SITE_USER_TYPE || $plain === BuyerMarkTypes::FOLDED));

            if ($known && isset($wanted[self::account($propertyId ?? 0, trim((string) $mapping->getExternalId()))])) {
                $holders[$mapping->getLocalId()] = true;
            }
        }

        if ($holders === []) {
            return false;
        }

        return Rows::of($this->collaborators->andWhere([
            ['column' => 'id', 'operator' => 'IN', 'value' => array_keys($holders)],
            ['column' => 'status', 'operator' => 'IN', 'value' => CollaboratorAvailabilityService::EARNS],
        ], 1), Collaborator::class) !== [];
    }

    /**
     * What the sale's buyer holds, gathered by each signal in turn: their
     * store accounts, each as `<property>:<account>`, and their email hashes
     * by key id.
     *
     * @return array{customerId: int|null, fromTransaction: bool, accounts: array<string, true>, emails: array<string, array<string, true>>}
     * @throws DatastoreErrorException
     */
    protected function readBuyer(int $opportunityId, ?int $transactionId): array
    {
        $buyer = ['customerId' => null, 'fromTransaction' => false, 'accounts' => [], 'emails' => []];

        foreach (self::SIGNALS as $signal) {
            $buyer = $this->{$signal}($opportunityId, $transactionId, $buyer);
        }

        return $buyer;
    }

    /**
     * The customer the transaction names, followed through any merge.
     *
     * @param array{customerId: int|null, fromTransaction: bool, accounts: array<string, true>, emails: array<string, array<string, true>>} $buyer
     * @return array{customerId: int|null, fromTransaction: bool, accounts: array<string, true>, emails: array<string, array<string, true>>}
     * @throws DatastoreErrorException
     */
    protected function transactionCustomer(int $opportunityId, ?int $transactionId, array $buyer): array
    {
        if ($transactionId === null) {
            return $buyer;
        }

        $links = Rows::of($this->customerTransactions->andWhere([
            ['column' => 'transactionId', 'operator' => '=', 'value' => $transactionId],
        ], 1), CustomerTransaction::class);

        if ($links !== []) {
            $buyer['customerId'] = $this->survivorOf($links[0]->getCustomerId());
            $buyer['fromTransaction'] = true;
        }

        return $buyer;
    }

    /**
     * When the transaction names nobody, the one customer linked to the
     * opportunity, followed through any merge: the first that bought there,
     * since the recorder keeps only that one. None when there are several.
     *
     * @param array{customerId: int|null, fromTransaction: bool, accounts: array<string, true>, emails: array<string, array<string, true>>} $buyer
     * @return array{customerId: int|null, fromTransaction: bool, accounts: array<string, true>, emails: array<string, array<string, true>>}
     * @throws DatastoreErrorException
     */
    protected function opportunityCustomer(int $opportunityId, ?int $transactionId, array $buyer): array
    {
        if ($buyer['fromTransaction']) {
            return $buyer;
        }

        $found = [];

        foreach (Rows::of($this->customerOpportunities->andWhere([
            ['column' => 'opportunityId', 'operator' => '=', 'value' => $opportunityId],
        ]), CustomerOpportunity::class) as $link) {
            $found[$link->getCustomerId()] = true;
        }

        $survivors = [];

        foreach (array_keys($found) as $customerId) {
            $survivor = $this->survivorOf($customerId);

            if ($survivor !== null) {
                $survivors[$survivor] = true;
            }
        }

        $buyer['customerId'] = count($survivors) === 1 ? (int) array_key_first($survivors) : null;

        return $buyer;
    }

    /**
     * When the transaction names nobody, the one account the opportunity is
     * mapped to: the WordPress user of a signed-in visit, or a connected
     * site's user. None when there are several.
     *
     * @param array{customerId: int|null, fromTransaction: bool, accounts: array<string, true>, emails: array<string, array<string, true>>} $buyer
     * @return array{customerId: int|null, fromTransaction: bool, accounts: array<string, true>, emails: array<string, array<string, true>>}
     * @throws DatastoreErrorException
     */
    protected function opportunityAccounts(int $opportunityId, ?int $transactionId, array $buyer): array
    {
        if ($buyer['fromTransaction']) {
            return $buyer;
        }

        $found = [];

        foreach (Rows::of($this->mappings->where([
            ['type' => 'AND', 'clauses' => [
                ['column' => 'localType', 'operator' => '=', 'value' => Opportunity::MAPPING_LOCAL_TYPE],
                ['column' => 'localId', 'operator' => '=', 'value' => $opportunityId],
            ]],
            ['type' => 'OR', 'clauses' => [
                ['column' => 'externalType', 'operator' => '=', 'value' => ForwardedBinding::USER_TYPE],
                ['column' => 'externalType', 'operator' => 'LIKE', 'value' => ForwardedBinding::SITE_USER_TYPE . ForwardedBinding::PROPERTY_SEPARATOR . '%'],
            ]],
        ]), Mapping::class) as $link) {
            $type = $link->getExternalType();
            $propertyId = ForwardedBinding::propertyOf($type);
            $user = trim((string) $link->getExternalId());

            // LIKE also matches look-alike types, so each row is checked again here.
            $known = $type === ForwardedBinding::USER_TYPE
                || ($propertyId !== null && ForwardedBinding::unqualify($type) === ForwardedBinding::SITE_USER_TYPE);

            if ($known && $user !== '') {
                $found[self::account($propertyId ?? 0, $user)] = true;
            }
        }

        if (count($found) === 1) {
            $buyer['accounts'][(string) array_key_first($found)] = true;
        }

        return $buyer;
    }

    /**
     * The store accounts and email hashes the buyer customer's identities hold.
     *
     * @param array{customerId: int|null, fromTransaction: bool, accounts: array<string, true>, emails: array<string, array<string, true>>} $buyer
     * @return array{customerId: int|null, fromTransaction: bool, accounts: array<string, true>, emails: array<string, array<string, true>>}
     * @throws DatastoreErrorException
     */
    protected function customerIdentities(int $opportunityId, ?int $transactionId, array $buyer): array
    {
        if ($buyer['customerId'] === null) {
            return $buyer;
        }

        foreach (Rows::of($this->identities->andWhere([
            ['column' => 'customerId', 'operator' => '=', 'value' => $buyer['customerId']],
        ]), CustomerIdentity::class) as $identity) {
            if ($identity->getIntegration() === CustomerFact::WORDPRESS && $identity->getPlatformId() !== null) {
                $buyer['accounts'][self::account($identity->getPropertyId(), $identity->getPlatformId())] = true;
            }

            if ($identity->hasEmail() && $identity->getEmailKeyId() !== '') {
                $buyer['emails'][$identity->getEmailKeyId()][$identity->getEmailHash()] = true;
            }
        }

        return $buyer;
    }

    /**
     * The customer a merge left standing, or null when the row is gone or
     * the chain does not end.
     *
     * @throws DatastoreErrorException
     */
    protected function survivorOf(int $customerId): ?int
    {
        for ($hop = 0; $hop <= self::MAX_MERGE_HOPS; $hop++) {
            try {
                $customer = $this->customers->find($customerId);
            } catch (RecordNotFoundException $e) {
                return null;
            }

            if (!$customer instanceof Customer || !$customer->isMerged()) {
                return $customer instanceof Customer ? $customerId : null;
            }

            $customerId = (int) $customer->getMergedIntoId();
        }

        return null;
    }

    /**
     * Whether each collaborator bought the sale.
     *
     * @param array{customerId: int|null, fromTransaction: bool, accounts: array<string, true>, emails: array<string, array<string, true>>} $buyer
     * @param list<int> $collaboratorIds
     * @return array<int, bool>
     * @throws DatastoreErrorException
     */
    protected function decide(array $buyer, array $collaboratorIds): array
    {
        $bought = array_fill_keys($collaboratorIds, false);

        if ($buyer['accounts'] === [] && $buyer['emails'] === []) {
            return $bought;
        }

        if ($buyer['accounts'] !== []) {
            foreach ($this->accountsOf($collaboratorIds) as $collaboratorId => $accounts) {
                if (array_intersect_key($accounts, $buyer['accounts']) !== []) {
                    $bought[$collaboratorId] = true;
                }
            }
        }

        $left = array_keys(array_filter($bought, static fn(bool $yes): bool => !$yes));

        if ($buyer['emails'] === [] || $left === []) {
            return $bought;
        }

        $keys = null;

        foreach (Rows::of($this->collaborators->findMultiple($left), Collaborator::class) as $collaborator) {
            $email = CustomerEmailHasher::normalize((string) $collaborator->getEmail());

            if ($email === null) {
                continue;
            }

            $keys ??= $this->keysById();

            foreach ($buyer['emails'] as $keyId => $hashes) {
                if (isset($keys[$keyId]) && isset($hashes[$keys[$keyId]->hash($email)])) {
                    $bought[$collaborator->getId()] = true;
                    break;
                }
            }
        }

        return $bought;
    }

    /**
     * The store accounts each collaborator is mapped to or folded from, as
     * `<property>:<account>`, from one read.
     *
     * @param list<int> $collaboratorIds
     * @return array<int, array<string, true>>
     * @throws DatastoreErrorException
     */
    protected function accountsOf(array $collaboratorIds): array
    {
        $accounts = [];

        foreach (Rows::of($this->mappings->where([
            ['type' => 'AND', 'clauses' => [
                ['column' => 'localType', 'operator' => '=', 'value' => 'collaborator'],
                ['column' => 'localId', 'operator' => 'IN', 'value' => $collaboratorIds],
            ]],
            ['type' => 'OR', 'clauses' => [
                ['column' => 'externalType', 'operator' => '=', 'value' => ForwardedBinding::USER_TYPE],
                ['column' => 'externalType', 'operator' => 'LIKE', 'value' => ForwardedBinding::SITE_USER_TYPE . ForwardedBinding::PROPERTY_SEPARATOR . '%'],
                ['column' => 'externalType', 'operator' => '=', 'value' => BuyerMarkTypes::FOLDED],
                ['column' => 'externalType', 'operator' => 'LIKE', 'value' => BuyerMarkTypes::FOLDED . ForwardedBinding::PROPERTY_SEPARATOR . '%'],
            ]],
        ]), Mapping::class) as $mapping) {
            $type = $mapping->getExternalType();
            $plain = ForwardedBinding::unqualify($type);
            $propertyId = ForwardedBinding::propertyOf($type);
            $account = trim((string) $mapping->getExternalId());

            // LIKE also matches look-alike types, so each row is checked again here.
            $known = ($type === ForwardedBinding::USER_TYPE)
                || ($plain === ForwardedBinding::SITE_USER_TYPE && $propertyId !== null)
                || $plain === BuyerMarkTypes::FOLDED;

            if ($known && $account !== '') {
                $accounts[$mapping->getLocalId()][self::account($propertyId ?? 0, $account)] = true;
            }
        }

        return $accounts;
    }

    /**
     * Every email key, by its id. A key secret that will not decrypt is a
     * failed read like any other, so the caller never takes it for "nobody".
     *
     * @return array<string, \Siren\Customers\Core\Models\CustomerEmailKey>
     * @throws DatastoreErrorException
     */
    protected function keysById(): array
    {
        $keys = [];

        try {
            $all = $this->keys->all();
        } catch (ConfigValueUnreadableException $e) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a datastore failure for the log or a JSON error response; never echoed as HTML.
            throw new DatastoreErrorException(\esc_html('The email keys could not be read: ' . $e->getMessage()), 500, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
        }

        foreach ($all as $key) {
            $keys[$key->getId()] = $key;
        }

        return $keys;
    }

    protected static function account(int $propertyId, string $account): string
    {
        return $propertyId . ':' . $account;
    }
}
