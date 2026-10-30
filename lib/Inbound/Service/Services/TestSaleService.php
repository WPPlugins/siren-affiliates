<?php

namespace Siren\Inbound\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Conversions\Core\Interfaces\SaleIngestion;
use Siren\EngineActivity\Core\Interfaces\EngineGate;
use Siren\Inbound\Core\Exceptions\TestSaleRefusedException;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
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

    public function __construct(
        protected TestSaleContext $context,
        protected CollaboratorAliasesDatastore $aliases,
        protected StorefrontVisitRecorder $visits,
        protected SaleIngestion $sales,
        protected MappingDatastore $mappings,
        protected TransactionDatastore $transactions,
        protected EngineGate $engineGate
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
