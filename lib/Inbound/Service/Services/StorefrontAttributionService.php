<?php

namespace Siren\Inbound\Service\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Core\Support\DuplicateKeyError;
use Siren\Inbound\Core\Datastores\InboundHeldOrder\Interfaces\InboundHeldOrderDatastore;
use Siren\Inbound\Core\Models\InboundHeldOrder;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\Inbound\Core\Support\InboundPropertyContext;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;

/**
 * The second and third carriers that tie a storefront visit to a paid order.
 *
 * The first carrier, the cart attribute, is read straight off the order by
 * the sale mapping. Express checkout buttons skip the cart and carry no cart
 * attributes, so this service adds:
 *
 * - Order claims. The checkout pixel, on the Thank you page, tells Siren
 *   "order X, for this total, belongs to the opportunity in my visit token".
 *   A claim is stored as a mapping keyed by the order id, the total in minor
 *   units, and the currency, and it only counts for an order whose own total
 *   matches. A caller who does not know an order's exact id and total cannot
 *   claim it, and a wrong total cannot block the shopper's real claim,
 *   because the real claim has a different key. The first claim for one key
 *   wins, so a caller who guesses an order's exact id and total before the
 *   shopper's pixel fires could take it. Order ids are not public and the
 *   endpoint is rate limited, which keeps that guess impractical.
 * - Held orders. The paid-order webhook often arrives before the Thank you
 *   page loads. An order with no carrier is held for {@see self::HOLD_HOURS}
 *   hours so a claim that arrives later can still become the sale. When the
 *   webhook and the claim run at the same moment, each can miss the other's
 *   uncommitted row. The pixel retries its claim, and every claim also
 *   settles recent held orders that already have a matching claim
 *   ({@see self::reconcile()}), so neither side is left waiting. When the
 *   hold ends unclaimed, a scheduled sweep records the order for its product
 *   owners or drops it ({@see HeldOrderExpiryService}).
 * - Signed cart attributes. The cart attribute is written by browser code,
 *   so it carries the signed visit token, never a bare opportunity id, and
 *   {@see self::verifyVisitToken()} reads it.
 * - The landing URL. When neither carrier arrives, the referral parameter on
 *   the page the shopper first landed on names the collaborator, and the
 *   visit is recorded at order time.
 *
 * @see \Siren\Inbound\Core\Models\StorefrontAttribution
 * @see \Siren\Inbound\Service\Sources\GenericCommerceSource
 * @see \Siren\Inbound\Service\Rest\RecordStorefrontOrderClaim
 */
class StorefrontAttributionService
{
    /** How long a paid order waits for a late claim. */
    public const HOLD_HOURS = 48;

    /** How far back a claim looks for held orders that a concurrent claim missed. */
    public const RECONCILE_MINUTES = 15;

    /**
     * How long a held order may sit before holding a new order clears it
     * without settling it.
     *
     * The expiry sweep settles a held order soon after its hold ends, and
     * leaves an org's orders held while its engine is paused, which lasts at
     * most until the monthly reset. This only clears what the sweep never
     * reached, such as rows from a platform that runs no sweep.
     */
    public const ABANDON_DAYS = 35;

    protected MappingDatastore $mappings;
    protected InboundHeldOrderDatastore $heldOrders;
    protected InboundConnectionService $connections;
    protected StorefrontVisitRecorder $visits;
    protected StorefrontVisitTokenService $tokens;
    protected LoggerStrategy $logger;
    protected InboundPropertyContext $context;
    protected InboundBindingTypes $types;

    public function __construct(
        MappingDatastore            $mappings,
        InboundHeldOrderDatastore   $heldOrders,
        InboundConnectionService    $connections,
        StorefrontVisitRecorder     $visits,
        StorefrontVisitTokenService $tokens,
        LoggerStrategy              $logger,
        ?InboundBindingTypes        $types = null,
        ?InboundPropertyContext     $context = null
    ) {
        // Without the shared context, records are kept under the plain type and
        // held orders are not told apart by Property, as before Properties.
        $this->context = $context ?? new InboundPropertyContext();
        $this->types = $types ?? new InboundBindingTypes($this->context);
        $this->tokens = $tokens;
        $this->mappings = $mappings;
        $this->heldOrders = $heldOrders;
        $this->connections = $connections;
        $this->visits = $visits;
        $this->logger = $logger;
    }

    /**
     * Turns a decimal total into minor units, the same way on both sides of a claim.
     *
     * @param mixed $amount A decimal number or numeric string, such as "404.95".
     * @return int|null Null when the value is not a non-negative number.
     */
    public static function minorUnits($amount): ?int
    {
        if (is_string($amount)) {
            $amount = trim($amount);
        }

        if (!is_numeric($amount) || (float) $amount < 0) {
            return null;
        }

        return (int) round(((float) $amount) * 100);
    }

    /**
     * Reads a platform order id, from a plain id or a global id such as `gid://shopify/Order/123`.
     *
     * @param mixed $orderId
     * @return string|null The numeric id, or null when the value holds none.
     */
    public static function orderId($orderId): ?string
    {
        if (is_int($orderId) && $orderId > 0) {
            return (string) $orderId;
        }

        if (!is_string($orderId)) {
            return null;
        }

        if (preg_match('#^(?:gid://[a-z]+/[A-Za-z]+/)?([1-9][0-9]{0,19})$#', trim($orderId), $parts) !== 1) {
            return null;
        }

        return $parts[1];
    }

    /**
     * Reads the opportunity from a signed visit token on an order.
     *
     * @param string $sourceSlug The inbound source slug.
     * @param mixed $value The attribute value from the order.
     * @return int|null The opportunity, or null unless this org signed the token.
     */
    public function verifyVisitToken(string $sourceSlug, $value): ?int
    {
        return $this->tokens->verify($sourceSlug, is_string($value) ? trim($value) : $value);
    }

    /**
     * Records that a storefront says an order belongs to an opportunity.
     *
     * @param string $sourceSlug The inbound source slug.
     * @param int $opportunityId The opportunity from the verified visit token.
     * @param string $orderId The platform's order id.
     * @param int $total The order total the checkout reported, in minor units.
     * @param string $currency The currency of that total.
     * @return bool Whether this claim is the one that stands for that order and total.
     * @throws DatastoreErrorException
     */
    public function claim(string $sourceSlug, int $opportunityId, string $orderId, int $total, string $currency): bool
    {
        $key = $this->claimKey($orderId, $total, $currency);

        try {
            $this->mappings->createUnique([
                'localId' => $opportunityId,
                'localType' => 'opportunity',
                'externalId' => $key,
                'externalType' => $this->claimType($sourceSlug),
            ]);

            return true;
        } catch (DuplicateEntryException $e) {
            return $this->findClaim($sourceSlug, $orderId, $total, $currency) === $opportunityId;
        } catch (DatastoreErrorException $e) {
            if (DuplicateKeyError::matches($e)) {
                return $this->findClaim($sourceSlug, $orderId, $total, $currency) === $opportunityId;
            }

            throw $e;
        }
    }

    /**
     * Finds the opportunity a storefront claimed an order for.
     *
     * @param string $sourceSlug The inbound source slug.
     * @param string $orderId The platform's order id.
     * @param int $total The order's own total, in minor units.
     * @param string $currency The currency of that total.
     * @return int|null
     */
    public function findClaim(string $sourceSlug, string $orderId, int $total, string $currency): ?int
    {
        // A claim written before its Property was known holds the plain type.
        foreach (ForwardedBinding::candidates($this->claimType($sourceSlug)) as $type) {
            try {
                $mapping = $this->mappings->findUniqueByExternalIdentity(
                    $this->claimKey($orderId, $total, $currency),
                    $type,
                    'opportunity'
                );

                if ($mapping !== null) {
                    return $mapping->getLocalId();
                }
            } catch (RecordNotFoundException $e) {
                continue;
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);

                return null;
            }
        }

        return null;
    }

    /**
     * Holds a paid order that arrived with no carrier, for a late claim.
     *
     * Also clears orders held longer than {@see self::ABANDON_DAYS} days.
     * Orders whose hold ended more recently are left for the expiry sweep,
     * which may record them for their product owners.
     *
     * @param InboundHeldOrder $order The order (its id is ignored).
     * @return void
     */
    public function hold(InboundHeldOrder $order): void
    {
        try {
            if ($this->findHeld($order->getSourceSlug(), $order->getExternalId()) === null) {
                $this->heldOrders->create([
                    'sourceSlug' => $order->getSourceSlug(),
                    'externalId' => $order->getExternalId(),
                    'amount' => $order->getAmount(),
                    'currency' => $order->getCurrency(),
                    'claimAmount' => $order->getClaimAmount(),
                    'claimCurrency' => $order->getClaimCurrency(),
                    'customerId' => $order->getCustomerId(),
                    'orderLines' => $order->getOrderLines() === null ? null : json_encode($order->getOrderLines()),
                    'couponCodes' => $order->getCouponCodes() === [] ? null : json_encode($order->getCouponCodes()),
                    'propertyId' => $order->getPropertyId() ?? $this->context->propertyId(),
                ]);
            }

            $this->forgetAbandoned($order->getSourceSlug());
        } catch (DatastoreErrorException $e) {
            // Losing the hold only loses the late-claim path for this order.
            // The webhook itself must still be acknowledged.
            $this->logger->logException($e);
        }
    }

    /**
     * Takes a held order out of the hold, when the claim matches its total.
     *
     * @param string $sourceSlug The inbound source slug.
     * @param string $orderId The platform's order id.
     * @param int $total The total the claim named, in minor units.
     * @param string $currency The currency the claim named.
     * @return InboundHeldOrder|null The order, now released, or null when none is held or the total does not match.
     * @throws DatastoreErrorException
     */
    public function release(string $sourceSlug, string $orderId, int $total, string $currency): ?InboundHeldOrder
    {
        $held = $this->findHeld($sourceSlug, $orderId);

        if ($held === null || $held->getClaimAmount() !== $total || $held->getClaimCurrency() !== strtolower($currency)) {
            return null;
        }

        $this->heldOrders->delete($held->getId());

        return $held;
    }

    /**
     * Finds the order held for a platform order id, if one is held.
     *
     * @param string $sourceSlug The inbound source slug.
     * @param string $orderId The platform's order id.
     * @return InboundHeldOrder|null
     */
    public function findHeldOrder(string $sourceSlug, string $orderId): ?InboundHeldOrder
    {
        try {
            return $this->findHeld($sourceSlug, $orderId);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return null;
        }
    }

    /**
     * Drops a held order that was refunded before any claim credited it.
     *
     * @param string $sourceSlug The inbound source slug.
     * @param string $orderId The platform's order id.
     * @return bool Whether a held order was dropped.
     */
    public function forgetHeld(string $sourceSlug, string $orderId): bool
    {
        try {
            $held = $this->findHeld($sourceSlug, $orderId);

            if ($held === null) {
                return false;
            }

            $this->heldOrders->delete($held->getId());

            return true;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return false;
        }
    }

    /**
     * The current org's held orders whose hold has ended, oldest first.
     *
     * @param int $afterId Only rows with a greater id, to page through them.
     * @param int<1, max> $limit The most rows to return.
     * @return list<InboundHeldOrder>
     * @throws DatastoreErrorException
     */
    public function expiredHeldOrders(int $afterId, int $limit): array
    {
        $cutoff = (new DateTime())->modify('-' . self::HOLD_HOURS . ' hours')->format('Y-m-d H:i:s');

        /** @var array<mixed> $rows */
        $rows = $this->heldOrders->where([[
            'type' => 'AND',
            'clauses' => [
                ['column' => 'dateCreated', 'operator' => '<', 'value' => $cutoff],
                ['column' => 'id', 'operator' => '>', 'value' => $afterId],
            ],
        ]], $limit, null, 'id', 'ASC');

        return array_values(array_filter($rows, fn($row): bool => $row instanceof InboundHeldOrder));
    }

    /**
     * Whether a held order is still held, read from the database rather than
     * a cached copy, so an order a claim released is seen as gone.
     *
     * @throws DatastoreErrorException
     */
    public function isStillHeld(InboundHeldOrder $held): bool
    {
        // The ids come from the query, so a row deleted elsewhere is not
        // returned even when its model is still cached.
        /** @var array<mixed> $rows */
        $rows = $this->heldOrders->where([[
            'type' => 'AND',
            'clauses' => [
                ['column' => 'id', 'operator' => '=', 'value' => $held->getId()],
            ],
        ]], 1);

        return $rows !== [];
    }

    /**
     * Takes a held order out of the hold, whatever its total.
     *
     * Inside a database transaction the delete waits while a claim that is
     * releasing the same row has not committed yet.
     *
     * @throws DatastoreErrorException
     */
    public function drop(InboundHeldOrder $held): void
    {
        $this->heldOrders->delete($held->getId());
    }

    /**
     * Releases recent held orders that already have a matching claim.
     *
     * A claim and the webhook for the same order can run at the same moment
     * and each miss the other's row. Whichever claim comes next settles them.
     *
     * @param string $sourceSlug The inbound source slug.
     * @return list<array{0: InboundHeldOrder, 1: int}> Each released order and the opportunity its claim names.
     * @throws DatastoreErrorException
     */
    public function reconcile(string $sourceSlug): array
    {
        $since = (new DateTime())->modify('-' . self::RECONCILE_MINUTES . ' minutes')->format('Y-m-d H:i:s');

        /** @var array<mixed> $rows */
        $rows = $this->heldOrders->where([[
            'type' => 'AND',
            'clauses' => [
                ['column' => 'sourceSlug', 'operator' => '=', 'value' => $sourceSlug],
                ['column' => 'dateCreated', 'operator' => '>=', 'value' => $since],
                ...$this->ownProperty(),
            ],
        ]], 50);

        $released = [];

        foreach ($rows as $held) {
            if (!$held instanceof InboundHeldOrder || $held->getClaimAmount() === null || $held->getClaimCurrency() === null) {
                continue;
            }

            $opportunityId = $this->findClaim($sourceSlug, $held->getExternalId(), $held->getClaimAmount(), $held->getClaimCurrency());

            if ($opportunityId !== null) {
                $this->heldOrders->delete($held->getId());
                $released[] = [$held, $opportunityId];
            }
        }

        return $released;
    }

    /**
     * Records the visit a paid order's landing URL names, as the last carrier.
     *
     * @param string|null $landingUrl The URL, or path and query, the shopper first landed on.
     * @return int|null The opportunity the visit was recorded on, or null when the URL names no active collaborator or the visit could not be saved.
     */
    public function opportunityFromLanding(?string $landingUrl): ?int
    {
        if ($landingUrl === null || $landingUrl === '') {
            return null;
        }

        $query = parse_url($landingUrl, PHP_URL_QUERY);

        if (!is_string($query) || $query === '') {
            return null;
        }

        parse_str($query, $params);
        $code = $params[$this->connections->getReferralParam()] ?? null;

        if (!is_string($code) || !$this->visits->isPlausibleCode($code)) {
            return null;
        }

        try {
            return $this->visits->record($code);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return null;
        }
    }

    /**
     * @param string $sourceSlug
     * @param string $orderId
     * @return InboundHeldOrder|null
     * @throws DatastoreErrorException
     */
    protected function findHeld(string $sourceSlug, string $orderId): ?InboundHeldOrder
    {
        /** @var array<mixed> $rows */
        $rows = $this->heldOrders->where([[
            'type' => 'AND',
            'clauses' => [
                ['column' => 'sourceSlug', 'operator' => '=', 'value' => $sourceSlug],
                ['column' => 'externalId', 'operator' => '=', 'value' => $orderId],
                ...$this->ownProperty(),
            ],
        ]], 1);

        foreach ($rows as $row) {
            if ($row instanceof InboundHeldOrder) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @param string $sourceSlug
     * @return void
     * @throws DatastoreErrorException
     */
    protected function forgetAbandoned(string $sourceSlug): void
    {
        $cutoff = (new DateTime())->modify('-' . self::ABANDON_DAYS . ' days')->format('Y-m-d H:i:s');

        /** @var array<mixed> $stale */
        $stale = $this->heldOrders->where([[
            'type' => 'AND',
            'clauses' => [
                ['column' => 'sourceSlug', 'operator' => '=', 'value' => $sourceSlug],
                ['column' => 'dateCreated', 'operator' => '<', 'value' => $cutoff],
                ...$this->ownProperty(),
            ],
        ]], 100);

        foreach ($stale as $row) {
            if ($row instanceof InboundHeldOrder) {
                $this->heldOrders->delete($row->getId());
            }
        }
    }

    /**
     * The mapping key for a claim. Hashed, since the external id column holds 32 characters.
     */
    protected function claimKey(string $orderId, int $total, string $currency): string
    {
        return substr(hash('sha256', $orderId . '|' . $total . '|' . strtolower($currency)), 0, 32);
    }

    protected function claimType(string $sourceSlug): string
    {
        return $this->types->orderClaim($sourceSlug);
    }

    /**
     * The clause that keeps a held order lookup to the request's Property,
     * so two stores of one source never hold or release each other's orders.
     * Empty where the request names no Property.
     *
     * @return list<array{column: string, operator: string, value: mixed}>
     */
    protected function ownProperty(): array
    {
        $propertyId = $this->context->propertyId();

        return $propertyId === null ? [] : [['column' => 'propertyId', 'operator' => '=', 'value' => $propertyId]];
    }
}
