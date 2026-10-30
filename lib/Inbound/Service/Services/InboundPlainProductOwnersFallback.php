<?php

namespace Siren\Inbound\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\EventForwarding\Core\Services\PlainProductOwnersFallback;

/**
 * An inbound source's plain product owners count only while at most one
 * Property is connected to the source.
 *
 * Owners kept under `shopify_product` were the source's for the whole org.
 * While the source is on one Property every sale of it is that Property's,
 * so they count there. Once a second Property connects, nothing says which
 * store they belong to, and counting them would pay them on both. The
 * product-owner stamping on sale lines follows the same rule
 * ({@see ProductOwnershipService}). Every other source keeps the default.
 */
class InboundPlainProductOwnersFallback extends PlainProductOwnersFallback
{
    public function __construct(
        protected InboundSourceProviderService $sources,
        protected InboundConnectionService $connections,
        protected LoggerStrategy $logger
    ) {
    }

    public function allows(string $source, int $propertyId): bool
    {
        if (!in_array($source, $this->sources->getSlugs(), true)) {
            return true;
        }

        try {
            $connected = $this->connections->connectedPropertyIds($source);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return false;
        }

        return $connected === [] || $connected === [$propertyId];
    }
}
