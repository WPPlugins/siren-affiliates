<?php

namespace Siren\Recipes\Core\Models;

/**
 * Each collaborator's coupon codes for a recipe export, as the domain that
 * keeps coupon records adds them.
 */
final class RecipeCollaboratorCoupons
{
    /** @var array<int, list<array{code: string, integration?: string, propertyId?: int}>> */
    private array $coupons = [];

    private bool $answered = false;

    /**
     * @param string|null $integration The integration the code belongs to, or null for every integration.
     * @param int|null $propertyId The store, or null for every store.
     */
    public function add(int $collaboratorId, string $code, ?string $integration, ?int $propertyId): void
    {
        $entry = ['code' => $code];

        if ($integration !== null && $integration !== '') {
            $entry['integration'] = $integration;
        }

        if ($propertyId !== null && $propertyId > 0) {
            $entry['propertyId'] = $propertyId;
        }

        $this->coupons[$collaboratorId][] = $entry;
    }

    /**
     * Says coupon records answered the export, even when none are linked, so
     * coupon aliases leave the export.
     */
    public function markAnswered(): void
    {
        $this->answered = true;
    }

    public function wasAnswered(): bool
    {
        return $this->answered;
    }

    /**
     * @return array<int, list<array{code: string, integration?: string, propertyId?: int}>> collaboratorId => coupons
     */
    public function all(): array
    {
        return $this->coupons;
    }
}
