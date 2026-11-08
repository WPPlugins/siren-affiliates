<?php

namespace Siren\Core\Interfaces;

/**
 * Which sales an attributed revenue number counts, so the list it opens holds the same
 * sales. Only a platform with analytics has such a number.
 */
interface AttributedSales
{
    /**
     * @param list<int> $saleIds
     * @param string|null $currency Keeps only sales in this currency.
     * @param int|null $collaboratorId Keeps only sales that credit this collaborator.
     * @param bool $forRefunds Ask for the sales a refund number counts, which keeps a sale whose money came back.
     * @return list<int>
     */
    public function of(array $saleIds, ?string $currency, ?int $collaboratorId, bool $forRefunds): array;

    /**
     * Which of these sales a total revenue number counts, credited to anyone or nobody.
     *
     * @param list<int> $saleIds
     * @return list<int>
     */
    public function counted(array $saleIds, ?string $currency): array;
}
