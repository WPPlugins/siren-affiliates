<?php

namespace Siren\Utilities\Core\Models;

/**
 * A notice that every admin screen shows to the site's or org's admins,
 * until its cause is settled or an admin dismisses it.
 *
 * WordPress prints it among the admin notices. Siren Cloud shows it above
 * each screen of the app. Both read it from
 * {@see \Siren\Utilities\Core\Services\AdminNoticeService}.
 */
final class AdminNotice
{
    /** An admin dismisses each item on its own. */
    public const DISMISS_ITEM = 'item';

    /** An admin dismisses the whole notice at once. */
    public const DISMISS_NOTICE = 'notice';

    /** The notice stays until its cause is settled. */
    public const DISMISS_NONE = 'none';

    /**
     * @param string $id Names the notice, for dismissing it.
     * @param string $title A short heading.
     * @param list<string> $paragraphs What happened and what to do, in plain words.
     * @param list<AdminNoticeItem> $items
     * @param string $dismissal One of the DISMISS_ constants.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $title,
        public readonly array $paragraphs,
        public readonly array $items,
        public readonly string $dismissal = self::DISMISS_NOTICE
    ) {
    }

    /**
     * @return array{id: string, title: string, paragraphs: list<string>, items: list<array{key: string, text: string, links: list<array{label: string, path: string}>}>, dismissal: string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'paragraphs' => $this->paragraphs,
            'items' => array_map(fn(AdminNoticeItem $item) => $item->toArray(), $this->items),
            'dismissal' => $this->dismissal,
        ];
    }
}
