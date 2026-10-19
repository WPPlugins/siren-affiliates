<?php

namespace Siren\Inbound\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Inbound\Core\Events\InboundSourceRegistryInitiated;
use Siren\Inbound\Core\Models\SourceDefinition;
use Siren\Inbound\Service\Definitions\ShopifySourceDefinition;
use Siren\Inbound\Service\Sources\GenericCommerceSourceFactory;

/**
 * Registers the core pure-recipe inbound sources — each a {@see SourceDefinition}
 * driven through the same {@see \Siren\Inbound\Service\Sources\GenericCommerceSource},
 * with no bespoke class. Adding Paddle or Chargebee is another definition here (or
 * a sibling listener from another tier/domain registering through the same event),
 * with no engine changes.
 *
 * Stripe is deliberately NOT registered here: its source adds Connect/payout event
 * handling on top of the commerce engine, so the Stripe extension owns its slug via
 * {@see \Siren\Extensions\Stripe\Service\Listeners\RegisterStripeInboundSource}.
 * That keeps this generic framework free of Stripe-specific knowledge.
 *
 * Sources register lazily (callables) and key on the definition's slug, since a
 * generic source has no meaningful static slug.
 *
 * @implements CanHandle<InboundSourceRegistryInitiated>
 */
class RegisterCoreInboundSources implements CanHandle
{
    protected GenericCommerceSourceFactory $sources;
    protected ShopifySourceDefinition $shopify;

    public function __construct(
        GenericCommerceSourceFactory $sources,
        ShopifySourceDefinition      $shopify
    ) {
        $this->sources = $sources;
        $this->shopify = $shopify;
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        /** @var InboundSourceRegistryInitiated $event */
        $this->register($event, $this->shopify->definition());
    }

    /**
     * Registers a generic commerce source for a definition, keyed by its slug.
     *
     * @param InboundSourceRegistryInitiated $event The registry event.
     * @param SourceDefinition $definition The integration recipe.
     * @return void
     */
    protected function register(InboundSourceRegistryInitiated $event, SourceDefinition $definition): void
    {
        $event->addSource($definition->getSlug(), fn() => $this->sources->create($definition));
    }
}
