<?php

namespace Siren\Validations\Core;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;

/**
 * A required field whose absence is explained in the caller's terms.
 *
 * A plain required field says only "refundId is required.". This says what
 * the field is and why it is needed, once, in place of that and of any type
 * failure a missing value would also raise. A field sent empty or as null
 * counts as missing. A field that is present is checked by the validations
 * added to it, as usual.
 */
class RequiredWithReason extends ValidationSet
{
    public function __construct(protected string $reason)
    {
        $this->setRequired();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getValidationFailures(string $key, Request $request): array
    {
        $value = $request->hasParam($key) ? $request->getParam($key) : null;

        if ($value === null || (is_string($value) && trim($value) === '')) {
            return [['field' => $key, 'message' => $this->reason, 'type' => 'REQUIRED']];
        }

        return parent::getValidationFailures($key, $request);
    }
}
