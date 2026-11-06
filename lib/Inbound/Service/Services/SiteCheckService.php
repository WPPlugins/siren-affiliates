<?php

namespace Siren\Inbound\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Core\Interfaces\UnitOfWork;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\Inbound\Core\Datastores\SiteCheck\Interfaces\SiteCheckDatastore;
use Siren\Inbound\Core\Interfaces\SiteCheckVisits;
use Siren\Inbound\Core\Models\SiteCheck;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Opportunities\Service\Services\VisitOpportunityReservation;
use Siren\Transactions\Core\Services\TestSaleContext;

/**
 * Makes one-time check codes and records the visits that use them.
 *
 * A check proves a merchant's site runs Siren's code without a purchase.
 * Setup opens the site with a check code as the referral code. Whatever runs
 * there, the tracking line, the Shopify pixel, the WordPress connector or the
 * merchant's own API code, passes the code to Siren as it would a
 * collaborator's. The storefront visit route and the event route hand a check
 * code here before any collaborator lookup, so a check code never credits
 * anyone.
 *
 * A check visit opens an opportunity inside the test sale context
 * ({@see TestSaleContext}), with no engagement and no engine work. So it is
 * not metered, nothing leaves Siren, the visitor's own opportunity is left
 * alone, and "Delete test data" removes it. The Property that opened the
 * opportunity is read back from its `created@property` record, which is how
 * Siren already notes which store opened an opportunity.
 *
 * A code works for {@see self::LIFETIME_SECONDS} and at most
 * {@see self::MAX_USES} visits.
 */
class SiteCheckService implements SiteCheckVisits
{
    /** How long a code works, in seconds. */
    public const LIFETIME_SECONDS = 1800;

    /** How many visits one code may record. */
    public const MAX_USES = 5;

    /** How many days a site keeps the visit token a check hands back. The tracker accepts no less. */
    public const TOKEN_DAYS = 1;

    public function __construct(
        protected SiteCheckDatastore $checks,
        protected VisitOpportunityReservation $reservations,
        protected TestSaleContext $testSales,
        protected UnitOfWork $unitOfWork,
        protected MappingDatastore $mappings
    ) {
    }

    /**
     * Makes a new check code for a Property.
     *
     * @param int|null $propertyId The Property being checked, or null for the whole org.
     * @param string|null $integration What setup is checking, such as `shopify` or `wordpress`.
     * @throws DatastoreErrorException When the code could not be saved.
     */
    public function issue(?int $propertyId, ?string $integration = null): SiteCheck
    {
        $now = $this->now();

        for ($attempt = 0; ; $attempt++) {
            try {
                /** @var SiteCheck $check */
                $check = $this->checks->create([
                    'code' => SiteCheck::CODE_PREFIX . bin2hex(random_bytes(12)),
                    'propertyId' => $propertyId,
                    'integration' => $integration === null ? null : substr($integration, 0, 32),
                    'createdAt' => $now,
                    'expiresAt' => $now + self::LIFETIME_SECONDS,
                    'uses' => 0,
                ]);

                return $check;
            } catch (DuplicateEntryException $e) {
                if ($attempt >= 2) {
                    throw new DatastoreErrorException('A check code could not be made.', 0, $e);
                }
            }
        }
    }

    /**
     * The check with this code in the current org, or null.
     *
     * @throws DatastoreErrorException
     */
    public function find(string $code): ?SiteCheck
    {
        $code = strtolower(trim($code));

        if (!SiteCheck::isCheckCode($code)) {
            return null;
        }

        /** @var SiteCheck[] $found */
        $found = $this->checks->andWhere([
            ['column' => 'code', 'operator' => '=', 'value' => $code],
        ], 1);

        return $found[0] ?? null;
    }

    /**
     * Whether a check can still record a visit.
     */
    public function isUsable(SiteCheck $check): bool
    {
        return $check->getExpiresAt() > $this->now() && $check->getUses() < self::MAX_USES;
    }

    /** @inheritDoc */
    public function recordVisit(string $code, string $via, ?string $source, ?string $origin): ?int
    {
        $check = $this->find(SiteCheck::codeOfReference($code));

        if ($check === null || !$this->isUsable($check)) {
            return null;
        }

        // A new opportunity every time: inside the test context the locators
        // ignore the visitor's cookie and header.
        $opportunityId = $this->testSales->run(
            fn(): int => $this->unitOfWork->run(fn(): int => $this->reservations->reserve(null))
        );

        $this->checks->update($check->getId(), [
            'uses' => $check->getUses() + 1,
            'seenAt' => $this->now(),
            'seenVia' => $via,
            'seenSource' => $source === null ? null : substr($source, 0, 64),
            'seenOrigin' => self::normalizeOrigin($origin),
            'opportunityId' => $opportunityId,
            'seenPropertyId' => $this->openingPropertyOf($opportunityId),
        ]);

        return $opportunityId;
    }

    /**
     * Forgets the checks whose test opportunities were deleted.
     *
     * @param list<int> $opportunityIds
     * @throws DatastoreErrorException
     */
    public function forgetOpportunities(array $opportunityIds): void
    {
        foreach ($opportunityIds as $opportunityId) {
            /** @var SiteCheck[] $checks */
            $checks = $this->checks->andWhere([
                ['column' => 'opportunityId', 'operator' => '=', 'value' => $opportunityId],
            ]);

            foreach ($checks as $check) {
                $this->checks->delete($check->getId());
            }
        }
    }

    /**
     * A page origin cut down to scheme, host and port, or null.
     *
     * Browsers send `null` for an opaque origin, which names no site.
     */
    public static function normalizeOrigin(?string $origin): ?string
    {
        if ($origin === null) {
            return null;
        }

        $parts = parse_url(trim($origin));

        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);

        if ($scheme !== 'https' && $scheme !== 'http') {
            return null;
        }

        $origin = $scheme . '://' . strtolower($parts['host']) . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');

        return strlen($origin) <= 255 ? $origin : null;
    }

    /**
     * The Property noted as having opened an opportunity, or null.
     *
     * @throws DatastoreErrorException
     */
    protected function openingPropertyOf(int $opportunityId): ?int
    {
        /** @var Mapping[] $records */
        $records = $this->mappings->andWhere([
            ['column' => 'localType', 'operator' => '=', 'value' => Opportunity::MAPPING_LOCAL_TYPE],
            ['column' => 'localId', 'operator' => '=', 'value' => $opportunityId],
            ['column' => 'externalType', 'operator' => 'LIKE', 'value' => ForwardedBinding::CREATED_TYPE . ForwardedBinding::PROPERTY_SEPARATOR . '%'],
        ], 1);

        return $records === [] ? null : ForwardedBinding::propertyOf($records[0]->getExternalType());
    }

    /**
     * The time now, in Unix seconds.
     */
    protected function now(): int
    {
        return time();
    }
}
