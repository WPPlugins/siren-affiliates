<?php

namespace Siren\Inbound\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Engagements\Core\Services\EngagementExpiryService;
use Siren\Opportunities\Core\Locators\OpportunityFromCookie;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;

/**
 * How many days the website tracking script keeps a visitor's visit token.
 *
 * On WordPress the opportunity cookie lives for 400 days, and each program's
 * own expiration decides how long a referral counts: an engagement older
 * than its program's expiration stops earning, however old the cookie is. A
 * script that dropped the token after a fixed 30 days cut a 90-day program
 * short without saying so.
 *
 * The script keeps the token as long as the longest-lived active program can
 * still pay on it, so the programs decide, as they do on WordPress:
 *
 * - The longest expiration among the org's active programs, rounded up to
 *   whole days.
 * - When an active program never expires, {@see self::NO_EXPIRY_DAYS} days.
 *   That is the longest a browser keeps a cookie, and the same lifetime as
 *   the opportunity cookie.
 * - With no active program, {@see self::DEFAULT_DAYS} days, the window the
 *   script always used.
 *
 * @see \Siren\Engagements\Core\Services\EngagementExpiryService
 * @see \Siren\Opportunities\Core\Locators\OpportunityFromCookie::setOpportunityId()
 */
class StorefrontAttributionWindow
{
    /** The window when the org has no active program. */
    public const DEFAULT_DAYS = 30;

    /** The window when an active program never expires: the longest a browser keeps a cookie. */
    public const NO_EXPIRY_DAYS = OpportunityFromCookie::LIFETIME_DAYS;

    public function __construct(
        protected ProgramDatastore $programs,
        protected EngagementExpiryService $expiry,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * The number of days the tracking script keeps a visit token.
     */
    public function days(): int
    {
        try {
            /** @var Program[] $active */
            $active = $this->programs->andWhere([
                ['column' => 'status', 'operator' => '=', 'value' => 'active'],
            ]);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return self::DEFAULT_DAYS;
        }

        if ($active === []) {
            return self::DEFAULT_DAYS;
        }

        $longest = 0;

        try {
            foreach ($active as $program) {
                $seconds = $this->expiry->getExpirationSeconds($program->getId());

                if ($seconds === null) {
                    return self::NO_EXPIRY_DAYS;
                }

                $longest = max($longest, $seconds);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return self::DEFAULT_DAYS;
        }

        return max(1, min(self::NO_EXPIRY_DAYS, (int) ceil($longest / 86400)));
    }
}
