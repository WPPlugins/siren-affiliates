<?php

namespace Siren\Customers\Core\Models;

/**
 * Everything one export or erasure request reaches: the shopper's
 * identifiers, the Siren customers they lead to, and their opportunities.
 *
 * The subject is worked out once, before any source exports or erases, so
 * a source that removes the rows that led to an opportunity doesn't hide
 * that opportunity from the sources after it.
 *
 * @see \Siren\Customers\Service\Services\CustomerSubjectResolver
 */
final class CustomerDataSubject
{
    /** @var list<CustomerReference> */
    private array $references = [];

    /** @var list<int> */
    private array $opportunityIds = [];

    /** @var list<int> */
    private array $customerIds = [];

    /**
     * The exact email the request named, kept only for this request. Siren
     * Cloud keeps no shopper's email, but a few records are found by one,
     * such as the answers someone gave on an application form.
     */
    private ?string $email = null;

    /**
     * @param list<CustomerReference> $references
     * @param list<int> $opportunityIds
     */
    public function __construct(array $references = [], array $opportunityIds = [])
    {
        foreach ($references as $reference) {
            $this->addReference($reference);
        }

        foreach ($opportunityIds as $opportunityId) {
            $this->addOpportunityId($opportunityId);
        }
    }

    /**
     * @return list<CustomerReference>
     */
    public function getReferences(): array
    {
        return $this->references;
    }

    /**
     * @return list<int>
     */
    public function getOpportunityIds(): array
    {
        return $this->opportunityIds;
    }

    public function addReference(CustomerReference $reference): void
    {
        foreach ($this->references as $known) {
            if ($known->equals($reference)) {
                return;
            }
        }

        $this->references[] = $reference;
    }

    public function addOpportunityId(int $opportunityId): void
    {
        if ($opportunityId > 0 && !in_array($opportunityId, $this->opportunityIds, true)) {
            $this->opportunityIds[] = $opportunityId;
        }
    }

    /**
     * The Siren customers the request reaches, merged ones included.
     *
     * @return list<int>
     */
    public function getCustomerIds(): array
    {
        return $this->customerIds;
    }

    public function addCustomerId(int $customerId): void
    {
        if ($customerId > 0 && !in_array($customerId, $this->customerIds, true)) {
            $this->customerIds[] = $customerId;
        }
    }

    /**
     * The email the request named, trimmed, or null when it named none.
     */
    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(#[\SensitiveParameter] ?string $email): void
    {
        $email = $email === null ? '' : trim($email);
        $this->email = $email === '' ? null : $email;
    }

    public function hasOpportunity(int $opportunityId): bool
    {
        return in_array($opportunityId, $this->opportunityIds, true);
    }

    /**
     * The ids of the references whose type is one of these.
     *
     * @param callable(string): bool $typeMatches
     * @return list<string>
     */
    public function idsOfType(callable $typeMatches): array
    {
        $ids = [];

        foreach ($this->references as $reference) {
            if ($typeMatches($reference->getType())) {
                $ids[] = $reference->getId();
            }
        }

        return array_values(array_unique($ids));
    }

    public function isEmpty(): bool
    {
        return $this->references === [] && $this->opportunityIds === [] && $this->customerIds === [];
    }
}
