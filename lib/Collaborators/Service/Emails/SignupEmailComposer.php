<?php

namespace Siren\Collaborators\Service\Emails;

use DateTime;
use Siren\Vendor\PHPNomad\Auth\Builders\JwtPayloadBuilder;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Collaborators\Core\Events\SignupMembershipsNaming;
use Siren\Vendor\PHPNomad\Auth\Services\JwtService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Interfaces\SignupEmailEnvelope;
use Siren\Collaborators\Core\Interfaces\SignupEmailTemplates;
use Siren\Collaborators\Core\Interfaces\SignupFormTenantBinding;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Jobs\Core\Interfaces\EmailComposer;
use Siren\Jobs\Core\Models\ComposedEmail;

/**
 * What the signup flow's emails share when their job renders them: the
 * collaborator they are about, a signed link that works for a day from the
 * try that sends it, and the platform's template, subject and headers.
 *
 * The job stores the org's tenant claims from when the email was queued.
 * The link is signed with the claims of the org the job runs under, and the
 * two must agree, so a job can never mail one org's link from another.
 */
abstract class SignupEmailComposer implements EmailComposer
{
    /** How long a link in a signup email works, from the try that sends it. */
    protected const LINK_LIFETIME = '+1 day';

    public function __construct(
        protected CollaboratorDatastore $collaborators,
        protected JwtService $jwt,
        protected CanRender $canRender,
        protected SignupEmailTemplates $templates,
        protected SignupEmailEnvelope $envelope,
        protected SignupFormTenantBinding $tenantBinding
    ) {
    }

    /**
     * The collaborator the email is about.
     *
     * @param array<string, mixed> $data
     * @throws RecordNotFoundException When the collaborator was deleted since.
     * @throws DatastoreErrorException
     */
    protected function collaborator(array $data): Collaborator
    {
        $collaborator = $this->collaborators->find((int) ($data['collaboratorId'] ?? 0));

        if (!$collaborator instanceof Collaborator) {
            throw new RecordNotFoundException('The collaborator the email is about is gone.');
        }

        return $collaborator;
    }

    /**
     * A link payload that works from now for a day, naming the org the job
     * runs under.
     *
     * @param array<string, mixed> $data
     * @throws \RuntimeException When the job runs under another org than the one that queued it.
     */
    protected function linkBuilder(array $data): JwtPayloadBuilder
    {
        $claims = $this->sameOrgClaims($data);

        $now = new DateTime();
        $builder = (new JwtPayloadBuilder())
            ->setExpirationTime((new DateTime())->modify(self::LINK_LIFETIME))
            ->setNotBefore($now)
            ->setIssuedAt($now);

        foreach ($claims as $claim => $value) {
            $builder->set($claim, $value);
        }

        return $builder;
    }

    /**
     * The tenant claims of the org the job runs under, which must be the org
     * that queued it, so a job can never mail one org's collaborator from
     * another.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     * @throws \RuntimeException When the job runs under another org than the one that queued it.
     */
    protected function sameOrgClaims(array $data): array
    {
        $claims = $this->tenantBinding->getClaims();
        $queuedFor = is_array($data['tenantClaims'] ?? null) ? $data['tenantClaims'] : [];

        if ($claims != $queuedFor) {
            throw new \RuntimeException('The email job runs under another organization than the one that queued it, so it was not sent.');
        }

        return $claims;
    }

    /**
     * The extra memberships an approval email asks for: the ids its link
     * carries, and the names its template lists. Only Siren Cloud's
     * application forms name any, and each domain names its own
     * ({@see SignupMembershipsNaming}).
     *
     * @param array<string, mixed> $data The job's data, with `distributorIds` and `groupIds` when the signup named any.
     * @return array{distributorIds: list<int>, groupIds: list<int>, distributors: list<string>, groups: list<string>}
     */
    protected function memberships(EventStrategy $events, array $data): array
    {
        $distributorIds = array_values(array_map('intval', (array) ($data['distributorIds'] ?? [])));
        $groupIds = array_values(array_map('intval', (array) ($data['groupIds'] ?? [])));
        $names = new SignupMembershipsNaming([
            SignupMembershipsNaming::DISTRIBUTORS => $distributorIds,
            SignupMembershipsNaming::GROUPS => $groupIds,
        ]);

        if ($distributorIds !== [] || $groupIds !== []) {
            $events->broadcast($names);
        }

        return [
            'distributorIds' => $distributorIds,
            'groupIds' => $groupIds,
            'distributors' => $names->getNames(SignupMembershipsNaming::DISTRIBUTORS),
            'groups' => $names->getNames(SignupMembershipsNaming::GROUPS),
        ];
    }

    /**
     * Renders the template into an HTML email with the platform's subject
     * and headers, such as a Reply-To on Siren Cloud.
     *
     * @param string $template One of the {@see SignupEmailTemplates} constants.
     * @param array<string, mixed> $variables
     */
    protected function render(string $template, string $subject, Collaborator $collaborator, array $variables): ComposedEmail
    {
        return new ComposedEmail(
            $this->envelope->subject($template, $subject),
            $this->canRender->render(
                $this->templates->getPath($template),
                $this->envelope->variables($template) + $variables
            ),
            $this->headers($template, $collaborator)
        );
    }

    /**
     * The email's headers, with the platform's own, such as a Reply-To on
     * Siren Cloud.
     *
     * @param string $template One of the {@see SignupEmailTemplates} constants.
     * @return list<string>
     */
    protected function headers(string $template, Collaborator $collaborator): array
    {
        $headers = ['Content-Type: text/html; charset=UTF-8'];

        foreach ($this->envelope->headers($template, $collaborator) as $name => $value) {
            $headers[] = $name . ': ' . $value;
        }

        return $headers;
    }
}
