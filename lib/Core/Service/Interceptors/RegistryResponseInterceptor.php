<?php

namespace Siren\Core\Service\Interceptors;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Interceptor;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Core\Core\Interfaces\HasProvidedWalkerCapabilities;
use Siren\Core\Core\Interfaces\HasRequiredArgs;
use Siren\Core\Core\Interfaces\HasSupportedIncentives;
use Siren\Core\Core\Interfaces\RequiresWalkerCapabilities;

/**
 * Transforms registry items into the standard options response format.
 *
 * Controllers return raw registry items from storage services. This interceptor
 * formats them as:
 * {
 *   "options": [
 *     { "id": "itemId", "name": "Item Name" },
 *     ...
 *   ]
 * }
 *
 * Handles both static and instance methods for getId and getName/getLabel.
 *
 * A route whose options need more than the standard fields passes a
 * function that returns them for one item. They are added after the
 * standard fields and never replace one. A null value is left out, and
 * false is kept.
 *
 * @see \Siren\Core\Service\Interfaces\RegistryController
 */
class RegistryResponseInterceptor implements Interceptor
{
    /**
     * @param (\Closure(object): array<string, mixed>)|null $extraFields The route's own fields for one item.
     */
    public function __construct(protected ?\Closure $extraFields = null)
    {
    }

    /**
     * Processes the response and transforms registry items into options format.
     *
     * @param Request $request The HTTP request
     * @param Response $response The response containing registry items as JSON
     * @return void
     */
    public function process(Request $request, Response $response): void
    {
        $items = $response->getJson();

        if (!is_array($items)) {
            return;
        }

        $options = Arr::map(array_values($items), fn($item) => array_filter([
            'id' => $this->extractId($item),
            'name' => $this->extractName($item),
            'description' => $this->extractDescription($item),
            'supportedIncentives' => $this->extractSupportedIncentives($item),
            'requiredArgs' => $this->extractRequiredArgs($item),
            'requiredWalkerCapabilities' => $this->extractRequiredWalkerCapabilities($item),
            'providedWalkerCapabilities' => $this->extractProvidedWalkerCapabilities($item),
            'archived' => $this->extractArchived($item),
        ] + ($this->extraFields === null ? [] : ($this->extraFields)($item)), fn($v) => $v !== null));

        $response->setJson(['options' => $options]);
    }

    /**
     * Extracts the ID from a registry item.
     *
     * Tries static getId() first, then instance getId().
     *
     * @param object $item The registry item
     * @return string The item's ID
     */
    private function extractId(object $item): string
    {
        // Try static method first (most common pattern)
        if (method_exists($item, 'getId')) {
            $reflection = new \ReflectionMethod($item, 'getId');
            if ($reflection->isStatic()) {
                return $item::getId();
            }

            return $item->getId();
        }

        return '';
    }

    /**
     * Extracts the display name from a registry item.
     *
     * Tries getName() (static then instance), then getLabel() for models like ConversionType.
     *
     * @param object $item The registry item
     * @return string The item's display name
     */
    private function extractName(object $item): string
    {
        // Try getName (most common pattern)
        if (method_exists($item, 'getName')) {
            $reflection = new \ReflectionMethod($item, 'getName');
            if ($reflection->isStatic()) {
                return $item::getName();
            }

            return $item->getName();
        }

        // Fallback to getLabel for ConversionType
        if (method_exists($item, 'getLabel')) {
            return $item->getLabel();
        }

        return '';
    }

    /**
     * True for an item that was archived, such as one of an org's own events.
     * Left out otherwise, so most options don't carry it.
     */
    private function extractArchived(object $item): ?bool
    {
        if (!method_exists($item, 'isArchived') || (new \ReflectionMethod($item, 'isArchived'))->isStatic()) {
            return null;
        }

        return $item->isArchived() === true ? true : null;
    }

    /**
     * Extracts the description from a registry item, if available.
     *
     * Tries getDescription() (static then instance).
     *
     * @param object $item The registry item
     * @return string|null The item's description, or null if none exists
     */
    private function extractDescription(object $item): ?string
    {
        if (method_exists($item, 'getDescription')) {
            $reflection = new \ReflectionMethod($item, 'getDescription');
            if ($reflection->isStatic()) {
                return $item::getDescription();
            }

            return $item->getDescription();
        }

        return null;
    }

    /**
     * Extracts supported incentive type ids when the registry item
     * implements {@see HasSupportedIncentives}. Used by ConversionType to
     * indicate which incentive types it supports — the conversion-type
     * picker filters by the program's selected incentive.
     *
     * @return string[]|null The list of supported incentive type ids, or
     *         null if the item doesn't declare any.
     */
    private function extractSupportedIncentives(object $item): ?array
    {
        if ($item instanceof HasSupportedIncentives) {
            return $item->getSupportedIncentives();
        }

        return null;
    }

    /**
     * Extracts required arg keys when the registry item implements
     * {@see HasRequiredArgs}. Calculation strategies use this — the
     * picker on the program/distributor edit screens uses the list to
     * render the right per-arg input fields.
     *
     * @return string[]|null The list of required arg keys, or null if
     *         the item doesn't declare any.
     */
    private function extractRequiredArgs(object $item): ?array
    {
        if ($item instanceof HasRequiredArgs) {
            return $item->getRequiredArgs();
        }

        return null;
    }

    /**
     * Engagement calc strategies that need particular walker-step
     * capabilities (e.g. cascade calcs need `HAS_LAYER`) advertise
     * them here so the program-edit picker can filter incompatible
     * calc/structure combos at config time. Symmetric with
     * {@see extractProvidedWalkerCapabilities()} on the producer side.
     *
     * @return string[]|null Capability ids, or null when the calc
     *         doesn't declare any requirements (works against any
     *         structure).
     */
    private function extractRequiredWalkerCapabilities(object $item): ?array
    {
        if ($item instanceof RequiresWalkerCapabilities) {
            return $item->getRequiredWalkerCapabilities();
        }

        return null;
    }

    /**
     * Structure resolvers expose what their directional walker steps
     * carry so the picker can match against calc requirements. Reads
     * the resolver's `getProvidedWalkerCapabilities()` directly —
     * capabilities are intrinsic to the resolver type, not to any
     * specific structure instance, so no member content or
     * synthetic-instance trickery is required.
     *
     * @return string[]|null
     */
    private function extractProvidedWalkerCapabilities(object $item): ?array
    {
        if ($item instanceof HasProvidedWalkerCapabilities) {
            return $item->getProvidedWalkerCapabilities();
        }

        return null;
    }
}
