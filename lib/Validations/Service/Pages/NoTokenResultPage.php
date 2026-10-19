<?php

namespace Siren\Validations\Service\Pages;

use Siren\Validations\Core\Interfaces\TokenResultPage;

/**
 * The default: this platform shows no page for an action token, so a token
 * on a request is not acted on.
 */
class NoTokenResultPage implements TokenResultPage
{
    public function canRespond(): bool
    {
        return false;
    }

    /** @inheritDoc */
    public function respond(int $status, array $payload): void
    {
    }
}
