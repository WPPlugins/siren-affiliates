<?php

namespace Siren\Inbound\Service\Services;

use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Commerce\Models\Currency;
use Siren\Commerce\Services\CurrencyAmountService;
use Siren\Events\Core\Factories\SaleEventFactory;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Core\Support\DuplicateKeyError;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\Inbound\Core\Interfaces\CommerceMappingService;
use Siren\Inbound\Core\Models\OutcomeMapping;
use Siren\Inbound\Core\Models\RecordedOrder;
use Siren\Inbound\Core\Support\JsonPathReader;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetailAttribute\Interfaces\TransactionDetailAttributeDatastore;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Models\TransactionDetail;

/**
 * The shared commerce engine behind every generic inbound source.
 *
 * This is the reusable logic lifted out of the original ~480-line Stripe
 * strategy: amount normalization, the order-total detail shape, external-id
 * dedupe, first-touch customer→opportunity mapping, refund resolution, and
 * reading back what a refunded order was recorded with.
 * It is deliberately source-agnostic — the mapping external types
 * (`{slug}_order`, `{slug}_customer`) are passed in by the caller, so the same
 * engine serves Stripe, Shopify, Paddle, and Chargebee unchanged.
 *
 * @see \Siren\Inbound\Core\Interfaces\CommerceMappingService
 * @see \Siren\Inbound\Service\Sources\GenericCommerceSource
 */
class DefaultCommerceMappingService implements CommerceMappingService
{
    /**
     * Currencies whose minor unit is a thousandth, as ISO 4217 defines them.
     *
     * @see https://docs.stripe.com/currencies#three-decimal
     */
    public const THREE_DECIMAL_CURRENCIES = ['bhd', 'iqd', 'jod', 'kwd', 'lyd', 'omr', 'tnd'];

    protected JsonPathReader $reader;
    protected MappingDatastore $mappings;
    protected TransactionDatastore $transactions;
    protected LoggerStrategy $logger;
    protected ?CurrencyProviderService $currencies;
    protected CurrencyAmountService $amounts;
    protected ?TransactionDetailDatastore $details;
    protected ?TransactionDetailAttributeDatastore $detailAttributes;

    /**
     * @param JsonPathReader $reader
     * @param MappingDatastore $mappings
     * @param TransactionDatastore $transactions
     * @param LoggerStrategy $logger
     * @param TransactionDetailDatastore|null $details A transaction's lines, for refund coverage. The container always supplies it.
     * @param TransactionDetailAttributeDatastore|null $detailAttributes Their attributes. The container always supplies it.
     */
    public function __construct(
        JsonPathReader                       $reader,
        MappingDatastore                     $mappings,
        TransactionDatastore                 $transactions,
        LoggerStrategy                       $logger,
        ?TransactionDetailDatastore          $details = null,
        ?TransactionDetailAttributeDatastore $detailAttributes = null,
        ?CurrencyProviderService             $currencies = null,
        ?CurrencyAmountService               $amounts = null
    ) {
        $this->reader = $reader;
        $this->mappings = $mappings;
        $this->transactions = $transactions;
        $this->logger = $logger;
        $this->currencies = $currencies;
        $this->amounts = $amounts ?? new CurrencyAmountService();
        $this->details = $details;
        $this->detailAttributes = $detailAttributes;
    }

    /**
     * The amount is stored through the definition of the currency it is in,
     * so nothing here assumes how many decimals a currency has. An empty code
     * is the org's default currency.
     *
     * @inheritDoc
     */
    public function normalizeToCents($rawAmount, string $amountFormat, string $currency, array $zeroDecimalCurrencies): int
    {
        // Without a currency provider the amount is read in hundredths.
        $definition = $this->currencies?->resolveCurrency($currency) ?? new Currency('', '');

        if ($amountFormat === OutcomeMapping::AMOUNT_DECIMAL) {
            // A human decimal ("49.99" / 49.99) is the amount as a person reads it.
            return $this->amounts->toStored($rawAmount, $definition);
        }

        $amount = (int) $rawAmount;

        if (in_array(strtolower($currency), $zeroDecimalCurrencies, true)) {
            // The sender reports a zero-decimal currency in whole units.
            return $this->amounts->toStored($amount, $definition);
        }

        if (in_array(strtolower($currency), self::THREE_DECIMAL_CURRENCIES, true)) {
            // The sender reports thousandths, so 1.230 KWD is 1230. Write
            // them as a decimal and store that through the currency.
            return $this->amounts->toStored(
                sprintf('%s%d.%03d', $amount < 0 ? '-' : '', intdiv(abs($amount), 1000), abs($amount) % 1000),
                $definition
            );
        }

        // Otherwise the sender reports hundredths, as payment processors do.
        // Write them as a decimal and store that through the currency.
        return $this->amounts->toStored(
            sprintf('%s%d.%02d', $amount < 0 ? '-' : '', intdiv(abs($amount), 100), abs($amount) % 100),
            $definition
        );
    }

    /** @inheritDoc */
    public function buildOrderDetails(int $value, string $currency = ''): array
    {
        $line = [
            'description' => 'Order total',
            'name' => 'Order',
            'value' => $value,
            'quantity' => 1,
            // A product line, the same as SaleEventFactory writes for a
            // total-only sale. A line typed `order` is counted by no
            // transaction compiler, so it earned nothing.
            'type' => SaleEventFactory::TOTAL_ONLY_LINE_TYPE,
        ];

        if ($currency !== '') {
            $line['units'] = strtoupper($currency);
        }

        return [$line];
    }

    /** @inheritDoc */
    public function rememberTransactionAs(int $transactionId, string $externalId, string $externalType): void
    {
        if ($this->findTransactionByExternalId($externalId, $externalType) !== null) {
            return;
        }

        try {
            $this->mappings->createUnique([
                'localId' => $transactionId,
                'localType' => 'transaction',
                'externalId' => $externalId,
                'externalType' => $externalType,
            ]);
        } catch (DuplicateEntryException $e) {
            // A concurrent delivery stored it first. The first one is kept.
        } catch (DatastoreErrorException $e) {
            if (DuplicateKeyError::matches($e)) {
                return;
            }

            // The renewals of this subscription fall back to the customer's
            // opportunity. The sale itself is already recorded.
            $this->logger->logException($e);
        }
    }

    /** @inheritDoc */
    public function orderMappingExists(string $externalId, string $orderExternalType): bool
    {
        return $this->findOrderMapping($externalId, $orderExternalType) !== null;
    }

    /** @inheritDoc */
    public function rememberCustomerOpportunity(string $customerId, int $opportunityId, string $customerExternalType): void
    {
        if ($this->findOpportunityForCustomer($customerId, $customerExternalType) !== null) {
            return;
        }

        try {
            $this->mappings->create([
                'localId' => $opportunityId,
                'localType' => 'opportunity',
                'externalId' => $customerId,
                'externalType' => $customerExternalType,
            ]);
        } catch (DuplicateEntryException $e) {
            // Concurrent delivery already stored it — fine.
        } catch (DatastoreErrorException $e) {
            // Two deliveries passed the look above together and the database
            // refused the second insert. The driver reports that as a plain
            // failure. The mapping is there, which is all that was wanted.
            if (DuplicateKeyError::matches($e)) {
                return;
            }

            // Renewal attribution degrades, but the sale itself must proceed.
            $this->logger->logException($e);
        }
    }

    /** @inheritDoc */
    public function findOpportunityForCustomer(string $customerId, string $customerExternalType): ?int
    {
        return $this->findMapping($customerId, $customerExternalType, 'opportunity')?->getLocalId();
    }

    /** @inheritDoc */
    public function findTransactionByExternalId(string $externalId, string $orderExternalType): ?Transaction
    {
        $mapping = $this->findOrderMapping($externalId, $orderExternalType);

        if ($mapping === null) {
            return null;
        }

        try {
            /** @var Transaction $transaction */
            $transaction = $this->transactions->find($mapping->getLocalId());

            return $transaction;
        } catch (RecordNotFoundException $e) {
            return null;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return null;
        }
    }

    /** @inheritDoc */
    public function firstStringValue(array $object, array $paths): ?string
    {
        foreach ($paths as $path) {
            $value = $this->reader->get($object, $path);

            if (is_array($value)) {
                // Expandable fields arrive as objects; use their id member.
                $value = $this->reader->get($value, 'id');
            }

            if (is_string($value) && $value !== '') {
                return $value;
            }

            if (is_int($value) || is_float($value)) {
                // Numeric external ids (e.g. Shopify order ids) are coerced;
                // a numeric cast is always a non-empty string.
                return (string) $value;
            }
        }

        return null;
    }

    /** @inheritDoc */
    public function describeRecordedOrder(Transaction $transaction): ?RecordedOrder
    {
        if ($this->details === null || $this->detailAttributes === null) {
            return null;
        }

        try {
            $lines = [];

            /** @var TransactionDetail $detail */
            foreach ($this->details->getDetailsForTransactionId($transaction->getId()) as $detail) {
                $line = [
                    'type' => $detail->getType(),
                    'value' => $detail->getValue()->getValue(),
                    'quantity' => $detail->getQuantity(),
                ];

                if (in_array($detail->getType(), RecordedOrder::ITEM_TYPES, true)) {
                    $lineId = $this->detailAttributes->getAttributeValue($detail->getId(), RecordedOrder::LINE_ID_ATTRIBUTE);
                    $line['attributes'] = [RecordedOrder::LINE_ID_ATTRIBUTE => is_scalar($lineId) ? (string) $lineId : null];
                }

                $lines[] = $line;
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return null;
        }

        return $lines === [] ? null : RecordedOrder::fromLines($lines);
    }

    /**
     * Looks up the transaction mapping for an order external id.
     *
     * @param string $externalId The external id to look up.
     * @param string $orderExternalType The order external type.
     * @return Mapping|null
     *
     * @see \Siren\Transactions\Core\Services\TransactionCreateService::maybeCreateTransaction()
     */
    protected function findOrderMapping(string $externalId, string $orderExternalType): ?Mapping
    {
        return $this->findMapping($externalId, $orderExternalType, 'transaction');
    }

    /**
     * Finds a mapping under its type, and for a type qualified by a Property
     * (`shopify_order@property:7`) under the plain type after it.
     *
     * The plain type is what every inbound record was kept under before
     * Properties. The startup move renames an org's records, but a record
     * can still hold the plain type: one an older container wrote during the
     * deploy, one of an org whose connection was off when the move ran, or one
     * of a source connected on several Properties. A repeat of such an order
     * must still read as a repeat, and its refund must still find its sale.
     */
    protected function findMapping(string $externalId, string $externalType, string $localType): ?Mapping
    {
        foreach (ForwardedBinding::candidates($externalType) as $candidate) {
            try {
                return $this->mappings->getByExternalId($externalId, $candidate, $localType);
            } catch (RecordNotFoundException $e) {
                continue;
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);

                return null;
            }
        }

        return null;
    }
}
