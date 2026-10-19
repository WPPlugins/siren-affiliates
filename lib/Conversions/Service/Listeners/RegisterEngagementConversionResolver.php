<?php

namespace Siren\Conversions\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Events\EngagementResolverRegistryInitiated;
use Siren\Engagements\Core\Models\Engagement;

/**
 * Lets an engagement say which conversion it led to.
 *
 * The link is stored on the conversion, which points at its engagement. The
 * engagement screens show it the other way round, so this resolver looks the
 * conversion up by engagement id. It lives with conversions because
 * conversions already depend on engagements, and not the reverse.
 *
 * @implements CanHandle<EngagementResolverRegistryInitiated>
 */
class RegisterEngagementConversionResolver implements CanHandle
{
    public function __construct(protected ConversionDatastore $conversions)
    {
    }

    /**
     * @param EngagementResolverRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $cache = [];

        // The newest conversion wins when an engagement has more than one,
        // which a renewal produces. Deleted conversions do not count.
        $event->addResolver('conversionId', function (Engagement $engagement) use (&$cache) {
            $id = $engagement->getId();

            if (!array_key_exists($id, $cache)) {
                $cache[$id] = $this->findConversionId($id);
            }

            return $cache[$id];
        });
    }

    protected function findConversionId(int $engagementId): ?int
    {
        try {
            /** @var Conversion[] $conversions */
            $conversions = $this->conversions->where(
                [[
                    'type' => 'AND',
                    'clauses' => [
                        ['column' => 'engagementId', 'operator' => '=', 'value' => $engagementId],
                        ['column' => 'status', 'operator' => '!=', 'value' => 'deleted'],
                    ],
                ]],
                1,
                null,
                'id',
                'DESC'
            );
        } catch (RecordNotFoundException | DatastoreErrorException $e) {
            return null;
        }

        $conversion = $conversions[0] ?? null;

        return $conversion?->getId();
    }
}
