<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Integrations\WordPress\Strategies;

use Siren\Vendor\PHPNomad\Auth\Interfaces\User;
use Siren\Vendor\PHPNomad\Framework\Interfaces\PageAuthorResolver;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Auth\User as WordPressUser;
use WP_User;

class PostAuthorResolver implements PageAuthorResolver
{
    public function getAuthor($pageId): ?User
    {
        $author = get_post_field('post_author', $pageId);

        if(!$author){
            return null;
        }

        return new WordPressUser(new WP_User($author));
    }
}