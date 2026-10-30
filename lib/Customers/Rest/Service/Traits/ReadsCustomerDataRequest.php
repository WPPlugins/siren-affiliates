<?php

namespace Siren\Customers\Rest\Service\Traits;

use InvalidArgumentException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Customers\Core\Models\CustomerReference;

/**
 * Reads who an export or erasure request names: `email`, which is hashed
 * before anything is looked up and never kept, `references`, a list of
 * `{type, id}` identifiers as Siren keeps them, and `opportunityIds`.
 */
trait ReadsCustomerDataRequest
{
    /** The most identifiers and opportunities one request names. */
    protected static int $maxNamed = 50;

    /**
     * @return array{0: list<CustomerReference>, 1: list<int>, 2: string|null}
     * @throws InvalidArgumentException With a message safe to return.
     */
    protected function named(Request $request): array
    {
        $rawEmail = $request->getParam('email');
        $email = is_string($rawEmail) && trim($rawEmail) !== '' ? trim($rawEmail) : null;

        if ($email !== null && (strlen($email) > 254 || !str_contains($email, '@'))) {
            throw new InvalidArgumentException('Send email as the customer\'s email address.');
        }

        $rawReferences = $request->getParam('references') ?? [];
        $rawOpportunities = $request->getParam('opportunityIds') ?? [];

        if (!is_array($rawReferences) || !is_array($rawOpportunities)) {
            throw new InvalidArgumentException('Send references as a list of {type, id}, and opportunityIds as a list of ids.');
        }

        if (count($rawReferences) + count($rawOpportunities) > static::$maxNamed) {
            throw new InvalidArgumentException(\esc_html('A request names one customer, by at most ' . static::$maxNamed . ' identifiers.'));
        }

        $references = [];

        foreach ($rawReferences as $raw) {
            if (!is_array($raw) || !is_scalar($raw['type'] ?? null) || !is_scalar($raw['id'] ?? null)) {
                throw new InvalidArgumentException('Each reference needs a type and an id.');
            }

            $references[] = new CustomerReference((string) $raw['type'], (string) $raw['id']);
        }

        $opportunityIds = [];

        foreach ($rawOpportunities as $raw) {
            if (!is_numeric($raw) || (int) $raw <= 0 || (string) (int) $raw !== (string) $raw) {
                throw new InvalidArgumentException('Each opportunity id must be a whole number above zero.');
            }

            $opportunityIds[] = (int) $raw;
        }

        if ($references === [] && $opportunityIds === [] && $email === null) {
            throw new InvalidArgumentException('Name the customer by an email, a reference or an opportunity id.');
        }

        return [$references, $opportunityIds, $email];
    }
}
