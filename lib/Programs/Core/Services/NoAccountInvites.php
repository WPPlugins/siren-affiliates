<?php

namespace Siren\Programs\Core\Services;

use Siren\Programs\Core\Interfaces\AccountInviteAudience;

/**
 * The editions without Siren accounts send no account invite, so nobody is
 * counted.
 */
final class NoAccountInvites implements AccountInviteAudience
{
    public function withoutAccount(array $collaboratorIds): array
    {
        return [];
    }
}
