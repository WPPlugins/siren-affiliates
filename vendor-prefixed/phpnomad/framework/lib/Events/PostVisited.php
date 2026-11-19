<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Framework\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Framework\Interfaces\MayHaveAssociatedInteractorId;
use Siren\Vendor\PHPNomad\Framework\Traits\WithAssociatedInteractorId;

class PostVisited implements Event
{
    protected int $postId;

    public function __construct(int $postId)
    {
        $this->postId = $postId;
    }

    public function getPostId(): int
    {
        return $this->postId;
    }

    public static function getId(): string
    {
        return 'post_visited';
    }
}