<?php

namespace Siren\Users\Service\Providers;

use Siren\EmailConfirmations\Core\Models\ConfirmationWindow;
use Siren\Users\Core\Interfaces\EmailConfirmationWindows;

/**
 * No account ever starts before confirming its address, so no window opens.
 * The default binding.
 */
class NullEmailConfirmationWindows implements EmailConfirmationWindows
{
    public function open(int $userId, int $orgId, ?string $createdLoginId = null): ?ConfirmationWindow
    {
        return null;
    }

    public function find(int $userId): ?ConfirmationWindow
    {
        return null;
    }

    public function close(int $userId): void
    {
    }
}
