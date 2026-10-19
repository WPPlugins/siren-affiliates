<?php

namespace Siren\Core\Exceptions;

use Siren\Vendor\PHPNomad\Rest\Exceptions\AuthorizationException;
use Siren\Core\Interfaces\HasApiErrorCode;

/**
 * A refusal of a signed-in caller that names its reason with a stable code,
 * such as a plan that does not include a feature
 * ({@see \Siren\Core\Service\Rest\ApiErrorCode::PLAN_REQUIRED}).
 *
 * The REST strategy writes the code into the error body beside the message.
 * A refusal without one is a policy refusal, `not_permitted`.
 */
class CodedAuthorizationException extends AuthorizationException implements HasApiErrorCode
{
    /**
     * @param array<string, mixed> $context
     */
    public function __construct(string $message, protected string $apiErrorCode, array $context = [], int $status = 403)
    {
        parent::__construct($message, $context, $status);
    }

    public function getApiErrorCode(): string
    {
        return $this->apiErrorCode;
    }
}
