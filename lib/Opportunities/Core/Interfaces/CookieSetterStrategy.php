<?php

namespace Siren\Opportunities\Core\Interfaces;

interface CookieSetterStrategy
{
    /**
     * Sets a cookie.
     *
     * @param string $name
     * @param string $value
     * @param array $options
     * @return void
     */
    public function setCookie(string $name, string $value = '', array $options = []): void;

    /**
     * Gets the cookies that have been queued for setting.
     *
     * Returns cookies that were queued (e.g., when server-side cookie setting failed
     * and needs fallback to JavaScript). Keys are cookie names, values contain
     * 'value' and 'options' arrays.
     *
     * @return array<string, array{value: string, options: array}>
     */
    public function getCookies(): array;
}