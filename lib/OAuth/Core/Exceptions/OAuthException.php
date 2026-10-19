<?php

namespace Siren\OAuth\Core\Exceptions;

class OAuthException extends \RuntimeException
{
    protected string $errorCode;

    public function __construct(string $errorCode, string $message, int $httpStatus = 400)
    {
        $this->errorCode = $errorCode;
        parent::__construct($message, $httpStatus);
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    public function getHttpStatus(): int
    {
        return $this->getCode();
    }
}
