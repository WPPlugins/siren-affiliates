<?php

namespace Siren\WordPress\Integration\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Opportunities\Core\Events\OpportunityResolverRegistryInitiated;
use Siren\Opportunities\Core\Models\Opportunity;

/**
 * Overrides the core `displayLabel` opportunity resolver with a WordPress-resolved customer
 * label.
 *
 * Identity resolution deliberately stays in the WordPress layer: the buyer's name/email lives on
 * the WP site, is read transiently here for display, and is never persisted into Siren (which
 * keeps opportunities PII-free). Walks the opportunity's user mapping
 * (localType=opportunity, externalType=user) → WP user → display name (email fallback), and
 * falls back to the core "Customer #<id>" when there's no mapped user or it no longer exists.
 *
 * Last-writer-wins: the WordPress integration loads after Core, so this resolver replaces the
 * core fallback whenever the WP integration is present — the same override mechanism the Plus
 * tier uses for collaborator resolvers.
 *
 * @implements CanHandle<OpportunityResolverRegistryInitiated>
 */
class RegisterWordPressOpportunityResolvers implements CanHandle
{
    public const USER_EXTERNAL_TYPE = 'user';

    public function __construct(
        protected MappingDatastore $mappings,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof OpportunityResolverRegistryInitiated) {
            return;
        }

        $event->addResolver('displayLabel', function (Opportunity $opportunity) {
            $fallback = 'Customer #' . $opportunity->getId();

            $userId = $this->resolveUserId($opportunity->getId());
            if ($userId === null) {
                return $fallback;
            }

            $user = get_userdata($userId);
            if (!$user) {
                return $fallback;
            }

            $label = $user->display_name !== '' ? $user->display_name : $user->user_email;

            return is_string($label) && $label !== '' ? $label : $fallback;
        });
    }

    /**
     * Resolve the WP user id mapped to an opportunity, or null when there's no user mapping.
     */
    protected function resolveUserId(int $opportunityId): ?int
    {
        try {
            $mapping = $this->mappings->getByLocalId(
                $opportunityId,
                Opportunity::MAPPING_LOCAL_TYPE,
                self::USER_EXTERNAL_TYPE
            );
        } catch (RecordNotFoundException $e) {
            return null;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return null;
        }

        $externalId = (int) $mapping->getExternalId();

        return $externalId > 0 ? $externalId : null;
    }
}
