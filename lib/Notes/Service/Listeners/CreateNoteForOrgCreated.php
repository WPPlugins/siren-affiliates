<?php

namespace Siren\Notes\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Organizations\Core\Events\OrgCreated;

/**
 * Creates a note when an organization is created.
 *
 * Captures the org as the sole note source. Useful for SaaS-level audit of
 * org provisioning.
 *
 * @see \Siren\Organizations\Core\Events\OrgCreated
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForOrgCreated implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param OrgCreated $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $org = $event->getOrg();

        $sources = [
            ['sourceId' => $org->getId(), 'sourceType' => 'org'],
        ];

        try {
            $this->noteCreateService->createNote(
                'org_created',
                'org',
                $org->getId(),
                $sources
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
