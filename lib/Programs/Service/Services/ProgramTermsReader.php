<?php

namespace Siren\Programs\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Engagements\Core\Services\EngagementExpiryService;
use Siren\Incentives\Core\Interfaces\IncentiveConfigDatastore;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;

/**
 * A program's terms in the words a collaborator reads them: what it pays,
 * how long an action stays theirs, and whether a reward needs review.
 *
 * - `rates`: the rate the program's incentive type pays, read from the one
 *   config key that type uses ({@see self::RATE_KEY_BY_INCENTIVE_TYPE}, the
 *   map ProgramSetupService writes and the recipe export reads). Every other
 *   stored key is ignored, so a key left over from an earlier incentive type
 *   never reads as a second rate (A167). A list of at most one entry:
 *   `{kind: 'percent', basis: 'sale'|'lead', percent: float}` for the two
 *   percent types, and `{kind: 'amount', basis: 'sale'|'product'|'lead',
 *   amount: int, currency: string}` for the fixed ones, the amount in the
 *   minor units of the program's own units. Empty when the incentive type
 *   isn't in the map or its key holds no number. The merchant's settings
 *   screen ({@see ProgramSettingsSnapshot}) still shows every stored key,
 *   because it shows settings, not earnings.
 * - `trackingWindowSeconds`: {@see EngagementExpiryService::getExpirationSeconds()}, or null for no expiry.
 * - `approval`: `automatic` when `autoApprove` is on, else `review`.
 *
 * It returns no `name` and no `description` (A164, A174): nothing it answers
 * can carry a manager's words to a collaborator, so no caller has to
 * remember to strip them.
 *
 * It reads in the current tenant scope and takes no org id. A program in
 * another org is not found (KB 589 D5). It never reads which collaborators
 * are in the program or their rewards.
 *
 * Packet pkt/1075-v2-program-terms built it. The How you earn architecture
 * took `name` and `description` out. Packet pkt/1075-v2-how-you-earn-api
 * builds the `rates` rule, proven by ProgramTermsReaderTest and
 * PortalProgramsFlowTest's `pending-how-you-earn` tests.
 */
class ProgramTermsReader
{
    /**
     * The config key and basis each incentive type pays from.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const RATE_KEY_BY_INCENTIVE_TYPE = [
        'saleTransactionPercentage' => ['transactionPercent', 'sale'],
        'leadPercentageOfValue' => ['transactionPercent', 'lead'],
        'saleFixedPerTransaction' => ['payoutPerTransaction', 'sale'],
        'saleFixedPerProduct' => ['payoutPerProduct', 'product'],
        'leadFixedPerConversion' => ['payoutPerConversion', 'lead'],
        'leadFixed' => ['payoutPerLead', 'lead'],
    ];

    public function __construct(
        protected ProgramDatastore $programs,
        protected IncentiveConfigDatastore $incentives,
        protected EngagementExpiryService $expiry,
    ) {
    }

    /**
     * @return array{programId: int, rates: list<array{kind: string, basis: string, percent?: float, amount?: int, currency?: string}>, trackingWindowSeconds: int|null, approval: string}
     * @throws RecordNotFoundException When the program is not in the current org.
     * @throws DatastoreErrorException
     */
    public function termsFor(int $programId): array
    {
        $program = $this->programs->find($programId);

        if (!$program instanceof Program) {
            throw new RecordNotFoundException('Program not found.');
        }

        $units = trim($program->getUnits());
        $rates = [];

        // A167: the one key this incentive type pays, and no other stored key.
        $paid = self::RATE_KEY_BY_INCENTIVE_TYPE[$program->getIncentiveType()] ?? null;

        if ($paid !== null) {
            [$key, $basis] = $paid;
            $rate = $this->rate($key, $basis, $this->incentives->getConfig($programId, $key), $units);

            if ($rate !== null) {
                $rates[] = $rate;
            }
        }

        return [
            'programId' => $programId,
            'rates' => $rates,
            'trackingWindowSeconds' => $this->expiry->getExpirationSeconds($programId),
            'approval' => $this->isOn($this->incentives->getConfig($programId, 'autoApprove')) ? 'automatic' : 'review',
        ];
    }

    /**
     * @return array{kind: string, basis: string, percent?: float, amount?: int, currency?: string}|null Null when the stored value is not a number.
     */
    protected function rate(string $key, string $basis, mixed $value, string $units): ?array
    {
        if (!is_scalar($value) || !is_numeric(trim((string) $value))) {
            return null;
        }

        if ($key === 'transactionPercent') {
            return ['kind' => 'percent', 'basis' => $basis, 'percent' => (float) $value];
        }

        return ['kind' => 'amount', 'basis' => $basis, 'amount' => (int) $value, 'currency' => $units];
    }

    protected function isOn(mixed $value): bool
    {
        return is_scalar($value) && in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on'], true);
    }
}
