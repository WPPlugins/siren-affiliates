<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Integrations\WordPress\Bindings;

use Siren\Vendor\PHPNomad\Auth\Enums\SessionContexts;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Framework\Events\PostVisited;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;

class PostVisitedBinding
{
    protected CurrentContextResolverStrategy $contextResolver;

    public function __construct(CurrentContextResolverStrategy $contextResolver)
    {
       $this->contextResolver = $contextResolver;
    }

    public function __invoke(): ?PostVisited
    {
        global $post;
        $context = $this->contextResolver->getCurrentContext();

        if (is_single() && $post->post_type === 'post' &&  $context === SessionContexts::Web) {
            return new PostVisited($post->ID);
        }

        return null;
    }
}