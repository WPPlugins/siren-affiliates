<?php

namespace Siren\Core\Interfaces;

/**
 * A REST exception that names its refusal with a stable code.
 *
 * The platform's REST strategy writes the code into the error body beside
 * the message, as `error.code`.
 *
 * @see \Siren\Core\Service\Rest\ApiErrorCode The codes.
 */
interface HasApiErrorCode
{
    /** One of the {@see \Siren\Core\Service\Rest\ApiErrorCode} values. */
    public function getApiErrorCode(): string;
}
