<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\Inbound\Service\Services\ProductOwnerCatalogService;
use Siren\Mappings\Core\Events\CollaboratorLinkCreated;
use Siren\Mappings\Core\Events\CollaboratorLinksRemoved;
use Siren\Properties\Core\Events\ProductOwnersChanged;

/**
 * A product owner added or taken off through the mapping routes shows in
 * activity, as one changed on the Product owners screen does.
 *
 * A connected WordPress site's product panels write owners in Siren Cloud
 * through `POST` and `DELETE /mappings`, and Cloud stores them as
 * `{platform}_product@property:{N}`. The routes say what they wrote
 * ({@see CollaboratorLinkCreated}, {@see CollaboratorLinksRemoved}). This
 * turns a product owner among them into {@see ProductOwnersChanged}, one for
 * each product, so the notes land in each collaborator's and the Property's
 * activity. Every other kind of link is left alone.
 *
 * @implements CanHandle<CollaboratorLinkCreated|CollaboratorLinksRemoved>
 */
class AnnounceProductOwnersWrittenThroughApi implements CanHandle
{
    public function __construct(
        protected ProductOwnerCatalogService $catalog
    ) {
    }

    /**
     * @param CollaboratorLinkCreated|CollaboratorLinksRemoved $event
     */
    public function handle(Event $event): void
    {
        if ($event instanceof CollaboratorLinkCreated) {
            $source = self::sourceOf($event->externalType);

            if ($source !== null) {
                $this->catalog->announceOwnerChange($source, $event->externalId, [$event->collaboratorId], []);
            }

            return;
        }

        /** @var array<string, array{source: string, productId: string, removed: array<int, int>}> $products */
        $products = [];

        foreach ($event->links as $link) {
            $source = self::sourceOf($link['externalType']);

            if ($source === null) {
                continue;
            }

            $key = $source . "\n" . $link['externalId'];
            $products[$key] ??= ['source' => $source, 'productId' => $link['externalId'], 'removed' => []];
            $products[$key]['removed'][$link['collaboratorId']] = $link['collaboratorId'];
        }

        foreach ($products as $product) {
            $this->catalog->announceOwnerChange($product['source'], $product['productId'], [], array_values($product['removed']));
        }
    }

    /**
     * The product source a link type names, such as `wc@property:5` for
     * `wc_product@property:5`, or null when the type is not a product
     * owner's on an integration that has owners.
     */
    public static function sourceOf(string $externalType): ?string
    {
        $plain = ForwardedBinding::unqualify($externalType);

        if (!str_ends_with($plain, '_product')) {
            return null;
        }

        $platform = substr($plain, 0, -strlen('_product'));

        if (!ProductOwnerCatalogService::hasOwners($platform)) {
            return null;
        }

        return ForwardedBinding::qualify($platform, ForwardedBinding::propertyOf($externalType));
    }
}
