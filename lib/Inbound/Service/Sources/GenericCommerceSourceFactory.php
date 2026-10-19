<?php

namespace Siren\Inbound\Service\Sources;

use Siren\Inbound\Core\Interfaces\CommerceMappingService;
use Siren\Inbound\Core\Models\SourceDefinition;
use Siren\Inbound\Core\Support\JsonPathReader;
use Siren\Inbound\Service\Services\ProductOwnershipService;
use Siren\Inbound\Service\Services\StorefrontAttributionService;
use Siren\Inbound\Service\Signature\SignatureVerifierFactory;

/**
 * Builds a {@see GenericCommerceSource} from a {@see SourceDefinition}.
 *
 * A generic source needs a definition plus three shared collaborators (the
 * commerce engine, the verifier factory, the path reader). Those collaborators
 * are the same for every source, so this factory holds them and stamps out a
 * source per recipe — letting {@see \Siren\Inbound\Service\Listeners\RegisterCoreInboundSources}
 * register sources without knowing how one is wired.
 */
class GenericCommerceSourceFactory
{
    protected CommerceMappingService $commerce;
    protected SignatureVerifierFactory $verifiers;
    protected JsonPathReader $reader;
    protected ?StorefrontAttributionService $storefront;
    protected ?ProductOwnershipService $owners;

    /**
     * @param CommerceMappingService $commerce The shared commerce engine.
     * @param SignatureVerifierFactory $verifiers Signature verifiers by scheme.
     * @param JsonPathReader $reader The payload path reader.
     * @param StorefrontAttributionService|null $storefront The order-claim and landing-page carriers. The container always supplies it.
     * @param ProductOwnershipService|null $owners Who owns the products an order sold. The container always supplies it.
     */
    public function __construct(
        CommerceMappingService        $commerce,
        SignatureVerifierFactory      $verifiers,
        JsonPathReader                $reader,
        ?StorefrontAttributionService $storefront = null,
        ?ProductOwnershipService      $owners = null
    ) {
        $this->owners = $owners;
        $this->storefront = $storefront;
        $this->commerce = $commerce;
        $this->verifiers = $verifiers;
        $this->reader = $reader;
    }

    /**
     * Creates a generic commerce source for a definition.
     *
     * @param SourceDefinition $definition The integration recipe.
     * @return GenericCommerceSource
     */
    public function create(SourceDefinition $definition): GenericCommerceSource
    {
        return new GenericCommerceSource(
            $definition,
            $this->commerce,
            $this->verifiers,
            $this->reader,
            $this->storefront,
            null,
            null,
            $this->owners
        );
    }
}
