<?php

namespace Siren\WordPress\Extensions\GravityForms\Services;

use Siren\Vendor\Novatorius\Blueprint\BlueprintProcessor;
use Siren\Vendor\Novatorius\Blueprint\PlaceholderDefinition;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Programs\Core\Models\Program;

class SirenMergeTagProvider
{
    protected CollaboratorDatastore $collaboratorDatastore;
    protected ProgramDatastore $programDatastore;
    protected CollaboratorAliasesDatastore $aliasesDatastore;
    protected LoggerStrategy $logger;

    public function __construct(
        CollaboratorDatastore $collaboratorDatastore,
        ProgramDatastore $programDatastore,
        CollaboratorAliasesDatastore $aliasesDatastore,
        LoggerStrategy $logger
    )
    {
        $this->collaboratorDatastore = $collaboratorDatastore;
        $this->programDatastore = $programDatastore;
        $this->aliasesDatastore = $aliasesDatastore;
        $this->logger = $logger;
    }

    /**
     * Initialize merge tag hooks
     */
    public function init()
    {
        add_filter('gform_replace_merge_tags', [$this, 'replaceMergeTags'], 10, 7);
        add_filter('gform_custom_merge_tags', [$this, 'addCustomMergeTags'], 10, 4);
    }

    /**
     * Add custom merge tags to the merge tag dropdown
     *
     * @param array $merge_tags
     * @param int $form_id
     * @param array $fields
     * @param string $element_id
     * @return array
     */
    public function addCustomMergeTags($merge_tags, $form_id, $fields, $element_id)
    {
        $merge_tags[] = [
            'label' => 'Siren: Collaborator ID',
            'tag' => '{siren_collaborator_id}',
        ];

        $merge_tags[] = [
            'label' => 'Siren: Collaborator Email',
            'tag' => '{siren_collaborator_email}',
        ];

        $merge_tags[] = [
            'label' => 'Siren: Collaborator Tracking Code',
            'tag' => '{siren_collaborator_tracking_code}',
        ];

        $merge_tags[] = [
            'label' => 'Siren: Program Names',
            'tag' => '{siren_program_names}',
        ];

        $merge_tags[] = [
            'label' => 'Siren: Program IDs',
            'tag' => '{siren_program_ids}',
        ];

        return $merge_tags;
    }

    /**
     * Replace Siren merge tags with their values
     *
     * @param string $text
     * @param array $form
     * @param array $entry
     * @param bool $url_encode
     * @param bool $esc_html
     * @param bool $nl2br
     * @param string $format
     * @return string
     */
    public function replaceMergeTags($text, $form, $entry, $url_encode, $esc_html, $nl2br, $format)
    {
        // Check if this entry has Siren data
        $entryId = Arr::get(Arr::wrap($entry), 'id');
        if (!$entryId) {
            return $text;
        }

        // Get stored Siren data from entry meta
        $programIds = gform_get_meta($entryId, 'siren_program_ids');
        $collaboratorEmail = gform_get_meta($entryId, 'siren_collaborator_email');

        if (empty($programIds) || empty($collaboratorEmail)) {
            return $text;
        }

        try {
            // Get collaborator
            /** @var Collaborator $collaborator */
            $collaborator = $this->collaboratorDatastore->findBy('email', $collaboratorEmail);

            // Get tracking code
            $trackingCode = '';
            try {
                $trackingAlias = $this->aliasesDatastore->getAliasForCollaborator($collaborator->getId(), 'tracking');
                $trackingCode = $trackingAlias->getCode();
            } catch (RecordNotFoundException $e) {
                // Tracking code doesn't exist yet - this is okay, just leave it empty
                $this->logger->debug('No tracking alias found for collaborator ' . $collaborator->getId());
            }

            // Get programs
            $programs = $this->programDatastore->findMultiple($programIds);
            $programNames = array_map(fn(Program $p) => $p->getName(), $programs);

            // Build the placeholder values
            $placeholders = [
                'siren_collaborator_id' => $collaborator->getId(),
                'siren_collaborator_email' => $collaborator->getEmail(),
                'siren_collaborator_tracking_code' => $trackingCode,
                'siren_program_names' => implode(', ', $programNames),
                'siren_program_ids' => implode(', ', $programIds),
            ];

            // Use Blueprint to replace all placeholders
            $definition = new PlaceholderDefinition('{', '}', $placeholders);
            $text = (new BlueprintProcessor($text))
                ->processDefinition($definition)
                ->toString();

        } catch (\Exception $e) {
            $this->logger->logException($e);
        }

        return $text;
    }
}
