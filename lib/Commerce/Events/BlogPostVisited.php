<?php

namespace Siren\Commerce\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Opportunities\Core\Interfaces\HasOpportunityId;

/**
 * A referred visitor read one of a store's blog posts.
 *
 * A WordPress site running Siren itself credits the post's author from the
 * framework's own post visit, read in the visitor's request. A site connected
 * to Siren Cloud raises this instead, with what Cloud cannot look up on its
 * own: the post, and the WordPress user who wrote it. Cloud credits the
 * author's collaborator on the visitor's opportunity, through the "Blog Post
 * Visited" trigger ({@see \Siren\Essentials\Core\Engagements\TriggerStrategies\BoundPostUsed}).
 *
 * The author is named by their user id on the site, linked under
 * `$authorUserType`: `user` on the site, and `wordpress_user@property:<id>`
 * on Siren Cloud (see {@see \Siren\EventForwarding\Core\Services\ForwardedBinding::userType()}).
 */
final class BlogPostVisited implements Event, HasOpportunityId
{
    /**
     * @param int $opportunityId The visitor's opportunity.
     * @param int $postId The post's id on the site.
     * @param string $url The post's address.
     * @param string $title The post's title.
     * @param int $authorId The user id of the post's author on the site.
     * @param string $authorUserType The mapping type the author's id is linked under.
     */
    public function __construct(
        protected readonly int $opportunityId,
        protected readonly int $postId,
        protected readonly string $url,
        protected readonly string $title,
        protected readonly int $authorId,
        protected readonly string $authorUserType = 'user'
    ) {
    }

    public function getOpportunityId(): int
    {
        return $this->opportunityId;
    }

    public function getPostId(): int
    {
        return $this->postId;
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getAuthorId(): int
    {
        return $this->authorId;
    }

    /**
     * The mapping type the author's id is linked under.
     */
    public function getAuthorUserType(): string
    {
        return $this->authorUserType;
    }

    public static function getId(): string
    {
        return 'blog_post_visited';
    }
}
