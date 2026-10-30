<?php

namespace Siren\Inbound\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * A verified paid order that arrived before anything said who referred it.
 *
 * Express checkouts skip the cart, so their orders carry no cart attribute.
 * Their only carrier is the order claim the checkout pixel sends from the
 * Thank you page, and the platform's paid-order webhook often arrives first.
 * The webhook's order is held here, briefly, so a claim that arrives a moment
 * later can still turn it into the sale. Only what the sale needs is kept:
 * the amounts, the customer, and the typed lines the sale is recorded with.
 *
 * @see \Siren\Inbound\Service\Services\StorefrontAttributionService
 */
final class InboundHeldOrder implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    private string $sourceSlug;
    private string $externalId;
    private int $amount;
    private ?string $currency;
    private ?int $claimAmount;
    private ?string $claimCurrency;
    private ?string $customerId;

    /** @var array<int, array<string, mixed>>|null */
    private ?array $orderLines;

    /** @var string[] */
    private array $couponCodes;

    private ?int $propertyId;

    /**
     * @param int $id
     * @param string $sourceSlug The inbound source slug.
     * @param string $externalId The platform's order id.
     * @param int $amount The sale amount in minor units, as the sale mapping read it.
     * @param string|null $currency The sale currency.
     * @param int|null $claimAmount The total a claim must match, in minor units.
     * @param string|null $claimCurrency The currency of that total, lower case.
     * @param string|null $customerId The platform's customer id, if the order had one.
     * @param DateTime|null $createdDate When the order was held.
     * @param array<int, array<string, mixed>>|null $orderLines The typed lines the sale is recorded with, or null for one line of the amount.
     * @param string[] $couponCodes The coupon codes the order used.
     * @param int|null $propertyId The Property whose connection the order arrived on.
     */
    public function __construct(
        int       $id,
        string    $sourceSlug,
        string    $externalId,
        int       $amount,
        ?string   $currency,
        ?int      $claimAmount,
        ?string   $claimCurrency,
        ?string   $customerId,
        ?DateTime $createdDate = null,
        ?array    $orderLines = null,
        array     $couponCodes = [],
        ?int      $propertyId = null
    ) {
        $this->propertyId = $propertyId;
        $this->couponCodes = array_values(array_filter($couponCodes, 'is_string'));
        $this->orderLines = $orderLines;
        $this->id = $id;
        $this->sourceSlug = $sourceSlug;
        $this->externalId = $externalId;
        $this->amount = $amount;
        $this->currency = $currency;
        $this->claimAmount = $claimAmount;
        $this->claimCurrency = $claimCurrency;
        $this->customerId = $customerId;
        $this->createdDate = $createdDate ?? new DateTime();
    }

    /**
     * The Property whose connection the order arrived on, or null for an order held before orders carried one.
     */
    public function getPropertyId(): ?int
    {
        return $this->propertyId;
    }

    public function getSourceSlug(): string
    {
        return $this->sourceSlug;
    }

    public function getExternalId(): string
    {
        return $this->externalId;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getCurrency(): ?string
    {
        return $this->currency;
    }

    public function getClaimAmount(): ?int
    {
        return $this->claimAmount;
    }

    public function getClaimCurrency(): ?string
    {
        return $this->claimCurrency;
    }

    public function getCustomerId(): ?string
    {
        return $this->customerId;
    }

    /**
     * @return array<int, array<string, mixed>>|null The typed lines the sale is recorded with, or null for one line of the amount.
     */
    public function getOrderLines(): ?array
    {
        return $this->orderLines;
    }

    /**
     * @return string[] The coupon codes the order used. Empty for an order held before codes were kept.
     */
    public function getCouponCodes(): array
    {
        return $this->couponCodes;
    }
}
