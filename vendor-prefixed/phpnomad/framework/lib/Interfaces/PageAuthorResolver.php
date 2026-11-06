<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Framework\Interfaces;

use Siren\Vendor\PHPNomad\Auth\Interfaces\User;

interface PageAuthorResolver
{
    /**
     * Gets the author.
     *
     * @return User|null
     */
    public function getAuthor(int $pageId): ?User;
}