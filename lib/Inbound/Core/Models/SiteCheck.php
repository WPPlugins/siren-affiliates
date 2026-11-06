<?php

namespace Siren\Inbound\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * A one-time check code, and what Siren saw when a site used it.
 *
 * Setup opens the merchant's site with this code in the referral parameter,
 * such as `?ref=siren-check-7f3a…`. The tracking line, the Shopify pixel,
 * the WordPress connector and an API integration that forwards referral
 * codes all pass it to Siren as they would a collaborator's code. Siren
 * recognizes the reserved prefix before any collaborator lookup, opens a test
 * opportunity for it, and notes the visit here. So a check proves the site
 * ran Siren's code and got an opportunity id back, with no purchase and no
 * collaborator.
 *
 * A code works for a short time and a few visits. Times are Unix seconds.
 *
 * @see \Siren\Inbound\Service\Services\SiteCheckService
 */
final class SiteCheck implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;

    /** Every check code starts with this. No collaborator's code ever resolves with it. */
    public const CODE_PREFIX = 'siren-check-';

    /** The visit came through the storefront visit route, from the tracking line or the Shopify pixel. */
    public const VIA_STOREFRONT = 'storefront';

    /** The visit came through the event route, from the WordPress connector or an API integration. */
    public const VIA_EVENT = 'event';

    /**
     * @param int $id
     * @param string $code The code, with its prefix.
     * @param int|null $propertyId The Property the check is for.
     * @param string|null $integration What setup is checking, such as `shopify`, `stripe`, `wordpress` or `api`.
     * @param int $createdAt When the code was made.
     * @param int $expiresAt When the code stops working.
     * @param int $uses How many visits used it.
     * @param int|null $seenAt When the latest visit used it.
     * @param string|null $seenVia One of the VIA_ constants.
     * @param string|null $seenSource The storefront source the visit came through, such as `shopify`, or null for the event route.
     * @param string|null $seenOrigin The page origin the browser named, as `https://example.com`, or null when none came.
     * @param int|null $opportunityId The test opportunity the latest visit opened.
     * @param int|null $seenPropertyId The Property that opened that opportunity, from its `created@property` record, or null when none did.
     */
    public function __construct(
        int $id,
        private string $code,
        private ?int $propertyId,
        private ?string $integration,
        private int $createdAt,
        private int $expiresAt,
        private int $uses = 0,
        private ?int $seenAt = null,
        private ?string $seenVia = null,
        private ?string $seenSource = null,
        private ?string $seenOrigin = null,
        private ?int $opportunityId = null,
        private ?int $seenPropertyId = null
    ) {
        $this->id = $id;
    }

    /**
     * Whether a value is a check code by its shape, whether or not one was made.
     */
    public static function isCheckCode(mixed $code): bool
    {
        return is_string($code) && str_starts_with(strtolower(trim($code)), self::CODE_PREFIX);
    }

    /**
     * Whether a collaborator reference names a check code, as `tracking:siren-check-…`.
     *
     * The event route takes a tracking code as `tracking:{code}`. A check code
     * there is never looked up as a collaborator's code.
     */
    public static function isCheckReference(mixed $reference): bool
    {
        return is_string($reference) && self::isCheckCode(self::codeOfReference($reference));
    }

    /**
     * The code inside a collaborator reference, with any `tracking:` prefix taken off.
     */
    public static function codeOfReference(string $reference): string
    {
        $reference = trim($reference);

        return stripos($reference, 'tracking:') === 0 ? substr($reference, 9) : $reference;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getPropertyId(): ?int
    {
        return $this->propertyId;
    }

    public function getIntegration(): ?string
    {
        return $this->integration;
    }

    public function getCreatedAt(): int
    {
        return $this->createdAt;
    }

    public function getExpiresAt(): int
    {
        return $this->expiresAt;
    }

    public function getUses(): int
    {
        return $this->uses;
    }

    public function getSeenAt(): ?int
    {
        return $this->seenAt;
    }

    public function getSeenVia(): ?string
    {
        return $this->seenVia;
    }

    public function getSeenSource(): ?string
    {
        return $this->seenSource;
    }

    public function getSeenOrigin(): ?string
    {
        return $this->seenOrigin;
    }

    public function getOpportunityId(): ?int
    {
        return $this->opportunityId;
    }

    public function getSeenPropertyId(): ?int
    {
        return $this->seenPropertyId;
    }

    /**
     * Whether a visit has used the code.
     */
    public function wasSeen(): bool
    {
        return $this->seenAt !== null;
    }
}
