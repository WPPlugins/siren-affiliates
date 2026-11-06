<?php

namespace Siren\Engagements\Core\Services;

use DateInterval;
use DateTime;
use DateTimeInterface;
use Exception;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Incentives\Core\Interfaces\IncentiveConfigDatastore;

/**
 * Decides which engagements have outlived the expiry a merchant set on their
 * program.
 *
 * Where the expiry lives:
 * - The program edit screen and the recipe importer keep it in the
 *   incentive config `expirationTime`, in seconds.
 * - The pre-React program screen kept it in the `program` config
 *   `expirationTime`, also in seconds. Sites that saved a program there and
 *   never saved it again still hold only that row, so it is the fallback.
 * - The program API and the recipe exporter read it through this service,
 *   so they report the same expiry the engine enforces.
 *
 * An active engagement whose last activity is older than the expiry has
 * expired.
 *
 * One grace window for expiries from before enforcement:
 * Before 3.6.256 an expiry saved under the incentive key was never
 * enforced, so a store that updates may hold engagements long past it. A program whose expiry existed
 * when enforcement began carries a grace record (`program` config
 * `expirationGraceUntil`, a Unix timestamp), and nothing on it ends before
 * then. WordPress writes it from an upgrade routine, Siren Cloud on the first
 * boot after the deploy. An expiry saved after that has no record and ends
 * engagements from the start.
 *
 * @see \Siren\Programs\Service\Services\ExpiryGrace
 */
class EngagementExpiryService
{
    public const EXPIRATION_KEY = 'expirationTime';
    public const LEGACY_CONFIG_TYPE = 'program';
    public const GRACE_CONFIG_TYPE = 'program';
    public const GRACE_KEY = 'expirationGraceUntil';

    public function __construct(
        protected IncentiveConfigDatastore $incentiveConfigs,
        protected ConfigDatastore $configs,
        protected EngagementDatastore $engagements,
        protected DateFormatterService $dateFormatter,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * The program's engagement expiry in seconds, or null when it has none.
     */
    public function getExpirationSeconds(int $programId): ?int
    {
        $seconds = $this->toPositiveInt($this->incentiveConfigs->getConfig($programId, self::EXPIRATION_KEY));

        if ($seconds !== null) {
            return $seconds;
        }

        return $this->toPositiveInt(
            $this->configs->getConfigValue(self::LEGACY_CONFIG_TYPE, (string) $programId, self::EXPIRATION_KEY)
        );
    }

    /**
     * Until when the program's expiry ends nothing, as a Unix timestamp, or
     * null when it has no grace window.
     */
    public function getGraceUntil(int $programId): ?int
    {
        return $this->toPositiveInt(
            $this->configs->getConfigValue(self::GRACE_CONFIG_TYPE, (string) $programId, self::GRACE_KEY)
        );
    }

    /**
     * Gives the program's expiry one window, from the given moment, before it
     * ends any engagement. Does nothing when the program already has a grace
     * record, or has no expiry under the incentive key. An expiry only in the
     * legacy `program` row was the one earlier versions read, so it was
     * enforced all along and gets no window.
     *
     * @return int|null When the window ends, or null when none was given.
     * @throws DatastoreErrorException
     */
    public function startGrace(int $programId, DateTimeInterface $from): ?int
    {
        $seconds = $this->toPositiveInt($this->incentiveConfigs->getConfig($programId, self::EXPIRATION_KEY));

        if ($seconds === null || $this->getGraceUntil($programId) !== null) {
            return null;
        }

        $until = $from->getTimestamp() + $seconds;
        $this->configs->setConfig(self::GRACE_CONFIG_TYPE, (string) $programId, self::GRACE_KEY, (string) $until);

        return $until;
    }

    /**
     * Removes the legacy `program` expiry row so the incentive config is the
     * only place the program's expiry lives.
     */
    public function clearLegacyExpiration(int $programId): void
    {
        try {
            $this->configs->deleteConfig(self::LEGACY_CONFIG_TYPE, (string) $programId, self::EXPIRATION_KEY);
        } catch (Exception $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Active engagements on the opportunity whose last activity is older than
     * the program's expiry.
     *
     * @return Engagement[]
     */
    public function getExpiredEngagements(int $programId, int $opportunityId, DateTimeInterface $now): array
    {
        try {
            $seconds = $this->getExpirationSeconds($programId);

            if ($seconds === null) {
                return [];
            }

            // An expiry from before enforcement ends nothing inside its one
            // grace window, so engagements already past it keep earning.
            $graceUntil = $this->getGraceUntil($programId);

            if ($graceUntil !== null && $now->getTimestamp() < $graceUntil) {
                return [];
            }

            $cutoffDate = $this->dateFormatter->getDateStringOrNull($this->secondsBefore($now, $seconds));

            if ($cutoffDate === null) {
                return [];
            }

            /** @var Engagement[] $expired */
            $expired = $this->engagements->andWhere([
                ['column' => 'opportunityId', 'operator' => '=', 'value' => $opportunityId],
                ['column' => 'programId', 'operator' => '=', 'value' => $programId],
                ['column' => 'status', 'operator' => '=', 'value' => 'active'],
                ['column' => 'dateModified', 'operator' => '<=', 'value' => $cutoffDate],
            ]);

            return $expired;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }
    }

    /** Whether this engagement is past its program expiry and grace window. */
    public function isExpired(Engagement $engagement, DateTimeInterface $now): bool
    {
        $seconds = $this->getExpirationSeconds($engagement->getProgramId());
        if ($seconds === null) {
            return false;
        }

        return self::isExpiredUnder($seconds, $this->getGraceUntil($engagement->getProgramId()), $engagement, $now);
    }

    /**
     * Whether this engagement is past the given expiry and grace window, for
     * callers that read one program's settings once for many engagements.
     */
    public static function isExpiredUnder(?int $seconds, ?int $graceUntil, Engagement $engagement, DateTimeInterface $now): bool
    {
        if ($seconds === null || ($graceUntil !== null && $now->getTimestamp() < $graceUntil)) {
            return false;
        }

        return $engagement->getModifiedDate()->getTimestamp() <= $now->getTimestamp() - $seconds;
    }

    /**
     * The moment the given number of seconds before $now, in the default
     * timezone, as the engine writes dateModified.
     */
    protected function secondsBefore(DateTimeInterface $now, int $seconds): DateTime
    {
        return (new DateTime())->setTimestamp($now->getTimestamp())->sub(new DateInterval("PT{$seconds}S"));
    }

    /**
     * @param mixed $value
     */
    protected function toPositiveInt($value): ?int
    {
        if (!is_numeric($value)) {
            return null;
        }

        $int = (int) $value;

        return $int > 0 ? $int : null;
    }
}
