<?php

namespace Siren\Utilities\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Utilities\Core\Events\AdminNoticesRequested;
use Siren\Utilities\Core\Models\AdminNotice;

/**
 * The notices the admins see on every admin screen, and their dismissal.
 *
 * Each notice comes from a listener on {@see AdminNoticesRequested}. A notice
 * that an admin may dismiss is built from {@see UpgradeFindings}, so
 * dismissing it forgets the findings it lists.
 */
class AdminNoticeService
{
    public function __construct(
        protected EventStrategy $events,
        protected UpgradeFindings $findings,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @return list<AdminNotice>
     */
    public function collect(): array
    {
        $event = new AdminNoticesRequested();

        try {
            $this->events->broadcast($event);
        } catch (\Exception $e) {
            // A notice that fails to build must not take the admin screens down.
            $this->logger->logException($e);
        }

        return array_values(array_filter($event->getNotices(), fn(AdminNotice $notice) => $notice->items !== []));
    }

    /**
     * Dismisses one item of a notice, or the whole notice when the notice is
     * dismissed as one or no item is named.
     *
     * @return bool False when no such notice can be dismissed.
     * @throws DatastoreErrorException
     */
    public function dismiss(string $noticeId, ?string $itemKey = null): bool
    {
        foreach ($this->collect() as $notice) {
            if ($notice->id !== $noticeId || $notice->dismissal === AdminNotice::DISMISS_NONE) {
                continue;
            }

            if ($notice->dismissal === AdminNotice::DISMISS_ITEM && $itemKey !== null && $itemKey !== '') {
                $this->findings->forget($noticeId, $itemKey);
            } else {
                $this->findings->forgetAll($noticeId);
            }

            return true;
        }

        return false;
    }
}
