<?php

namespace Siren\Customers\Service\Sources;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Customers\Core\Interfaces\CustomerDataSource;
use Siren\Customers\Core\Models\CustomerDataItem;
use Siren\Customers\Core\Models\CustomerDataSubject;
use Siren\Customers\Core\Models\CustomerErasureOutcome;
use Siren\Customers\Service\Services\CustomerSubjectResolver;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Opportunities\Core\Models\Opportunity;

/**
 * The mapping rows that tie a shopper's opportunities to the outside world:
 * the store's ids for the shopper, the collaborators linked to them for
 * life, the store that opened each opportunity, order claims, and the
 * records of opportunities merged into them.
 *
 * Erasure removes every one of them, so nothing leads from a store id, an
 * order or a collaborator back to the shopper's opportunities. A
 * collaborator linked for life stops earning from the shopper's later sales.
 */
class OpportunityIdentifiersSource implements CustomerDataSource
{
    /**
     * The external type of a lifetime link between an opportunity and a
     * collaborator. Written out, because the class that owns it ships only
     * in the paid editions.
     *
     * @see \Siren\Plus\Core\Engagements\TriggerStrategies\OpportunityBoundToCollaborator::COLLABORATOR_EXTERNAL_TYPE
     */
    public const COLLABORATOR_TYPE = 'collaborator';

    /**
     * The export item that says the shopper is linked to a partner. The
     * customer records say the same while both are kept, and one item with
     * one id is listed once.
     */
    public const PARTNER_ITEM_ID = 'partner-links';

    public function __construct(protected MappingDatastore $mappings)
    {
    }

    public static function getId(): string
    {
        return 'opportunity-identifiers';
    }

    /**
     * @throws DatastoreErrorException
     */
    public function export(CustomerDataSubject $subject): array
    {
        $items = [];
        $linked = 0;

        foreach ($this->rowsOf($subject) as $row) {
            $type = $row->getExternalType();

            if ($type === self::COLLABORATOR_TYPE) {
                $linked++;
                continue;
            }

            if (!CustomerSubjectResolver::namesShopper($type)) {
                continue;
            }

            $items[] = new CustomerDataItem(
                'siren-customer-identifiers',
                'Referral program: store identifiers',
                'identifier-' . $row->getLocalId() . '-' . md5($type . '|' . $row->getExternalId()),
                [
                    'Kind' => self::describe($type),
                    'Store identifier' => (string) $row->getExternalId(),
                    'Activity record' => (string) $row->getLocalId(),
                ]
            );
        }

        if ($linked > 0) {
            // Who the partner is stays out of the export: that is the
            // partner's own data.
            $items[] = new CustomerDataItem(
                'siren-customer-partners',
                'Referral program: partners',
                self::PARTNER_ITEM_ID,
                ['Linked to a partner of this store' => 'Yes']
            );
        }

        return $items;
    }

    public function erase(CustomerDataSubject $subject): CustomerErasureOutcome
    {
        try {
            $rows = $this->rowsOf($subject);
            $collaborators = [];

            foreach ($rows as $row) {
                if ($row->getExternalType() === self::COLLABORATOR_TYPE && (int) $row->getExternalId() > 0) {
                    $collaborators[] = (int) $row->getExternalId();
                }
            }

            foreach (array_chunk($subject->getOpportunityIds(), 100) as $chunk) {
                /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses) */
                $this->mappings->deleteWhere([
                    ['column' => 'localType', 'operator' => '=', 'value' => Opportunity::MAPPING_LOCAL_TYPE],
                    ['column' => 'localId', 'operator' => 'IN', 'value' => $chunk],
                ]);
            }
        } catch (DatastoreErrorException $e) {
            return CustomerErasureOutcome::failure('Siren could not remove the store identifiers that lead to this customer. Send the request again to finish it.');
        }

        return new CustomerErasureOutcome(count($rows), 0, [], array_values(array_unique($collaborators)));
    }

    /**
     * A plain name for an identifier's type, without its Property qualifier.
     */
    public static function describe(string $type): string
    {
        $base = strtolower(explode('@', $type, 2)[0]);

        return match (true) {
            $base === 'user', $base === 'wordpress_user' => 'Account on this site',
            str_ends_with($base, '_customer') => 'Customer id at ' . self::integrationName(substr($base, 0, -strlen('_customer'))),
            default => $base,
        };
    }

    /**
     * The name a shopper knows an integration by.
     */
    public static function integrationName(string $integration): string
    {
        $integration = strtolower(trim($integration));

        return match ($integration) {
            'wc', 'woocommerce' => 'WooCommerce',
            'edd' => 'Easy Digital Downloads',
            'llms', 'lifterlms' => 'LifterLMS',
            'nc', 'northcommerce', 'north_commerce' => 'North Commerce',
            'stripe' => 'Stripe',
            'shopify' => 'Shopify',
            'wp', 'wordpress' => 'WordPress',
            default => ucwords(str_replace(['_', '-'], ' ', $integration)),
        };
    }

    /**
     * @return list<Mapping>
     * @throws DatastoreErrorException
     */
    protected function rowsOf(CustomerDataSubject $subject): array
    {
        $rows = [];

        foreach (array_chunk($subject->getOpportunityIds(), 100) as $chunk) {
            /** @var list<Mapping> $found */
            $found = $this->mappings->andWhere([
                ['column' => 'localType', 'operator' => '=', 'value' => Opportunity::MAPPING_LOCAL_TYPE],
                ['column' => 'localId', 'operator' => 'IN', 'value' => $chunk],
            ]);

            $rows = array_merge($rows, $found);
        }

        return $rows;
    }
}
