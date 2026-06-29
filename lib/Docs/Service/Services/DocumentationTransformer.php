<?php

namespace Siren\Docs\Service\Services;

use Siren\Docs\Core\Models\Documentation;

/**
 * Transforms Astro content API markdown responses into Documentation models.
 *
 * The Astro API at sirenaffiliates.com/api/content-md returns raw markdown with
 * YAML frontmatter. This transformer parses the frontmatter to extract metadata
 * (title, description, updatedDate) and separates the markdown body content.
 *
 * @see \Siren\Docs\Service\Services\DocumentationFetchService
 */
class DocumentationTransformer
{
    /**
     * Transforms a raw markdown response (with YAML frontmatter) into a Documentation model.
     *
     * @param string $slug The documentation slug
     * @param string $rawMarkdown The raw markdown content including YAML frontmatter
     * @return Documentation
     */
    public function transform(string $slug, string $rawMarkdown): Documentation
    {
        $frontmatter = $this->parseFrontmatter($rawMarkdown);
        $body = $this->extractBody($rawMarkdown);

        $title = $frontmatter['title'] ?? '';
        $description = $frontmatter['description'] ?? null;
        $updatedAt = $frontmatter['updatedDate'] ?? null;

        return new Documentation(
            $slug,
            $title,
            trim($body),
            $description,
            $updatedAt
        );
    }

    /**
     * Transforms a raw markdown response directly to an array.
     *
     * Useful for generators that need array output without creating model instances.
     *
     * @param string $slug The documentation slug
     * @param string $rawMarkdown The raw markdown content including YAML frontmatter
     * @return array
     */
    public function transformToArray(string $slug, string $rawMarkdown): array
    {
        return $this->transform($slug, $rawMarkdown)->toArray();
    }

    /**
     * Parses YAML frontmatter from markdown content.
     *
     * Extracts key-value pairs from the YAML block delimited by --- markers.
     * Handles simple scalar values (strings, numbers, booleans).
     *
     * @param string $markdown The full markdown content with frontmatter
     * @return array<string, string> Key-value pairs from the frontmatter
     */
    protected function parseFrontmatter(string $markdown): array
    {
        if (!preg_match('/\A---\s*\n(.*?)\n---/s', $markdown, $matches)) {
            return [];
        }

        $frontmatter = [];
        $lines = explode("\n", $matches[1]);

        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line) || strpos($line, ':') === false) {
                continue;
            }

            $colonPos = strpos($line, ':');
            $key = trim(substr($line, 0, $colonPos));
            $value = trim(substr($line, $colonPos + 1));

            // Remove surrounding quotes if present
            if (
                (str_starts_with($value, '"') && str_ends_with($value, '"'))
                || (str_starts_with($value, "'") && str_ends_with($value, "'"))
            ) {
                $value = substr($value, 1, -1);
            }

            $frontmatter[$key] = $value;
        }

        return $frontmatter;
    }

    /**
     * Extracts the body content after the YAML frontmatter block.
     *
     * @param string $markdown The full markdown content with frontmatter
     * @return string The markdown body without frontmatter
     */
    protected function extractBody(string $markdown): string
    {
        // Remove the frontmatter block (everything between --- markers)
        $body = preg_replace('/\A---\s*\n.*?\n---\s*/s', '', $markdown);

        return $body ?? $markdown;
    }
}
