<?php

namespace Siren\Conversions\Engine\Core\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Conversions\Core\Events\ConversionInit;
use Siren\Conversions\Core\Interfaces\ConversionAwarder;
use Siren\Conversions\Core\Events\ConversionsAwarded;
use Siren\Incentives\Core\Interfaces\IncentiveResolverStorageService;
use Siren\Incentives\Core\Interfaces\IncentiveStorageService;
use Siren\Programs\Core\Models\Program;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Service responsible for awarding conversions to individual programs.
 */
class ConversionAwardService implements ConversionAwarder
{
    protected EventStrategy $eventStrategy;
    protected IncentiveResolverStorageService $incentiveResolverStorageService;
    protected IncentiveStorageService $incentiveStorageService;

    public function __construct(
        EventStrategy $eventStrategy,
        IncentiveResolverStorageService $incentiveResolverStorageService,
        IncentiveStorageService $incentiveStorageService
    )
    {
        $this->eventStrategy = $eventStrategy;
        $this->incentiveResolverStorageService = $incentiveResolverStorageService;
        $this->incentiveStorageService = $incentiveStorageService;
    }

    /**
     * Attempts to award a conversion for a specific program.
     *
     * @param Program $program The program to award the conversion to
     * @param int $opportunityId The opportunity ID
     * @param Transaction|null $transaction The transaction associated with the conversion
     * @param string $conversionType The type of conversion
     * @return array The conversions that were awarded
     */
    public function maybeAwardConversion(Program $program, int $opportunityId, ?Transaction $transaction, string $conversionType): array
    {
        $incentiveType = $this->incentiveStorageService->get($program->getIncentiveType());
        $resolverType = $this->incentiveResolverStorageService->get($program->getIncentiveResolverType());

        if (!$incentiveType) {
            return [];
        }

        $this->eventStrategy->broadcast(new ConversionInit($transaction, $program, $opportunityId, $conversionType));

        $conversions = $incentiveType->maybeCreateConversions($opportunityId, $program->getId(), $transaction, $conversionType);

        if (!empty($conversions)) {
            $this->eventStrategy->broadcast(new ConversionsAwarded($conversions, $transaction, $incentiveType, $resolverType, $program, $opportunityId, $conversionType));
        }

        return $conversions;
    }
}
