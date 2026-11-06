<?php

namespace Siren\Inbound\Core\Models;

use Siren\Mappings\Core\Enums\ProductIdFormat;

/**
 * The "integration recipe" — a pure-data description of a webhook source.
 *
 * A source definition is everything {@see \Siren\Inbound\Service\Sources\GenericCommerceSource}
 * needs to receive, verify, and map a platform's webhooks without a bespoke
 * strategy class: the slug, where the event payload lives, how deliveries are
 * signed, where the event type comes from, and the per-type {@see OutcomeMapping}
 * rules. Adding Shopify, Paddle, or Chargebee becomes authoring one of these,
 * not writing code.
 *
 * The event type is read either from a body path ({@see self::getEventTypePath()},
 * Stripe's `type`) or from a header ({@see self::getEventTypeHeader()}, Shopify's
 * `X-Shopify-Topic`). The payload root is either the whole body
 * ({@see self::getDataRootPath()} null, Shopify) or a nested path (Stripe's
 * `data.object`); mapping field paths are resolved relative to that root.
 *
 * A platform with a separate test mode names the body path that says which
 * mode an event came from ({@see self::getLiveModePath()}, Stripe's
 * `livemode`). Only then can the source run a test connection.
 *
 * A platform whose storefront records referral visits from the browser
 * describes how those visits reach the paid order
 * ({@see self::getStorefront()}, Shopify's cart attribute, checkout claim, and
 * landing URL). Only then does the connection get a public storefront key and
 * the storefront endpoints.
 *
 * A platform's product ids have one shape ({@see self::getProductIdFormat()}),
 * whole numbers for Shopify and any text for Stripe, which is what a product
 * owner set by id is checked against.
 *
 * @see \Siren\Inbound\Core\Models\SignatureScheme
 * @see \Siren\Inbound\Service\Definitions\StripeSourceDefinition
 * @see \Siren\Inbound\Service\Definitions\ShopifySourceDefinition
 */
final class SourceDefinition
{
    private string $slug;
    private ?string $dataRootPath;
    private SignatureScheme $signature;
    private ?string $eventTypePath;
    private ?string $eventTypeHeader;

    /** @var OutcomeMapping[] */
    private array $mappings;

    private ?string $liveModePath;
    private ?string $eventIdPath;
    private ?StorefrontAttribution $storefront;
    private ProductIdFormat $productIdFormat = ProductIdFormat::Text;

    /** @var list<ProductRecordMapping> */
    private array $productMappings = [];

    private ?StoreIdentity $storeIdentity = null;
    private bool $acknowledgesRefused = false;

    /**
     * @param string $slug The source slug (URL segment, config subtype, event source).
     * @param string|null $dataRootPath Path to the payload root, or null for top-level.
     * @param SignatureScheme $signature How deliveries are signed.
     * @param string|null $eventTypePath Body path to the event type, if type is in the body.
     * @param string|null $eventTypeHeader Header carrying the event type, if type is a header.
     * @param OutcomeMapping[] $mappings The per-type mapping rules.
     * @param string|null $liveModePath Body path to the platform's live-mode flag (true live, false test), or null when the platform has no test mode.
     * @param string|null $eventIdPath Body path to the platform's event id, shown on test events.
     * @param StorefrontAttribution|null $storefront How storefront visits reach the order, or null when the platform has no storefront visit capture.
     */
    public function __construct(
        string          $slug,
        ?string         $dataRootPath,
        SignatureScheme $signature,
        ?string         $eventTypePath,
        ?string         $eventTypeHeader,
        array           $mappings,
        ?string         $liveModePath = null,
        ?string         $eventIdPath = null,
        ?StorefrontAttribution $storefront = null
    ) {
        $this->storefront = $storefront;
        $this->liveModePath = $liveModePath;
        $this->eventIdPath = $eventIdPath;
        $this->slug = $slug;
        $this->dataRootPath = $dataRootPath;
        $this->signature = $signature;
        $this->eventTypePath = $eventTypePath;
        $this->eventTypeHeader = $eventTypeHeader;
        $this->mappings = $mappings;
    }

    /**
     * @return string|null Body path to the live-mode flag, or null when the platform has no test mode.
     */
    public function getLiveModePath(): ?string
    {
        return $this->liveModePath;
    }

    /**
     * @return string|null Body path to the platform's event id, or null when it has none.
     */
    public function getEventIdPath(): ?string
    {
        return $this->eventIdPath;
    }

    /**
     * @return StorefrontAttribution|null How storefront visits reach the order, or null when the platform has no storefront visit capture.
     */
    public function getStorefront(): ?StorefrontAttribution
    {
        return $this->storefront;
    }

    /**
     * The same definition, with the shape its platform's product ids have.
     */
    public function withProductIdFormat(ProductIdFormat $format): self
    {
        $definition = clone $this;
        $definition->productIdFormat = $format;

        return $definition;
    }

    /**
     * @return ProductIdFormat The shape of the platform's product ids. Any text unless the definition says otherwise.
     */
    public function getProductIdFormat(): ProductIdFormat
    {
        return $this->productIdFormat;
    }

    /**
     * @return string The source slug.
     */
    public function getSlug(): string
    {
        return $this->slug;
    }

    /**
     * @return string|null The payload-root path, or null when the payload is top-level.
     */
    public function getDataRootPath(): ?string
    {
        return $this->dataRootPath;
    }

    /**
     * @return SignatureScheme The signature scheme.
     */
    public function getSignatureScheme(): SignatureScheme
    {
        return $this->signature;
    }

    /**
     * @return string|null The body path to the event type, if any.
     */
    public function getEventTypePath(): ?string
    {
        return $this->eventTypePath;
    }

    /**
     * @return string|null The header carrying the event type, if any.
     */
    public function getEventTypeHeader(): ?string
    {
        return $this->eventTypeHeader;
    }

    /**
     * @return OutcomeMapping[] The per-type mapping rules.
     */
    public function getMappings(): array
    {
        return $this->mappings;
    }

    /**
     * Finds the mapping for an event type, if one is declared.
     *
     * @param string $type The event type (from the body path or header).
     * @return OutcomeMapping|null The matching mapping, or null when unmapped.
     */
    public function mappingFor(string $type): ?OutcomeMapping
    {
        foreach ($this->mappings as $mapping) {
            if ($mapping->getWhenType() === $type) {
                return $mapping;
            }
        }

        return null;
    }

    /**
     * A copy that also reads the store's product changes from these event
     * types.
     *
     * @param list<ProductRecordMapping> $mappings
     */
    public function withProductMappings(array $mappings): self
    {
        $copy = clone $this;
        $copy->productMappings = $mappings;

        return $copy;
    }

    /**
     * @return list<ProductRecordMapping>
     */
    public function getProductMappings(): array
    {
        return $this->productMappings;
    }

    /**
     * The product mapping for an event type, if one is declared.
     */
    public function productMappingFor(string $type): ?ProductRecordMapping
    {
        foreach ($this->productMappings as $mapping) {
            if ($mapping->whenType === $type) {
                return $mapping;
            }
        }

        return null;
    }

    /**
     * A copy that says how Siren learns which store the connection belongs
     * to: from its address, its home page, and the header each delivery
     * names it in.
     */
    public function withStoreIdentity(StoreIdentity $identity): self
    {
        $copy = clone $this;
        $copy->storeIdentity = $identity;

        return $copy;
    }

    /**
     * @return StoreIdentity|null How Siren learns which store sent a delivery, or null when the platform does not say.
     */
    public function getStoreIdentity(): ?StoreIdentity
    {
        return $this->storeIdentity;
    }

    /**
     * A copy whose refused deliveries are answered with 200.
     *
     * For a platform that deletes a webhook after its deliveries keep
     * failing, as Shopify does with the webhooks a merchant makes in its
     * admin. A delivery that arrives before the signing key is saved, or
     * whose signature does not match, is still refused and records nothing.
     * The 200 only keeps the platform from deleting the webhook while the
     * merchant fixes the key.
     */
    public function withRefusedDeliveriesAcknowledged(): self
    {
        $copy = clone $this;
        $copy->acknowledgesRefused = true;

        return $copy;
    }

    /**
     * @return bool Whether a refused delivery is answered with 200 rather than an error.
     */
    public function acknowledgesRefusedDeliveries(): bool
    {
        return $this->acknowledgesRefused;
    }

    /**
     * The event types the definition reads, each with whether a connection
     * needs it.
     *
     * Sales, renewals, refunds and the rest of the outcome mappings carry
     * the money, so they are required. Product changes only keep the
     * store's product list current, so they are optional.
     *
     * @return list<array{topic: string, required: bool}>
     */
    public function getDeliveryTopics(): array
    {
        $topics = [];

        foreach ($this->mappings as $mapping) {
            $topics[$mapping->getWhenType()] ??= true;
        }

        foreach ($this->productMappings as $mapping) {
            $topics[$mapping->whenType] ??= false;
        }

        $list = [];

        foreach ($topics as $topic => $required) {
            $list[] = ['topic' => (string) $topic, 'required' => $required];
        }

        return $list;
    }
}
