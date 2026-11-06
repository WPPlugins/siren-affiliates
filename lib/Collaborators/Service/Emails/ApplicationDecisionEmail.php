<?php

namespace Siren\Collaborators\Service\Emails;

use Siren\Vendor\PHPNomad\Auth\Services\JwtService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Events\CollaboratorMembershipsNaming;
use Siren\Collaborators\Core\Interfaces\ApplicationEmailCopy;
use Siren\Collaborators\Core\Interfaces\CollaboratorAccountLinks;
use Siren\Collaborators\Core\Interfaces\SignupEmailEnvelope;
use Siren\Collaborators\Core\Interfaces\SignupEmailTemplates;
use Siren\Collaborators\Core\Interfaces\SignupFormTenantBinding;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Jobs\Core\Models\ComposedEmail;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;

/**
 * What the emails that tell an applicant the decision share: the
 * collaborator, the names of the programs, distributors and groups the
 * decision is about, and the platform's account links.
 *
 * They carry no signed link of their own, but they still check that the job
 * runs for the org that queued it, as every signup email does.
 *
 * The approved and declined emails come whole from the platform's
 * {@see ApplicationEmailCopy} when it renders them in a layout of its own,
 * as Siren Cloud does.
 */
abstract class ApplicationDecisionEmail extends SignupEmailComposer
{
    /** How many programs an email reads, so a collaborator in many still gets a short list. */
    protected const LISTED = 25;

    public function __construct(
        CollaboratorDatastore $collaborators,
        JwtService $jwt,
        CanRender $canRender,
        SignupEmailTemplates $templates,
        SignupEmailEnvelope $envelope,
        SignupFormTenantBinding $tenantBinding,
        protected ProgramDatastore $programs,
        protected EventStrategy $events,
        protected CollaboratorAccountLinks $links,
        protected ApplicationEmailCopy $copy
    ) {
        parent::__construct($collaborators, $jwt, $canRender, $templates, $envelope, $tenantBinding);
    }

    /**
     * Renders a decision email: the platform's own when it has one, else the
     * template with the fixed wording.
     *
     * @param string $template {@see \Siren\Collaborators\Core\Interfaces\SignupEmailTemplates::APPROVED} or DECLINED.
     * @param callable(): array<string, mixed> $variables The template's variables, read only when the template renders.
     * @throws DatastoreErrorException When a value could not be read, so the email job tries again.
     */
    protected function renderDecision(string $template, string $subject, Collaborator $collaborator, callable $variables): ComposedEmail
    {
        return $this->copy->email($template, $collaborator)
            ?? $this->render($template, $subject, $collaborator, $variables());
    }

    /**
     * The names of every program, distributor and group the collaborator is
     * in now.
     *
     * @return array{programs: list<string>, distributors: list<string>, groups: list<string>}
     * @throws DatastoreErrorException
     */
    protected function heldMemberships(Collaborator $collaborator): array
    {
        $held = new CollaboratorMembershipsNaming($collaborator->getId());
        $this->events->broadcast($held);

        return [
            'programs' => $this->programNames($this->programs->getCollaboratorPrograms($collaborator->getId(), self::LISTED)),
            'distributors' => $held->getNames(CollaboratorMembershipsNaming::DISTRIBUTORS),
            'groups' => $held->getNames(CollaboratorMembershipsNaming::GROUPS),
        ];
    }

    /**
     * @param Program[] $programs
     * @return list<string>
     */
    protected function programNames(array $programs): array
    {
        $names = [];

        foreach ($programs as $program) {
            $name = trim((string) $program->getName());

            if ($name !== '') {
                $names[] = $name;
            }
        }

        return $names;
    }
}
