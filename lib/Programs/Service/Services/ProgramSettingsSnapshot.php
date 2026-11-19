<?php

namespace Siren\Programs\Service\Services;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Engagements\Core\Services\EngagementExpiryService;
use Siren\Configs\Core\Models\Config;
use Siren\Incentives\Core\Interfaces\IncentiveConfigDatastore;
use Siren\Notes\Core\Support\SettingEdits;
use Siren\Commerce\Adapters\FloatToIntPriceAdapter;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Commerce\Models\Amount;
use Siren\Commerce\Models\Currency;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Throwable;

/**
 * Describes a program's settings in words a merchant reads, as
 * `label => value`, so a save can be compared with what came before it.
 *
 * Only the settings listed here are read, each with a plain label and a
 * value written the way the program screen shows it: the program's own
 * fields, its reward (a commission rate, a fixed payout, the days before a
 * lead counts again), whether completed sales are approved automatically, and
 * how long an engagement lasts. A setting that is not listed is left out, so no
 * raw id, timestamp or stored list reaches a note. The lists a program keeps
 * in tables of their own, such as engagement types and filters, are not read,
 * so a change to one of them alone writes no note.
 *
 * Automatic approval and the expiry are read where a save writes them, in the
 * program's reward settings. The expiry is stored in seconds and is shown in
 * days. A program that only has an expiry from the older program screen shows
 * that one, as the program does.
 *
 * @see \Siren\Programs\Core\Events\ProgramSettingsChanged
 */
class ProgramSettingsSnapshot
{
    /**
     * The reward settings that set what a program pays. {@see ProgramTermsReader}
     * words exactly these for collaborators, so the two lists can't drift.
     */
    public const RATE_KEYS = ['transactionPercent', 'payoutPerTransaction', 'payoutPerProduct', 'payoutPerLead'];

    /** The reward settings a note names, with their plain label and how to show the value. */
    private const INCENTIVE_LABELS = [
        'transactionPercent' => ['commission rate', 'percent'],
        'payoutPerTransaction' => ['payout for each sale', 'money'],
        'payoutPerProduct' => ['payout for each product sold', 'money'],
        'payoutPerLead' => ['payout for each lead', 'money'],
        'leadRequalificationDays' => ['days before a lead counts again', 'plain'],
        'autoApprove' => ['automatic approval of completed sales', 'yesNo'],
    ];

    private const DAY = 86400;
    private const HOUR = 3600;

    public function __construct(
        protected ProgramDatastore $programs,
        protected IncentiveConfigDatastore $incentives,
        protected EngagementExpiryService $expiry,
        protected CurrencyProviderService $currencies,
        protected FloatToIntPriceAdapter $prices,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * The program's settings now, or null when they cannot be read. A save is
     * never noted from a list that could not be read, since every setting would
     * look new.
     *
     * @return array<string, string>|null
     */
    public function take(int $programId): ?array
    {
        try {
            /** @var Program $program */
            $program = $this->programs->find($programId);
            $units = $program->getUnits();
            $settings = [
                'name' => (string) $program->getName(),
                'description' => $program->getDescription(),
                'status' => SettingEdits::words((string) $program->getStatus()),
                'currency' => in_array(strtoupper(trim($units)), ['', 'CURRENCY'], true) ? 'the store currency' : $units,
                'reward type' => SettingEdits::words($program->getIncentiveType()),
                'winner rule' => SettingEdits::words($program->getIncentiveResolverType()),
                // A program with no stored approval is a program that does not approve, as
                // the engine reads it, so the first save of the default is not a change.
                'automatic approval of completed sales' => 'off',
            ];

            /** @var list<Config> $rows */
            $rows = $this->incentives->getConfigs($programId);

            foreach ($rows as $config) {
                if (!isset(self::INCENTIVE_LABELS[$config->getKey()])) {
                    continue;
                }

                [$label, $format] = self::INCENTIVE_LABELS[$config->getKey()];
                $settings[$label] = $this->format($format, $config->getValue(), $units);
            }

            $seconds = $this->expiry->getExpirationSeconds($programId);
            $settings['engagement expiration'] = $seconds === null ? '' : $this->duration($seconds);

            return $settings;
        } catch (Throwable $e) {
            $this->logger->error('Could not read program ' . $programId . ' to note its edit: ' . $e->getMessage(), ['exception' => $e]);

            return null;
        }
    }

    /**
     * @param mixed $value
     */
    protected function format(string $format, $value, string $units): string
    {
        $text = is_scalar($value) ? trim((string) $value) : '';

        if ($format === 'yesNo') {
            return in_array(strtolower($text), ['1', 'true', 'yes', 'on'], true) ? 'on' : 'off';
        }

        if ($text === '') {
            return $text;
        }

        return match ($format) {
            'percent' => SettingEdits::percent($text),
            'money' => is_numeric($text) ? $this->money((int) $text, $units) : $text,
            default => $text,
        };
    }

    /**
     * A length of time in the unit a merchant sets it in: `30 days`, `1 day`.
     * Only a time that is not a whole number of days is shown in hours or seconds.
     */
    protected function duration(int $seconds): string
    {
        [$count, $unit] = match (true) {
            $seconds % self::DAY === 0 => [intdiv($seconds, self::DAY), 'day'],
            $seconds % self::HOUR === 0 => [intdiv($seconds, self::HOUR), 'hour'],
            default => [$seconds, 'second'],
        };

        return $count . ' ' . $unit . ($count === 1 ? '' : 's');
    }

    /**
     * An amount in the program's currency, as the dashboard draws it. A code
     * no one defined is drawn as whole units with the code after.
     */
    protected function money(int $value, string $code): string
    {
        $code = strtoupper(trim($code));
        $currency = in_array($code, ['', 'CURRENCY'], true)
            ? $this->currencies->getDefaultCurrency()
            : $this->currencies->getCurrencyFromCode($code);

        return $this->prices->toString(new Amount($value, $currency ?? new Currency($code, '', 'after', $code, 0)));
    }
}
