<?php

namespace Siren\Utilities\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Models\AdminNotice;

/**
 * Broadcast when an admin screen asks which notices to show. Each domain
 * that has something to tell the admins adds its notice.
 *
 * @see \Siren\Utilities\Core\Services\AdminNoticeService
 */
final class AdminNoticesRequested implements Event
{
    /** @var \ArrayObject<int, AdminNotice> */
    protected readonly \ArrayObject $notices;

    public function __construct()
    {
        $this->notices = new \ArrayObject();
    }

    public function add(AdminNotice $notice): void
    {
        $this->notices->append($notice);
    }

    /**
     * @return list<AdminNotice>
     */
    public function getNotices(): array
    {
        return iterator_to_array($this->notices, false);
    }

    public static function getId(): string
    {
        return 'admin_notices_requested';
    }
}
