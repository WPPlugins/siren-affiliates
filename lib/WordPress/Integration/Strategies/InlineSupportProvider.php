<?php

namespace Siren\WordPress\Integration\Strategies;

use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\WordPress\Integration\Traits\SirenGlobalOption;

class InlineSupportProvider
{
    use SirenGlobalOption;

    /**
     * Retrieves the inline support capability status from WordPress options.
     *
     * @return bool|null True if inline support is enabled, false if disabled, or null if not configured.
     */
    public function canProvideInlineSupport(): ?bool
    {
        return Arr::get($this->getGlobalOption(), 'can_provide_inline_support');
    }

    public function setCanProvideInlineSupport(?bool $canProvideInlineSupport)
    {
        $this->setGlobalOption('can_provide_inline_support', $canProvideInlineSupport);
    }
}