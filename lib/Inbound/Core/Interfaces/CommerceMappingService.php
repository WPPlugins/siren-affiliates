<?php

namespace Siren\Inbound\Core\Interfaces;

use Siren\Inbound\Core\Models\RecordedOrder;
use Siren\Transactions\Core\Models\Transaction;

/**
 * The reusable commerce engine shared by every webhook-shaped billing source.
 *
 * Extracted verbatim from the original bespoke Stripe strategy, this is the part
 * that is *not* platform-specific: normalizing amounts to Siren's minor-unit
 * convention, building the order-total transaction detail, deduping deliveries
 * by external id, remembering the first-touch customer→opportunity mapping so
 * subscription renewals attribute correctly, and resolving the original
 * transaction for a refund. {@see \Siren\Inbound\Service\Sources\GenericCommerceSource}
 * drives these methods from an {@see \Siren\Inbound\Core\Models\OutcomeMapping}'s
 * field paths; the source slug supplies the mapping's external types
 * (`{slug}_order`, `{slug}_customer`).
 *
 * @see \Siren\Inbound\Service\Services\DefaultCommerceMappingService
 * @see \Siren\Events\Core\Factories\SaleEventFactory For the REST-ingestion
 *      equivalent whose transaction-detail shape this mirrors.
 */
interface CommerceMappingService
{
    /**
     * Normalizes a raw payload amount into Siren's minor-unit ("cents") value.
     *
     * Siren stores every amount in hundredths of the currency's main unit, the
     * way WooCommerce amounts are stored on WordPress, so ¥10,000 is stored as
     * 1,000,000 and $49.99 as 4,999.
     *
     * `minor` amounts arrive in the currency's own minor units. Zero-decimal
     * currencies are reported in whole units and scaled by 100. Three-decimal
     * currencies (such as KWD) are reported in thousandths and scaled down by
     * 10. `decimal` amounts are human decimal strings/numbers and are scaled by
     * 100 directly (the zero-decimal list does not apply).
     *
     * @param mixed $rawAmount The amount read from the payload.
     * @param string $amountFormat One of OutcomeMapping::AMOUNT_* (minor|decimal).
     * @param string $currency The lower/upper-case currency code (may be empty).
     * @param string[] $zeroDecimalCurrencies Zero-decimal currency codes (minor format).
     * @return int The value in Siren minor units.
     */
    public function normalizeToCents($rawAmount, string $amountFormat, string $currency, array $zeroDecimalCurrencies): int;

    /**
     * Builds the single order-total transaction detail for a sale.
     *
     * The fallback for a mapping that declares no order breakdown, and for a
     * payload whose breakdown cannot be read. Mirrors SaleEventFactory's total-only shape exactly — value in minor units,
     * explicit quantity of 1 (reward pools compute value × quantity, and an
     * omitted quantity persists as 0, zeroing the payout).
     *
     * @param int $value The order total in Siren minor units.
     * @param string $currency The order's currency code. The line carries it in upper case, as a WooCommerce line carries the store currency. Empty leaves the line without one, which reads as the org's default currency.
     * @return array<int, array{description: string, name: string, value: int, quantity: int, type: string, units?: string}>
     */
    public function buildOrderDetails(int $value, string $currency = ''): array;

    /**
     * Checks whether a sale with this external id was already recorded.
     *
     * A transaction ↔ order mapping exists for every sale, so an existing mapping
     * means the payload is a duplicate delivery (or checkout/invoice overlap).
     *
     * @param string $externalId The candidate external id.
     * @param string $orderExternalType The order external type (e.g. 'stripe_order').
     * @return bool
     */
    public function orderMappingExists(string $externalId, string $orderExternalType): bool;

    /**
     * Persists the customer → opportunity mapping used to attribute renewals.
     *
     * First-touch wins: when the customer already maps to an opportunity the
     * existing mapping is kept. Failures degrade renewal attribution but never
     * block the sale, so this method does not throw.
     *
     * @param string $customerId The platform customer id.
     * @param int $opportunityId The opportunity that produced this customer.
     * @param string $customerExternalType The customer external type (e.g. 'stripe_customer').
     * @return void
     */
    public function rememberCustomerOpportunity(string $customerId, int $opportunityId, string $customerExternalType): void;

    /**
     * Remembers a recorded transaction under one more external id.
     *
     * A sale that starts a subscription is remembered under the
     * subscription id, so {@see self::findTransactionByExternalId()} finds it
     * from a renewal that names only the subscription. An id already
     * remembered keeps its first transaction. Failures are logged and never
     * thrown, because the sale itself is already recorded.
     *
     * @param int $transactionId The recorded transaction.
     * @param string $externalId The other id, such as a Stripe subscription id.
     * @param string $externalType Its external type, such as `stripe_subscription`.
     * @return void
     */
    public function rememberTransactionAs(int $transactionId, string $externalId, string $externalType): void;

    /**
     * Finds the opportunity previously mapped to a platform customer.
     *
     * @param string $customerId The platform customer id.
     * @param string $customerExternalType The customer external type (e.g. 'stripe_customer').
     * @return int|null
     */
    public function findOpportunityForCustomer(string $customerId, string $customerExternalType): ?int;

    /**
     * Finds the Siren transaction recorded for an order external id.
     *
     * @param string $externalId The external id the sale was recorded under.
     * @param string $orderExternalType The order external type (e.g. 'stripe_order').
     * @return Transaction|null
     */
    public function findTransactionByExternalId(string $externalId, string $orderExternalType): ?Transaction;

    /**
     * Gets the first usable id-like string among the given paths.
     *
     * Resolves each path against the object; expandable fields that arrive as
     * objects contribute their `id` member; numeric ids are coerced to string.
     *
     * @param array<string, mixed> $object The payload object (or sub-tree).
     * @param string[] $paths Dot paths to try, in order.
     * @return string|null
     */
    public function firstStringValue(array $object, array $paths): ?string;

    /**
     * Reads what Siren recorded for a transaction: its total and its item lines.
     *
     * A refund compares itself with this to tell a refund of the whole order
     * from a partial one, when its payload does not carry the order amount.
     *
     * @param Transaction $transaction The transaction a refund resolved to.
     * @return RecordedOrder|null The record, or null when its lines cannot be read.
     */
    public function describeRecordedOrder(Transaction $transaction): ?RecordedOrder;
}
