<?php

namespace Siren\WordPress\Extensions\NinjaForms\Listeners;

use Siren\Collaborators\Core\Services\CollaboratorDisplayName;
use Siren\Extensions\Core\Enums\StoreFeature;
use Siren\Extensions\Core\Interfaces\StoreFeatureGate;
use Siren\Vendor\PHPNomad\Core\Events\Ready;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;


/**
 * Adds a form-level "Assign to Collaborator" setting to Ninja Forms forms and persists the
 * chosen form→collaborator mapping, so submissions credit an EXISTING collaborator with an
 * engagement. The read side lives in core (CollaboratorFormSubmitted reads the 'nf_form'
 * mapping when a Sale/LeadTriggered event fires for the form).
 *
 * Registered as a Ready event handler (see Integration::getListeners) — the idiomatic PHPNomad
 * replacement for the old service-with-init(), mirroring InitializeGravityFormsAddon.
 *
 * @implements CanHandle<Ready>
 */
class RegisterFormCollaboratorAssignment implements CanHandle
{

    /**
     * Mapping external type for a Ninja Forms form-level binding. Must match the type the
     * SaleTriggered/LeadTriggered events carry (the source map registers 'nf' => 'nf_form'),
     * which CollaboratorFormSubmitted reads back.
     */
    protected const EXTERNAL_TYPE = 'nf_form';

    protected const SETTING_KEY = 'siren_form_collaborator';

    public function __construct(
        protected CollaboratorDatastore $collaboratorDatastore,
        protected MappingDatastore $mappingDatastore,
        protected LoggerStrategy $logger,
        protected ?StoreFeatureGate $features = null
    ) {

    }


    /**
     * Register the form-settings field and the save hook. Fires on the Siren Ready event.
     *
     * Both hooks fire on admin requests (form builder render / form save), well after
     * `init`, so there is no plugin-load-order race here — unlike the action/merge-tag
     * registries, which Ninja Forms builds at plugins_loaded.
     *
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        if ($this->features !== null && !$this->features->shows(StoreFeature::RecordLinkPanels)) {
            return;
        }

        add_filter('ninja_forms_form_display_settings', [$this, 'addCollaboratorSetting']);
        add_action('ninja_forms_save_form', [$this, 'saveFormCollaborator']);
    }


    /**
     * Adds the "Assign to Collaborator" dropdown to a form's display settings.
     *
     * @param array<string,mixed> $settings
     * @return array<string,mixed>
     */
    public function addCollaboratorSetting(array $settings): array
    {
        $settings[self::SETTING_KEY] = [
            'name'    => self::SETTING_KEY,
            'type'    => 'select',
            'label'   => esc_html__('Assign to Collaborator (Siren)', 'siren-affiliates'),
            'width'   => 'full',
            'group'   => 'primary',
            'value'   => '',
            'options' => $this->getCollaboratorOptions(),
            'help'    => esc_html__(
                'When this form is submitted, an engagement is recorded for the selected collaborator.',
                'siren-affiliates'
            ),
        ];

        return $settings;
    }

    /**
     * Active collaborators formatted as Ninja Forms select options.
     *
     * @return array<int,array<string,string>>
     */
    protected function getCollaboratorOptions(): array
    {
        $options = [
            ['label' => esc_html__('— Select a collaborator —', 'siren-affiliates'), 'value' => ''],
        ];

        try {
            $collaborators = $this->collaboratorDatastore->andWhere([
                ['column' => 'status', 'operator' => '=', 'value' => 'active'],
            ]);

            foreach ($collaborators as $collaborator) {
                /** @var Collaborator $collaborator */
                $options[] = [
                    'label' => CollaboratorDisplayName::forMerchant($collaborator) . ' (#' . $collaborator->getId() . ')',
                    'value' => (string) $collaborator->getId(),
                ];
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        return $options;
    }

    /**
     * Persists (or clears) the form→collaborator mapping when a form is saved.
     *
     * @param int|string $formId
     */
    public function saveFormCollaborator($formId): void
    {
        if (!function_exists('Ninja_Forms')) {
            return;
        }

        $form = Ninja_Forms()->form($formId)->get();
        $collaboratorId = (int) $form->get_setting(self::SETTING_KEY, '');

        try {
            // Replace any existing form-level mapping for this form. Only the bare form id is
            // bound at form level — transaction mappings use the composite "formId__subId"
            // external id, so this never touches those.
            $this->mappingDatastore->deleteMappingsForExternalId((int) $formId, self::EXTERNAL_TYPE);

            if ($collaboratorId > 0) {
                $this->mappingDatastore->create([
                    'externalId'   => (string) $formId,
                    'localId'      => $collaboratorId,
                    'localType'    => 'collaborator',
                    'externalType' => self::EXTERNAL_TYPE,
                ]);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

}