<?php

namespace Siren\WordPress\Extensions\NinjaForms\Services;

use NF_Abstracts_Action;
use Siren\Collaborators\Core\Events\CollaboratorSubmissionReceived;
use Siren\Collaborators\Core\Factories\CollaboratorSubmissionConfigurationFactory;
use Siren\Collaborators\Core\Models\Builder\CollaboratorBuilder;
use Siren\Collaborators\Core\Services\CollaboratorSubmissionService;
use Siren\Collaborators\Service\Services\SignupMembershipChoices;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;

/**
 * Ninja Forms custom Action that registers the submitter as a Siren collaborator.
 *
 * This is the Ninja Forms equivalent of the Gravity Forms collaborator-signup feed
 * (SirenGFAddOn::process_feed). Ninja Forms has no feed framework, so the parity-correct
 * mechanism is a custom Action (the "Emails & Actions" unit) that extends
 * NF_Abstracts_Action. It lives under Services/ to keep the same folder layout as the
 * Gravity Forms sibling, whose signup logic also lives in Services/.
 *
 * The Action is injected with its Siren dependencies via the `ninja_forms_register_actions`
 * filter (see RegisterNinjaFormsExtensions), which lets us bypass Ninja Forms' default
 * no-arg instantiation. All core collaborator machinery is reused untouched — this class
 * only adapts a Ninja Forms submission into a source-agnostic CollaboratorSubmissionReceived
 * event.
 */
class CollaboratorSignupAction extends NF_Abstracts_Action
{
    /**
     * The Ninja Forms action type/key. Also the key under which this Action is stored in
     * Ninja_Forms()->actions. Exposed as a constant so the registration listener can
     * reference it without calling the parent's get_name() (whose class Ninja Forms only
     * defines at runtime).
     */
    public const ACTION_NAME = 'siren_collaborator_signup';

    protected CollaboratorSubmissionService $submissionService;

    protected ProgramDatastore $programDatastore;

    protected SignupMembershipChoices $membershipChoices;

    public function __construct(
        CollaboratorSubmissionService $submissionService,
        ProgramDatastore $programDatastore,
        SignupMembershipChoices $membershipChoices
    ) {
        parent::__construct();

        $this->submissionService = $submissionService;
        $this->programDatastore  = $programDatastore;
        $this->membershipChoices = $membershipChoices;

        $this->_name     = self::ACTION_NAME;
        $this->_timing   = 'normal';
        // Run before the Email action (default priority 10) so {siren_*} merge tags in the
        // form's notification resolve against the just-created collaborator.
        $this->_priority = '5';

        add_action('init', [$this, 'initHook']);
    }

    /**
     * Load translatable name + settings on `init` (Ninja Forms idiom — mirrors the core
     * Email/Save actions, which build their settings here so translations are ready).
     */
    public function initHook(): void
    {
        $this->_nicename = esc_html__('Siren Collaborator Signup', 'siren-affiliates');
        $this->_settings = array_merge($this->_settings, $this->buildSettings());
    }

    /**
     * Runs on submission. Action settings arrive with merge tags already resolved
     * (Ninja Forms applies `ninja_forms_run_action_settings` before calling process), so
     * the {field:...} tokens in the mapping fields already hold the submitted values.
     *
     * The parameters are intentionally untyped: the parent
     * NF_Abstracts_Action::process($action_id, $form_id, $data) declares no types, and PHP
     * forbids an override from narrowing them (it would be an LSP violation / fatal error).
     * Ninja Forms passes the resolved settings array as the first argument despite the
     * parent's legacy `$action_id` name — see the action loop in NF's Submission controller.
     *
     * @param array<string,mixed> $action_settings
     * @param int $form_id
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function process($action_settings, $form_id, $data)
    {
        $email    = trim((string) ($action_settings['siren_email'] ?? ''));
        $fullName = trim((string) ($action_settings['siren_full_name'] ?? ''));
        $nickname = trim((string) ($action_settings['siren_nickname'] ?? ''));

        // Only the email is required. No email → nothing to register; let the rest of the
        // submission proceed.
        //
        // Full name and nickname are optional, but they are passed below as (possibly
        // empty) strings — never null. The Collaborator model types both as non-nullable
        // strings, and CollaboratorBuilder::build() drops null values entirely (which would
        // store SQL NULL and break the model's rehydration). An empty string is a valid,
        // safe value; a null is not.
        if ($email === '') {
            return $data;
        }

        $programId  = (int) ($action_settings['siren_program'] ?? 0);
        $programIds = $programId > 0 ? [$programId] : [];

        // Like the program, one distributor and one group. The plan decides
        // whether they join, so an action saved on a higher plan is harmless
        // after a downgrade.
        $distributorId  = (int) ($action_settings['siren_distributor'] ?? 0);
        $groupId        = (int) ($action_settings['siren_group'] ?? 0);

        $status          = ($action_settings['siren_status'] ?? 'pending') === 'active' ? 'active' : 'pending';
        $approveExisting = (bool) ($action_settings['siren_approve_existing'] ?? false);

        $collaboratorBuilder = (new CollaboratorBuilder())
            ->setEmail($email)
            ->setFullName($fullName)
            ->setNickname($nickname)
            ->setStatus($status);

        $this->submissionService->submitCollaboratorRequest(
            new CollaboratorSubmissionReceived(
                $collaboratorBuilder,
                new CollaboratorSubmissionConfigurationFactory(
                    $programIds,
                    $approveExisting,
                    null,
                    $distributorId > 0 ? [$distributorId] : [],
                    $groupId > 0 ? [$groupId] : []
                ),
                'ninja_forms'
            )
        );

        return $data;
    }

    /**
     * Builds the Action's settings shown in the form builder's Actions tab.
     *
     * @return array<string,array<string,mixed>>
     */
    protected function buildSettings(): array
    {
        return [
            'siren_program' => [
                'name'    => 'siren_program',
                'type'    => 'select',
                'group'   => 'primary',
                'label'   => esc_html__('Program', 'siren-affiliates'),
                'options' => $this->getProgramOptions(),
                'width'   => 'full',
                'value'   => '',
            ],
            ...$this->buildMembershipSettings(),
            'siren_status' => [
                'name'    => 'siren_status',
                'type'    => 'select',
                'group'   => 'primary',
                'label'   => esc_html__('Status for new signups', 'siren-affiliates'),
                'options' => [
                    ['label' => esc_html__('Pending', 'siren-affiliates'), 'value' => 'pending'],
                    ['label' => esc_html__('Active', 'siren-affiliates'),  'value' => 'active'],
                ],
                'width'   => 'one-half',
                'value'   => 'pending',
            ],
            'siren_approve_existing' => [
                'name'  => 'siren_approve_existing',
                'type'  => 'toggle',
                'group' => 'primary',
                'label' => esc_html__('Auto-approve existing collaborators for this program', 'siren-affiliates'),
                'value' => 0,
            ],
            'siren_email' => [
                'name'           => 'siren_email',
                'type'           => 'textbox',
                'group'          => 'primary',
                'label'          => esc_html__('Email field', 'siren-affiliates'),
                'placeholder'    => '{field:email}',
                'use_merge_tags' => ['include' => ['fields']],
                'width'          => 'full',
                'value'          => '',
            ],
            'siren_full_name' => [
                'name'           => 'siren_full_name',
                'type'           => 'textbox',
                'group'          => 'primary',
                'label'          => esc_html__('Full name field', 'siren-affiliates'),
                'placeholder'    => '{field:name}',
                'use_merge_tags' => ['include' => ['fields']],
                'width'          => 'one-half',
                'value'          => '',
            ],
            'siren_nickname' => [
                'name'           => 'siren_nickname',
                'type'           => 'textbox',
                'group'          => 'primary',
                'label'          => esc_html__('Nickname field', 'siren-affiliates'),
                'placeholder'    => '{field:nickname}',
                'use_merge_tags' => ['include' => ['fields']],
                'width'          => 'one-half',
                'value'          => '',
            ],
        ];
    }

    /**
     * The distributor and collaborator group dropdowns, each only while the
     * plan includes it and there is something to choose.
     *
     * @return array<string,array<string,mixed>>
     */
    protected function buildMembershipSettings(): array
    {
        $settings = [];

        $distributors = $this->membershipChoices->distributors();
        if ($distributors !== []) {
            $settings['siren_distributor'] = [
                'name'    => 'siren_distributor',
                'type'    => 'select',
                'group'   => 'primary',
                'label'   => esc_html__('Distributor', 'siren-affiliates'),
                'options' => $this->membershipOptions(esc_html__('— No distributor —', 'siren-affiliates'), $distributors),
                'width'   => 'full',
                'value'   => '',
            ];
        }

        $groups = $this->membershipChoices->groups();
        if ($groups !== []) {
            $settings['siren_group'] = [
                'name'    => 'siren_group',
                'type'    => 'select',
                'group'   => 'primary',
                'label'   => esc_html__('Collaborator group', 'siren-affiliates'),
                'options' => $this->membershipOptions(esc_html__('— No collaborator group —', 'siren-affiliates'), $groups),
                'width'   => 'full',
                'value'   => '',
            ];
        }

        return $settings;
    }

    /**
     * @param list<array{id: int, name: string}> $records
     * @return array<int,array<string,string>>
     */
    protected function membershipOptions(string $none, array $records): array
    {
        $options = [['label' => $none, 'value' => '']];

        foreach ($records as $record) {
            $options[] = ['label' => $record['name'], 'value' => (string) $record['id']];
        }

        return $options;
    }

    /**
     * Program choices for the settings dropdown.
     *
     * @return array<int,array<string,string>>
     */
    protected function getProgramOptions(): array
    {
        $options = [
            ['label' => esc_html__('— Select a program —', 'siren-affiliates'), 'value' => ''],
        ];

        try {
            foreach ($this->programDatastore->andWhere([]) as $program) {
                $options[] = [
                    'label' => $program->getName(),
                    'value' => (string) $program->getId(),
                ];
            }
        } catch (\Throwable $e) {
            // Datastore unavailable at build time — show the placeholder option only.
        }

        return $options;
    }
}
