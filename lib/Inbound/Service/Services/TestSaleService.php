<?php

namespace Siren\Inbound\Service\Services;

use DateTimeInterface;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Conversions\Core\Interfaces\SaleIngestion;
use Siren\EngineActivity\Core\Interfaces\EngineGate;
use Siren\Events\Core\Factories\SaleEventFactory;
use Siren\Inbound\Core\Exceptions\TestSaleRefusedException;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Services\TestSaleContext;

/**
 * Sends a test sale: a sale an admin makes up, credited to a collaborator
 * through their referral link, so a new merchant can watch Siren work
 * before a store is connected.
 *
 * It takes the path a store's sale takes. A referral visit is recorded for
 * the collaborator's tracking code, the way the storefront script records
 * one when a shopper lands from their link ({@see StorefrontVisitRecorder}).
 * The sale is then ingested on that visit's opportunity, the way a Stripe or
 * Shopify order is ({@see SaleIngestion}). The programs, engagements,
 * conversions and rewards are the engine's own.
 *
 * All of it runs as a test sale ({@see TestSaleContext}). The transaction is
 * marked as a test, its rewards are held and never paid, and nothing counts
 * toward usage or reports or leaves Siren as a webhook or an email.
 * {@see TestSaleEraser} deletes it all again.
 *
 * The sale is recorded under its own order type, so the transaction lists
 * read "Test sale" as its source. The visit's opportunity is kept under the
 * same order id, which is how the eraser finds it.
 */
class TestSaleService
{
    /** The order type a test sale is recorded under. */
    public const BINDING_TYPE = 'siren_test_sale';

    /** The source a test sale says it came from. */
    public const SOURCE = 'siren_test_sale';

    /** The alias type of a collaborator's referral link code. */
    protected const TRACKING_ALIAS = 'tracking';

    /** How many test sales a list of them shows. */
    private const RECENT_LIMIT = 10;

    public function __construct(
        protected TestSaleContext $context,
        protected CollaboratorAliasesDatastore $aliases,
        protected StorefrontVisitRecorder $visits,
        protected SaleIngestion $sales,
        protected MappingDatastore $mappings,
        protected TransactionDatastore $transactions,
        protected EngineGate $engineGate,
        protected ?TransactionDetailDatastore $details = null
    ) {
    }

    /**
     * Records a test sale credited to the collaborator.
     *
     * @param int $collaboratorId The collaborator whose referral link the sale came through.
     * @param int $value The sale's amount, as a stored amount in the currency's minor units.
     * @param string|null $currency The currency code, or null for the organization's default.
     * @return array{status: string, created: bool, transactionId: int|null, conversions: array<int, array{id: int, status: string}>, message: string, reason?: string}
     * @throws TestSaleRefusedException When the sale cannot be sent. Nothing was recorded.
     * @throws DatastoreErrorException
     */
    public function send(int $collaboratorId, int $value, ?string $currency = null): array
    {
        if (!$this->engineGate->isOpen()) {
            throw new TestSaleRefusedException(\esc_html($this->engineGate->closedReason()));
        }

        $code = $this->trackingCodeOf($collaboratorId);

        return $this->context->run(function () use ($code, $value, $currency): array {
            $opportunityId = $this->visits->record($code);

            if ($opportunityId === null) {
                throw new TestSaleRefusedException('A sale cannot be credited to this collaborator because they are not active.');
            }

            $orderId = 'test_' . bin2hex(random_bytes(12));

            // The opportunity is the test sale's own, opened by its visit.
            // Kept under the order id, so deleting the test data finds it.
            $this->mappings->create([
                'localId' => $opportunityId,
                'localType' => 'opportunity',
                'externalId' => $orderId,
                'externalType' => self::BINDING_TYPE,
            ]);

            $line = [
                'name' => 'Test sale',
                'description' => 'A test sale sent from Siren',
                'type' => 'product',
                'value' => $value,
                'quantity' => 1,
            ];

            if ($currency !== null && $currency !== '') {
                $line['units'] = $currency;
            }

            return $this->sales->ingest(new SaleTriggered($opportunityId, [$line], self::SOURCE, $orderId, self::BINDING_TYPE));
        });
    }

    /**
     * How many test sales the organization has.
     *
     * @throws DatastoreErrorException
     */
    public function count(): int
    {
        return $this->transactions->countAndWhere([
            ['column' => 'isTest', 'operator' => '=', 'value' => 1],
        ]);
    }

    /**
     * The organization's newest test sales, newest first, however they were
     * sent: from Siren, by an API call, or in a store's test mode.
     *
     * @return list<array{id: int, dateCreated: string, total: int|null, currency: string|null}>
     * @throws DatastoreErrorException
     */
    public function recent(): array
    {
        /** @var Transaction[] $sales */
        $sales = $this->transactions->andWhere(
            [['column' => 'isTest', 'operator' => '=', 'value' => 1]],
            self::RECENT_LIMIT,
            null,
            'id',
            'DESC'
        );
        $rows = [];

        foreach ($sales as $sale) {
            $rows[] = [
                'id' => $sale->getId(),
                'dateCreated' => $sale->getCreatedDate()->format(DateTimeInterface::ATOM),
                ...$this->totalOf($sale),
            ];
        }

        return $rows;
    }

    /**
     * The newest test sale an API call sent from this source, so a merchant
     * can see their first call arrive.
     *
     * @return array{id: int, orderId: string, dateCreated: string, total: int|null, currency: string|null, alreadySeen: bool}|null
     * @throws DatastoreErrorException
     */
    public function latestFromApi(string $source): ?array
    {
        return $this->recentFromApi($source)[0] ?? null;
    }

    /**
     * The newest test sales an API call sent from this source, newest first.
     * A sale's `alreadySeen` says the same order id was sent again.
     *
     * @return list<array{id: int, orderId: string, dateCreated: string, total: int|null, currency: string|null, alreadySeen: bool}>
     * @throws DatastoreErrorException
     */
    public function recentFromApi(string $source): array
    {
        $orderType = SaleEventFactory::testBindingType($source);
        $sales = [];
        $repeated = [];

        /** @var Mapping[] $orders */
        $orders = $this->mappings->andWhere([['column' => 'externalType', 'operator' => '=', 'value' => $orderType]]);

        foreach ($orders as $order) {
            if ($order->getLocalType() === 'transaction') {
                $sales[] = $order;
            } elseif ($order->getLocalType() === SaleEventFactory::REPEAT_MAPPING) {
                $repeated[$order->getLocalId()] = true;
            }
        }

        usort($sales, static fn(Mapping $one, Mapping $other): int => $other->getLocalId() <=> $one->getLocalId());
        $rows = [];

        foreach (array_slice($sales, 0, self::RECENT_LIMIT) as $order) {
            try {
                /** @var Transaction $sale */
                $sale = $this->transactions->find($order->getLocalId());
            } catch (RecordNotFoundException $e) {
                continue;
            }

            $rows[] = [
                'id' => $sale->getId(),
                'orderId' => (string) $order->getExternalId(),
                'dateCreated' => $sale->getCreatedDate()->format(DateTimeInterface::ATOM),
                ...$this->totalOf($sale),
                'alreadySeen' => isset($repeated[$sale->getId()]),
            ];
        }

        return $rows;
    }

    /**
     * What a sale came to, in the smallest unit of its currency.
     *
     * @return array{total: int|null, currency: string|null}
     * @throws DatastoreErrorException
     */
    protected function totalOf(Transaction $sale): array
    {
        $lines = $this->details?->getDetailsForTransactionId($sale->getId()) ?? [];

        if ($lines === []) {
            return ['total' => null, 'currency' => null];
        }

        $total = 0;

        foreach ($lines as $line) {
            $total += $line->getValue()->getValue();
        }

        return ['total' => $total, 'currency' => $lines[0]->getValue()->getCurrency()->getId()];
    }

    /**
     * @throws TestSaleRefusedException When the collaborator has no referral link code.
     * @throws DatastoreErrorException
     */
    protected function trackingCodeOf(int $collaboratorId): string
    {
        try {
            return $this->aliases->getAliasForCollaborator($collaboratorId, self::TRACKING_ALIAS)->getCode();
        } catch (RecordNotFoundException $e) {
            throw new TestSaleRefusedException('This collaborator has no referral link yet, so a sale cannot be credited to them.');
        }
    }
}
