<?php

namespace Siren\Validations\Core;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;

/**
 * Validates the type of a new custom currency: only 'internal' (store credit).
 *
 * Custom currencies are for store credit and similar internal value, never
 * for money, so a new one can't be 'monetary'.
 */
class IsStoreCreditType implements Validation
{
    use AllowsNull;

    /** @inheritDoc */
    public function isValid(string $key, Request $request): bool
    {
        if ($this->isAllowedNull($key, $request)) {
            return true;
        }

        return $request->getParam($key) === 'internal';
    }

    /** @inheritDoc */
    public function getErrorMessage(string $key, Request $request): string
    {
        return 'Custom currencies are for store credit and can\'t be money. Leave the type out or use internal.';
    }

    /**
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return ['validValues' => ['internal']];
    }

    /** @inheritDoc */
    public function getType(): string
    {
        return 'STORE_CREDIT_ONLY';
    }
}
