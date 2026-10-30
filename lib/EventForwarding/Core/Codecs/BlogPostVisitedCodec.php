<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\BlogPostVisited;
use Siren\EventForwarding\Core\Enums\ForwardedEventSlug;
use Siren\EventForwarding\Core\Interfaces\EventCodec;
use Siren\EventForwarding\Core\Interfaces\TrackingTokenResolver;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\EventForwarding\Core\Services\WirePayloadReader;

/**
 * Wire format of {@see BlogPostVisited}, sent to `blog-post-visited`.
 *
 *     {
 *       "opportunityId": 381,
 *       "post": { "id": 812, "url": "https://store.example/blog/spring-guide/", "title": "Our spring guide" },
 *       "author": { "id": 3 }
 *     }
 *
 * A connected site sends `trackingToken` in place of `opportunityId`, see
 * {@see WithTrackingFields}. A visit with no token, or one that names no
 * opportunity, credits no one, so Cloud records nothing and answers
 * `unattributed`.
 *
 * The post's id is its id on the site, and `url` and `title` are as the site
 * shows them. The author's id is their WordPress user id on the site, which
 * Cloud looks up as `wordpress_user` in the site's Property, never as a Cloud
 * account (see {@see ForwardedBinding::userType()}).
 *
 * Reading a post again is a new visit, so a repeat is recognised by the
 * sender's event id only. The site sends one visit per visitor and post
 * at most once an hour.
 */
class BlogPostVisitedCodec implements EventCodec
{
    use WithTrackingFields;

    /** The longest post address accepted. */
    public const URL_MAX_LENGTH = 2048;

    /** The longest post title accepted. */
    public const TITLE_MAX_LENGTH = 255;

    public function __construct(protected TrackingTokenResolver $tokens)
    {
    }

    public static function getSlug(): string
    {
        return ForwardedEventSlug::BLOG_POST_VISITED;
    }

    public static function getEventClass(): string
    {
        return BlogPostVisited::class;
    }

    public function encode(Event $event): array
    {
        $event = $this->expect($event);

        return [
            'opportunityId' => $event->getOpportunityId(),
            'post' => [
                'id' => $event->getPostId(),
                'url' => $event->getUrl(),
                'title' => $event->getTitle(),
            ],
            'author' => ['id' => $event->getAuthorId()],
        ];
    }

    public function decode(array $data, int $version, ?int $propertyId = null): Event
    {
        $reader = new WirePayloadReader($data);
        $reader->refuseUnknown(['opportunityId', 'trackingToken', 'post', 'author']);

        $post = $reader->object('post');
        $post->refuseUnknown(['id', 'url', 'title']);
        $postId = $post->wholeNumber('id', 1);
        $url = $post->text('url', self::URL_MAX_LENGTH);
        // A post may have no title. The site sends it empty.
        $title = $post->text('title', self::TITLE_MAX_LENGTH, 0);

        $author = $reader->object('author');
        $author->refuseUnknown(['id']);
        $authorId = $author->wholeNumber('id', 1);

        return new BlogPostVisited(
            $this->readOpportunityId($reader, $this->tokens, $propertyId),
            $postId,
            $url,
            $title,
            $authorId,
            ForwardedBinding::userType($propertyId)
        );
    }

    public function getDedupeKey(Event $event): ?string
    {
        return null;
    }

    /**
     * @throws \InvalidArgumentException When given another kind of event.
     */
    protected function expect(Event $event): BlogPostVisited
    {
        if (!$event instanceof BlogPostVisited) {
            throw new \InvalidArgumentException(\esc_html(static::class . ' handles ' . BlogPostVisited::class . ' only.'));
        }

        return $event;
    }
}
