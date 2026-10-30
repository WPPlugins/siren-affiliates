<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Asks whether a collaborator applied, so a dashboard approval or decline
 * only announces, and emails, people who did.
 *
 * Applications are recorded by other domains, such as the signup note every
 * form leaves and Siren Cloud's application form records. Each one that
 * holds a record of the collaborator applying marks it. Nobody marking it
 * means the org created the collaborator itself.
 */
final class CollaboratorApplicationLookup implements Event
{
    /** @var \ArrayObject<string, bool> Holds `applied` once a domain answers yes. */
    private readonly \ArrayObject $answer;

    public function __construct(public readonly int $collaboratorId)
    {
        /** @var \ArrayObject<string, bool> $answer */
        $answer = new \ArrayObject();
        $this->answer = $answer;
    }

    public function markApplied(): void
    {
        $this->answer['applied'] = true;
    }

    public function hasApplied(): bool
    {
        return ($this->answer['applied'] ?? false) === true;
    }

    public static function getId(): string
    {
        return 'collaborator_application_lookup';
    }
}
