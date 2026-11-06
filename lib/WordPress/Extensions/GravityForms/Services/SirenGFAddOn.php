<?php

namespace Siren\WordPress\Extensions\GravityForms\Services;

use Siren\Collaborators\Core\Services\CollaboratorDisplayName;
use GFFeedAddOn;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Collaborators\Core\Events\CollaboratorSubmissionReceived;
use Siren\Collaborators\Core\Factories\CollaboratorSubmissionConfigurationFactory;
use Siren\Collaborators\Core\Models\Builder\CollaboratorBuilder;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Programs\Core\Models\Program;
use Siren\Collaborators\Core\Services\CollaboratorSubmissionService;
use Siren\Collaborators\Service\Services\SignupMembershipChoices;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;

defined('ABSPATH') || exit;

// Include the Gravity Forms Add-On Framework
if (!class_exists('GFForms')) {
    die();
}

\GFForms::include_feed_addon_framework();

class SirenGFAddOn extends GFFeedAddOn
{
    protected $_version = '1.0';
    protected $_min_gravityforms_version = '2.5';
    protected $_slug = 'siren-gravity-forms';
    protected $_path = 'siren/siren.php';
    protected $_full_path = __FILE__;
    protected $_title = 'Siren for Gravity Forms';
    protected $_short_title = 'Siren';

    /** The feed setting that holds a checked distributor, followed by its id. */
    protected const DISTRIBUTOR_PREFIX = 'distributor_';

    /** The feed setting that holds a checked collaborator group, followed by its id. */
    protected const GROUP_PREFIX = 'group_';

    protected CollaboratorDatastore $collaboratorDatastore;
    protected MappingDatastore $mappingDatastore;
    protected ProgramDatastore $programDatastore;
    protected CollaboratorSubmissionService $collaboratorSubmissionService;
    protected SignupMembershipChoices $membershipChoices;

    public function __construct(
        CollaboratorDatastore $collaboratorDatastore,
        MappingDatastore $mappingDatastore,
        ProgramDatastore $programDatastore,
        CollaboratorSubmissionService $collaboratorSubmissionService,
        SignupMembershipChoices $membershipChoices
    ) {
        parent::__construct();
        $this->collaboratorDatastore = $collaboratorDatastore;
        $this->mappingDatastore = $mappingDatastore;
        $this->programDatastore = $programDatastore;
        $this->collaboratorSubmissionService = $collaboratorSubmissionService;
        $this->membershipChoices = $membershipChoices;
    }

    /**
     * Get SVG icon for Siren tab
     */
    public function get_menu_icon()
    {
        return '<svg width="20" height="23" viewBox="0 0 108 125" fill="currentColor" xmlns="http://www.w3.org/2000/svg">
            <path d="M86.0983 68.3099C87.018 64.9332 86.7193 61.4296 85.3438 58.2916L89.6583 55.7916C91.7028 60.0928 92.1367 64.9259 90.8932 69.5812C89.5176 74.8018 86.1801 79.1488 81.522 81.8478L42.5842 104.41L64.3653 77.1975L63.7608 86.3947L79.0437 77.5391C82.5635 75.4994 85.0545 72.2176 86.0983 68.3099Z" fill="currentColor"/>
            <path fill-rule="evenodd" clip-rule="evenodd" d="M0.0157207 31.1568L53.7852 0L107.54 31.1544L107.545 93.4531L53.7758 124.61L0 93.4677L0.0157207 31.1568ZM53.7774 118.146L101.967 90.2228L101.958 45.3325L46.1065 77.6957C43.015 79.4866 39.5729 80.4183 36.0955 80.3939C34.3309 80.411 32.5961 80.1811 30.8692 79.7168C28.7705 79.1522 26.8423 78.2877 25.0847 77.1231L30.1499 74.1877C30.7788 74.4843 31.4595 74.7218 32.1363 74.904C36.0641 75.9601 40.1287 75.4144 43.6273 73.387L80.3752 52.0935C75.6967 48.6865 69.2442 48.1167 63.8991 51.2137L5.57928 85.0073L5.58085 90.2341L53.7774 118.146ZM61.4208 46.9052C69.1695 42.415 78.675 43.7147 84.9688 49.4318L101.948 39.5935L101.959 34.3882L53.7711 6.44246L5.58163 34.3654L5.56906 79.2683L19.2854 71.3205C19.1855 71.1473 19.0755 70.9803 18.9647 70.8132C18.8554 70.6479 18.7461 70.4827 18.6471 70.3113C15.9707 65.658 15.2451 60.2186 16.6553 55.007C18.0434 49.8081 21.3597 45.4735 26.017 42.7745L64.9548 20.2123L43.1745 47.4248L43.779 38.2274L28.4961 47.083C24.9975 49.1105 22.472 52.3832 21.4289 56.291C20.3984 60.2202 20.9203 64.3124 22.9404 67.8237C23.1511 68.19 23.4231 68.4633 23.6424 68.7956L61.4208 46.9052Z" fill="currentColor"/>
        </svg>';
    }

    /**
     * Configures the settings fields for the form settings page
     * This is for form-level settings (like assigning a collaborator for engagements)
     *
     * @param array $form The form currently being edited
     *
     * @return array
     */
    public function form_settings_fields($form)
    {
        // Get all active collaborators for the dropdown
        $collaboratorChoices = $this->getCollaboratorChoices();

        return [
            [
                'title' => 'Siren Settings',
                'fields' => [
                    [
                        'label' => 'Assign to Collaborator',
                        'type' => 'select',
                        'name' => 'siren_form_collaborator',
                        'tooltip' => 'When this form is submitted, engagements will be created for the selected collaborator.',
                        'choices' => $collaboratorChoices,
                        'default_value' => '',
                    ],
                ],
            ],
        ];
    }

    /**
     * Configures the settings which should be rendered on the feed edit page
     * This is for feed-level settings (collaborator registration)
     *
     * @return array
     */
    public function feed_settings_fields()
    {
        return [
            [
                'title' => 'Collaborator Registration Settings',
                'fields' => [
                    [
                        'label' => 'Feed Name',
                        'type' => 'text',
                        'name' => 'feedName',
                        'class' => 'medium',
                        'required' => true,
                        'tooltip' => 'Enter a name to identify this feed.',
                    ],
                    [
                        'label' => 'Programs',
                        'type' => 'checkbox',
                        'name' => 'programs',
                        'required' => true,
                        'tooltip' => 'Select which program(s) new collaborators should be registered to.',
                        'choices' => $this->getProgramChoices(),
                    ],
                    ...$this->getMembershipFields(),
                    [
                        'label' => 'Status for New Signups',
                        'type' => 'select',
                        'name' => 'statusForSignups',
                        'tooltip' => 'Choose whether new collaborators should be immediately active or require approval.',
                        'choices' => [
                            [
                                'label' => 'Pending (Requires Approval)',
                                'value' => 'pending',
                            ],
                            [
                                'label' => 'Active (Automatically Approved)',
                                'value' => 'active',
                            ],
                        ],
                        'default_value' => 'pending',
                    ],
                    [
                        'label' => 'Approve Existing Collaborators',
                        'type' => 'checkbox',
                        'name' => 'approveExisting',
                        'tooltip' => 'If enabled, existing collaborators will be automatically approved for the selected programs without requiring admin approval.',
                        'choices' => [
                            [
                                'label' => 'Automatically approve existing collaborators for new programs',
                                'name' => 'approveExisting',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'title' => 'Field Mapping',
                'description' => 'Map your form fields to collaborator data.',
                'fields' => [
                    [
                        'label' => 'Email',
                        'type' => 'field_select',
                        'name' => 'emailField',
                        'required' => true,
                        'tooltip' => 'Select the field that contains the collaborator\'s email address.',
                    ],
                    [
                        'label' => 'Full Name',
                        'type' => 'field_select',
                        'name' => 'fullNameField',
                        'required' => true,
                        'tooltip' => 'Select the field that contains the collaborator\'s full name.',
                    ],
                    [
                        'label' => 'Nickname',
                        'type' => 'field_select',
                        'name' => 'nicknameField',
                        'required' => true,
                        'tooltip' => 'Select the field that contains the collaborator\'s nickname or username.',
                    ],
                ],
            ],
            [
                'title' => 'Feed Conditions',
                'fields' => [
                    [
                        'name' => 'condition',
                        'label' => 'Condition',
                        'type' => 'feed_condition',
                        'checkbox_label' => 'Enable Condition',
                        'instructions' => 'Process this feed if',
                        'tooltip' => 'When the condition is enabled, form submissions will only be processed by this feed if the condition is met.',
                    ],
                ],
            ],
        ];
    }

    /**
     * Get choices for collaborator dropdown
     *
     * @return array
     */
    protected function getCollaboratorChoices()
    {
        $choices = [
            [
                'label' => 'Select Collaborator...',
                'value' => '',
            ]
        ];

        try {
            $collaborators = $this->collaboratorDatastore->andWhere([
                ['column' => 'status', 'operator' => '=', 'value' => 'active']
            ]);

            /** @var Collaborator $collaborator */
            foreach ($collaborators as $collaborator) {
                $choices[] = [
                    'label' => CollaboratorDisplayName::forMerchant($collaborator) . ' (' . $collaborator->getId() . ')',
                    'value' => $collaborator->getId(),
                ];
            }
        } catch (\Exception $e) {
            // Log error but don't break the form
        }

        return $choices;
    }

    /**
     * Get choices for programs checkbox
     *
     * @return array
     */
    protected function getProgramChoices()
    {
        $choices = [];

        try {
            $programs = $this->programDatastore->andWhere([]);

            /** @var Program $program */
            foreach ($programs as $program) {
                $choices[] = [
                    'label' => $program->getName() . ' (ID: ' . $program->getId() . ')',
                    'name' => 'program_' . $program->getId(),
                ];
            }
        } catch (\Exception $e) {
            // Log error but don't break the form
        }

        return $choices;
    }

    /**
     * The distributor and collaborator group checkboxes, each only while the
     * plan includes it and there is something to choose. They are saved with
     * the feed the way the programs are, one `distributor_<id>` or
     * `group_<id>` setting per choice.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function getMembershipFields()
    {
        $fields = [];

        $distributors = $this->membershipChoices->distributors();
        if ($distributors !== []) {
            $fields[] = [
                'label' => 'Distributors',
                'type' => 'checkbox',
                'name' => 'distributors',
                'tooltip' => 'Select which distributor(s) new collaborators should be added to.',
                'choices' => $this->membershipChoiceList($distributors, self::DISTRIBUTOR_PREFIX),
            ];
        }

        $groups = $this->membershipChoices->groups();
        if ($groups !== []) {
            $fields[] = [
                'label' => 'Collaborator Groups',
                'type' => 'checkbox',
                'name' => 'groups',
                'tooltip' => 'Select which collaborator group(s) new collaborators should be added to.',
                'choices' => $this->membershipChoiceList($groups, self::GROUP_PREFIX),
            ];
        }

        return $fields;
    }

    /**
     * @param list<array{id: int, name: string}> $records
     * @return array<int, array{label: string, name: string}>
     */
    protected function membershipChoiceList(array $records, string $prefix)
    {
        return array_map(
            fn(array $record) => ['label' => $record['name'] . ' (ID: ' . $record['id'] . ')', 'name' => $prefix . $record['id']],
            $records
        );
    }

    /**
     * Save form settings
     *
     * @param array $form The form currently being edited
     * @param array $settings The settings to save
     */
    public function save_form_settings($form, $settings)
    {
        $formId = Arr::get($form, 'id');
        if (!$formId) {
            return;
        }

        try {
            $collaboratorId = Arr::get($settings, 'siren_form_collaborator');
            $collaboratorId = $collaboratorId ? (int)$collaboratorId : 0;

            // Get the external type format: source_type (e.g., 'gf_form')
            $externalType = 'gf_form';

            // Clear existing mappings for this form
            $this->mappingDatastore->deleteWhere([
                ['column' => 'externalId', 'operator' => '=', 'value' => $formId],
                ['column' => 'externalType', 'operator' => '=', 'value' => $externalType],
                ['column' => 'localType', 'operator' => '=', 'value' => 'collaborator']
            ]);

            // Create new mapping if collaborator is selected
            if (!empty($collaboratorId)) {
                $this->mappingDatastore->create([
                    'externalId' => $formId,
                    'localId' => $collaboratorId,
                    'localType' => 'collaborator',
                    'externalType' => $externalType
                ]);
            }
        } catch (\Exception $e) {
            // Log error but don't break the save
        }
    }

    /**
     * Get current form settings (load saved values)
     *
     * @param array $form
     * @return array
     */
    public function get_form_settings($form)
    {
        $formId = Arr::get($form, 'id');
        if (!$formId) {
            return [];
        }

        try {
            $mappingRecords = $this->mappingDatastore->andWhere([
                ['column' => 'externalId', 'operator' => '=', 'value' => $formId],
                ['column' => 'externalType', 'operator' => '=', 'value' => 'gf_form'],
                ['column' => 'localType', 'operator' => '=', 'value' => 'collaborator']
            ]);

            if (!empty($mappingRecords)) {
                $mapping = reset($mappingRecords);
                return [
                    'siren_form_collaborator' => $mapping->getLocalId(),
                ];
            }
        } catch (\Exception $e) {
            // Return empty settings on error
        }

        return [];
    }

    /**
     * Override form_settings to show both form settings AND feeds
     *
     * @param array $form
     * @return void
     */
    public function form_settings($form)
    {
        // If we're on a feed detail page, show the feed editor
        if ($this->is_detail_page()) {
            $feed_id = $this->get_current_feed_id();
            $this->feed_edit_page($form, $feed_id);
            return;
        }

        // Otherwise, show form settings followed by feed list
        ?>
        <div class="siren-form-settings-wrapper">
            <?php
            // Show form-level settings
            // Initialize form settings renderer if not already done
            if (!$this->get_settings_renderer()) {
                // Manually initialize since parent's form_settings_init may not be called
                $sections = array_values($this->form_settings_fields($form));

                // Initialize Settings renderer
                $renderer = new \GFAddOn\GF_Settings(
                    array(
                        'capability'     => $this->get_form_settings_capabilities(),
                        'initial_values' => $this->get_form_settings($form),
                        'save_callback'  => function($values) use ($form) {
                            $this->save_form_settings($form, $values);
                        }
                    )
                );

                $sections = $this->prepare_settings_sections($sections, 'form_settings');
                $renderer->set_fields($sections);
                $this->set_settings_renderer($renderer);
            }

            $renderer = $this->get_settings_renderer();
            if ($renderer) {
                $renderer->render();
            }
            ?>

            <h3 style="margin-top: 30px;"><?php echo esc_html($this->form_settings_title()); ?></h3>
            <?php
            // Show feed list
            $this->feed_list_page($form);
            ?>
        </div>
        <?php
    }

    /**
     * Define the columns to be displayed in the feed list
     *
     * @return array
     */
    public function feed_list_columns()
    {
        return [
            'feedName' => __('Feed Name', 'siren-affiliates'),
            'programs' => __('Programs', 'siren-affiliates'),
            'statusForSignups' => __('Status', 'siren-affiliates'),
        ];
    }

    /**
     * Format the value to be displayed in the programs column
     *
     * @param array $feed The feed being included in the feed list
     *
     * @return string
     */
    public function get_column_value_programs($feed)
    {
        $programIds = $this->getSelectedProgramIds($feed);

        if (empty($programIds)) {
            return __('None', 'siren-affiliates');
        }

        try {
            $programs = $this->programDatastore->findMultiple($programIds);
            $programNames = array_map(fn($program) => $program->getName(), $programs);
            return implode(', ', $programNames);
        } catch (\Exception $e) {
            return __('Error loading programs', 'siren-affiliates');
        }
    }

    /**
     * Format the value to be displayed in the status column
     *
     * @param array $feed The feed being included in the feed list
     *
     * @return string
     */
    public function get_column_value_statusForSignups($feed)
    {
        $status = Arr::get($feed, 'meta.statusForSignups', 'pending');
        return $status === 'active' ? __('Active', 'siren-affiliates') : __('Pending', 'siren-affiliates');
    }

    /**
     * Get selected program IDs from feed settings
     *
     * @param array $feed
     * @return array
     */
    protected function getSelectedProgramIds($feed)
    {
        return $this->getSelectedIds($feed, 'program_');
    }

    /**
     * Get the ids of the checked choices that start with a prefix.
     *
     * @param array $feed
     * @return int[]
     */
    protected function getSelectedIds($feed, string $prefix)
    {
        $ids = [];
        $meta = Arr::get($feed, 'meta', []);

        foreach ($meta as $key => $value) {
            if (strpos($key, $prefix) === 0 && $value == '1' && ctype_digit(substr($key, strlen($prefix)))) {
                $ids[] = (int) substr($key, strlen($prefix));
            }
        }

        return $ids;
    }

    /**
     * Process the feed when a form is submitted
     *
     * @param array $feed The feed object to be processed
     * @param array $entry The entry object currently being processed
     * @param array $form The form object currently being processed
     *
     * @return void
     */
    public function process_feed($feed, $entry, $form)
    {
        $meta = Arr::get($feed, 'meta', []);

        // Extract field values from entry using field mapping
        $email = $this->get_field_value($form, $entry, Arr::get($meta, 'emailField'));
        $fullName = $this->get_field_value($form, $entry, Arr::get($meta, 'fullNameField'));
        $nickname = $this->get_field_value($form, $entry, Arr::get($meta, 'nicknameField'));

        if (empty($email) || empty($fullName) || empty($nickname)) {
            $this->log_error(__METHOD__ . '(): Required fields are missing.');
            return;
        }

        // Get program IDs
        $programIds = $this->getSelectedProgramIds($feed);
        if (empty($programIds)) {
            $this->log_error(__METHOD__ . '(): No programs selected.');
            return;
        }

        // Get settings
        $statusForSignups = Arr::get($meta, 'statusForSignups', 'pending');
        $approveExisting = Arr::get($meta, 'approveExisting', false) == '1';

        // Build collaborator
        $collaboratorBuilder = new CollaboratorBuilder();
        $collaboratorBuilder
            ->setStatus($statusForSignups)
            ->setEmail($email)
            ->setNickname($nickname)
            ->setFullName($fullName);

        // Build submission configuration
        // The distributors and groups join with the programs. The plan
        // decides whether they do, so a feed saved on a higher plan is
        // harmless after a downgrade.
        $submissionBuilder = new CollaboratorSubmissionConfigurationFactory(
            $programIds,
            $approveExisting,
            null,
            $this->getSelectedIds($feed, self::DISTRIBUTOR_PREFIX),
            $this->getSelectedIds($feed, self::GROUP_PREFIX)
        );

        // Submit the collaborator request
        $this->collaboratorSubmissionService->submitCollaboratorRequest(
            new CollaboratorSubmissionReceived($collaboratorBuilder, $submissionBuilder, 'gravity_forms')
        );

        // Store submission context in entry meta for merge tags
        gform_update_meta($entry['id'], 'siren_program_ids', $programIds);
        gform_update_meta($entry['id'], 'siren_status_for_signups', $statusForSignups);
        gform_update_meta($entry['id'], 'siren_approve_existing', $approveExisting);
        gform_update_meta($entry['id'], 'siren_collaborator_email', $email);

        $this->log_debug(__METHOD__ . '(): Collaborator submission completed for ' . $email);
    }
}
