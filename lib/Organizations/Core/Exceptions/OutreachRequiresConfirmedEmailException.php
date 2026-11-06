<?php

namespace Siren\Organizations\Core\Exceptions;

use Siren\Core\Exceptions\CodedAuthorizationException;

/**
 * Refuses something that would reach people or move money, because the
 * organization's owner has not confirmed their email address yet. Answers
 * 403 `email_confirmation_required`, which the app meets with the code
 * dialog.
 *
 * @see \Siren\Organizations\Core\Interfaces\OrganizationOutreachGate
 */
class OutreachRequiresConfirmedEmailException extends CodedAuthorizationException
{
    /** The error code, also listed as {@see \Siren\Core\Service\Rest\ApiErrorCode::EMAIL_CONFIRMATION_REQUIRED}. */
    public const CODE = 'email_confirmation_required';

    public const MESSAGE = 'Confirm your email address to do this. We sent a code to your email when you signed up.';

    public function __construct(string $message = self::MESSAGE)
    {
        parent::__construct($message, self::CODE, ['reason' => 'email_unconfirmed'], 403);
    }
}
