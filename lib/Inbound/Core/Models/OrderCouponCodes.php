<?php

namespace Siren\Inbound\Core\Models;

/**
 * Where the coupon codes an order used sit in a webhook payload.
 *
 * Pure data, read relative to each entry of the list at
 * {@see self::getListPath()}. Each entry is one discount the shopper used.
 * The code paths are read in order on that entry, and every one that holds
 * text names the discount. A platform can name one discount more than one
 * way. A Stripe Checkout Session names a discount by its promotion code's
 * id and its coupon's id, and by the code the shopper typed only when the
 * sender expanded the promotion code. The first name a collaborator holds is
 * the code Siren uses, so a merchant can bind whichever one they know.
 *
 * Shopify names each discount code once, as `discount_codes[].code`.
 *
 * @see \Siren\Inbound\Service\Services\OrderCouponService
 * @see \Siren\Inbound\Core\Models\OutcomeMapping::withCouponCodes()
 */
final class OrderCouponCodes
{
    private string $listPath;

    /** @var string[] */
    private array $codePaths;

    /**
     * @param string $listPath The list of discounts, such as `discount_codes`.
     * @param string[] $codePaths The paths on each entry that name it, best first.
     */
    public function __construct(string $listPath, array $codePaths)
    {
        $this->listPath = $listPath;
        $this->codePaths = array_values($codePaths);
    }

    public function getListPath(): string
    {
        return $this->listPath;
    }

    /**
     * @return string[]
     */
    public function getCodePaths(): array
    {
        return $this->codePaths;
    }
}
