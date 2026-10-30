<?php

namespace Siren\Utilities\Core\Models;

/**
 * One line of an admin notice, such as one program, with its links.
 */
final class AdminNoticeItem
{
    /**
     * @param string $key Names the item within its notice, for dismissing it.
     * @param string $text The line, in plain words.
     * @param list<AdminNoticeLink> $links
     */
    public function __construct(
        public readonly string $key,
        public readonly string $text,
        public readonly array $links = []
    ) {
    }

    /**
     * @return array{key: string, text: string, links: list<array{label: string, path: string}>}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'text' => $this->text,
            'links' => array_map(fn(AdminNoticeLink $link) => $link->toArray(), $this->links),
        ];
    }
}
