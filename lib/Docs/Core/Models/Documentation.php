<?php

namespace Siren\Docs\Core\Models;

/**
 * Minimal model representing external documentation.
 *
 * This model exists primarily for authorization purposes, allowing the
 * auth system to check permissions against Documentation::class.
 * The actual data comes from the external Astro content API.
 */
class Documentation
{
    protected string $slug;
    protected string $title;
    protected string $markdown;
    protected ?string $excerpt;
    protected ?string $updatedAt;
    protected ?string $videoEmbedHtml;

    public function __construct(
        string $slug,
        string $title,
        string $markdown,
        ?string $excerpt = null,
        ?string $updatedAt = null,
        ?string $videoEmbedHtml = null
    ) {
        $this->slug = $slug;
        $this->title = $title;
        $this->markdown = $markdown;
        $this->excerpt = $excerpt;
        $this->updatedAt = $updatedAt;
        $this->videoEmbedHtml = $videoEmbedHtml;
    }

    /**
     * Gets the documentation slug.
     *
     * @return string
     */
    public function getSlug(): string
    {
        return $this->slug;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getMarkdown(): string
    {
        return $this->markdown;
    }

    public function getExcerpt(): ?string
    {
        return $this->excerpt;
    }

    public function getUpdatedAt(): ?string
    {
        return $this->updatedAt;
    }

    public function getVideoEmbedHtml(): ?string
    {
        return $this->videoEmbedHtml;
    }

    public function toArray(): array
    {
        $result = [
            'slug' => $this->slug,
            'title' => $this->title,
            'markdown' => $this->markdown,
        ];

        if ($this->excerpt !== null) {
            $result['excerpt'] = $this->excerpt;
        }

        if ($this->updatedAt !== null) {
            $result['updatedAt'] = $this->updatedAt;
        }

        if ($this->videoEmbedHtml !== null) {
            $result['videoEmbedHtml'] = $this->videoEmbedHtml;
        }

        return $result;
    }
}
