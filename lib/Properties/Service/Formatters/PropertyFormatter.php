<?php

namespace Siren\Properties\Service\Formatters;

use Siren\Properties\Core\Models\Adapters\PropertyAdapter;
use Siren\Properties\Core\Models\Property;

/**
 * A Property as the REST API returns it.
 *
 * A Property is a site or business location: a name, an address, a status and
 * a kind, `site` or `storefront`.
 * It has no platform. What it connects to is the list of integrations, which
 * the caller supplies. The stored `platform` column is retired and never
 * leaves the server.
 */
class PropertyFormatter
{
    public function __construct(protected PropertyAdapter $adapter)
    {
    }

    /**
     * @param list<array<string, mixed>>|null $integrations The Property's integrations, or null when the caller does not list them.
     * @return array<string, mixed>
     */
    public function toArray(Property $property, ?array $integrations = null): array
    {
        $data = $this->adapter->toArray($property);
        unset($data['platform']);

        if ($integrations !== null) {
            $data['integrations'] = $integrations;
        }

        return $data;
    }
}
