<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Asks which distributors and collaborator groups a signup form may offer to
 * add its applicants to.
 *
 * A form's settings screen, such as a Gravity Forms feed or a Ninja Forms
 * action, raises this event and each domain answers with the records it
 * holds. A domain answers only while the plan includes it, so a build or plan
 * without distributors or groups leaves that list empty and the form never
 * shows the choice.
 *
 * Kinds are `distributors` and `groups`, as in {@see SignupMembershipsNaming}.
 */
final class SignupMembershipsOffering implements Event
{
    public const DISTRIBUTORS = SignupMembershipsNaming::DISTRIBUTORS;
    public const GROUPS = SignupMembershipsNaming::GROUPS;

    /** @var \ArrayObject<string, list<array{id: int, name: string}>> The records each domain offered, by kind. */
    private readonly \ArrayObject $choices;

    public function __construct()
    {
        /** @var \ArrayObject<string, list<array{id: int, name: string}>> $choices */
        $choices = new \ArrayObject();
        $this->choices = $choices;
    }

    /**
     * @param list<array{id: int, name: string}> $choices
     */
    public function setChoices(string $kind, array $choices): void
    {
        $this->choices[$kind] = $choices;
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function getChoices(string $kind): array
    {
        return $this->choices[$kind] ?? [];
    }

    public static function getId(): string
    {
        return 'signup_memberships_offering';
    }
}
