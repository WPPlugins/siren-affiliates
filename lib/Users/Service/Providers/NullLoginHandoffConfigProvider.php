<?php

namespace Siren\Users\Service\Providers;

use Siren\Users\Core\Interfaces\LoginHandoffConfigProvider;

/**
 * The default: no secret and no website, so handoffs never run.
 */
class NullLoginHandoffConfigProvider implements LoginHandoffConfigProvider
{
    public function getSecret(): string
    {
        return '';
    }

    public function getWebsiteUrl(): string
    {
        return '';
    }
}
