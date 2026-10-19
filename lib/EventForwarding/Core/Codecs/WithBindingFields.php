<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\EventForwarding\Core\Exceptions\InvalidEventPayloadException;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\EventForwarding\Core\Services\WirePayloadReader;
use Siren\Mappings\Core\Models\Mapping;

/**
 * Reads the `bindingId` and `bindingType` pair that names the platform record
 * an event came from, such as a WooCommerce order or a Gravity Forms entry.
 */
trait WithBindingFields
{
    /** The longest source name accepted, such as `wc` or `gf`. */
    public const SOURCE_MAX_LENGTH = 255;

    /**
     * Reads the binding, with the type qualified by the Property it came
     * from when there is one (see {@see ForwardedBinding}).
     *
     * @return array{0: string|null, 1: string|null} The binding id and type, both set or both null.
     * @throws InvalidEventPayloadException
     */
    protected function readBinding(WirePayloadReader $reader, ?int $propertyId): array
    {
        $bindingId = $reader->nullableIdentifier('bindingId', Mapping::EXTERNAL_ID_MAX_LENGTH);
        $bindingType = $reader->nullableText('bindingType', ForwardedBinding::TYPE_MAX_LENGTH);

        if (($bindingId === null) !== ($bindingType === null)) {
            throw $reader->failure('bindingId', 'and bindingType must both be set or both be null');
        }

        return [$bindingId, $bindingType === null ? null : ForwardedBinding::qualify($bindingType, $propertyId)];
    }

    /**
     * The dedupe key of an event that names its platform record, or null
     * when it names none.
     */
    protected function bindingKey(?string $bindingType, int|string|null $bindingId): ?string
    {
        if ($bindingType === null || $bindingType === '' || $bindingId === null || $bindingId === '') {
            return null;
        }

        return 'binding:' . $bindingType . ':' . $bindingId;
    }
}
