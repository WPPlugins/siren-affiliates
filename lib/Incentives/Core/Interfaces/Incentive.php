<?php

namespace Siren\Incentives\Core\Interfaces;

use Siren\Programs\Core\Models\Program;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Transactions\Core\Models\Transaction;

interface Incentive
{
    public function shouldRun(Program $program): bool;

    public function getConversionTypes(): array;

    /**
     * Attempts to create a Conversion from this incentive structure.
     *
     * @param int $opportunityId The opportunity ID associated with this Conversion.
     * @param int $programId The group ID associated with this Conversion.
     * @param string $conversionType The Conversion type.
     * @return Conversion[]
     */
    public function maybeCreateConversions(int $opportunityId, int $programId, ?Transaction $transaction, string $conversionType): array;

    /**
     * Creates conversions using the provided engagements and information.
     *
     * This essentially allows you to re-do a conversion later. Useful for things like recurring subscriptions.
     *
     * @param array $engagements
     * @param Transaction|null $transaction
     * @param string $conversionType
     * @return array
     */
    public function renewConversions(array $engagements, ?Transaction $transaction, string $conversionType): array;

    /**
     * Creates an obligation from the provided Conversion, if valid.
     *
     * @param Conversion $conversion
     * @param ?Transaction $transaction
     * @param IncentiveResolver $incentiveResolver
     * @return ?Obligation
     */
    public function maybeCreateObligation(Conversion $conversion, ?Transaction $transaction, IncentiveResolver $incentiveResolver): ?Obligation;

    /**
     * @param Conversion $conversion
     * @param Transaction|null $transaction
     * @param IncentiveResolver $incentiveResolver
     * @param array $engagements
     * @return ?Obligation
     */
    public function maybeRenewObligation(Conversion $conversion, ?Transaction $transaction, IncentiveResolver $incentiveResolver, array $engagements): ?Obligation;

    /**
     * Returns the unique identifier for this incentive type.
     *
     * @return string
     */
    public static function getId(): string;

    /**
     * @return string The human-readable name for this type.
     */
    public static function getName(): string;

    /**
     * @return string The human-readable description for this type.
     */
    public static function getDescription(): string;
}