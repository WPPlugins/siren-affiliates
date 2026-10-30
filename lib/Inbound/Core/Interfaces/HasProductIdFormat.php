<?php

namespace Siren\Inbound\Core\Interfaces;

use Siren\Mappings\Core\Enums\ProductIdFormat;

/**
 * An inbound source that says what shape its platform's product ids have,
 * so a product owner set by id is refused when the id could never match a
 * sale. A source that does not say takes any text.
 *
 * @see \Siren\Inbound\Service\Services\ProductOwnerCatalogService::productIdFormat()
 */
interface HasProductIdFormat
{
    public function getProductIdFormat(): ProductIdFormat;
}
