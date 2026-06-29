<?php

namespace Siren\WordPress\Integration\Traits;

trait SirenGlobalOption
{
    /**
     * @return array<string, mixed>
     */
    protected function getGlobalOption(): array
    {
        $stored = get_option('siren', []);
        return is_array($stored) ? $stored : [];
    }

    protected function setGlobalOption(string $key, mixed $value): void
    {
        $siren = $this->getGlobalOption();
        $siren[$key] = $value;

        update_option('siren', $siren);
    }

    protected function unsetGlobalOption(string $key): void
    {
        $siren = $this->getGlobalOption();
        if (!array_key_exists($key, $siren)) {
            return;
        }

        unset($siren[$key]);
        update_option('siren', $siren);
    }
}
