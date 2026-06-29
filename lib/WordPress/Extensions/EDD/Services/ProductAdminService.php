<?php

namespace Siren\WordPress\Extensions\EDD\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolvePaths;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Mappings\Core\Datastores\Mapping\MappingDatastore;
use Siren\WordPress\Integration\Traits\ProvidesAdminFormAllowedHtml;

class ProductAdminService
{
    use ProvidesAdminFormAllowedHtml;

    public $externalType = 'edd_product';

    public function __construct(
      protected AdminEnqueueService $scripts,
      protected CanRender $render,
      protected CollaboratorDatastore $collaborators,
      protected MappingDatastore $mappings,
      protected LoggerStrategy $logger,
      protected CanResolvePaths $pathResolver
    ) {
    }

    /**
     * Renders the "Assign To Collaborator" metabox for the download post type.
     *
     * Adds a meta box for assigning a collaborator to a download post.
     * The metabox is only shown on the 'download' post type edit page.
     *
     * @return void
     */
    protected function render() : void
    {
        global $post;

        // Add Assign to collaborator metabox only on the EDD's add/update download page.
        if ($post && $post->post_type === 'download') {
            \add_meta_box(
              'edd_siren_product_collaborator',
              __('Assign To Collaborator', 'siren-affiliates'),
              [$this, 'renderMetaBox'],
              'download',
              'normal',
              'high'
            );
        }
    }

    /**
     * Displays the collaborator dropdown in the metabox.
     *
     * Renders the HTML for the collaborator selection dropdown. This method
     * is used in the "Assign To Collaborator" metabox.
     *
     * @return void
     * @throws \Siren\Vendor\PHPNomad\Template\Exceptions\TemplateNotFound If the template cannot be found.
     */
    public function renderMetaBox()
    {
        global $post;

        echo wp_kses(
            $this->render->render($this->pathResolver->getPath('edd::public/products/admin'), [
              'externalId'   => $post->ID,
              'externalType' => $this->externalType,
            ]),
            $this->getAdminFormAllowedHtml()
        );
    }

    /**
     * Saves the `edd_siren_product_collaborator` meta data when a download is created or updated.
     *
     * This method handles the saving of the collaborator information into
     * the database by mapping the collaborator to the current download.
     *
     * @param int    $productId The ID of the product (download).
     * @param object $post      The post object.
     * @param bool   $update    Whether this is an update or a new post.
     *
     * @return void
     */
    protected function handleSave($productId, $post, $update) : void
    {
        // Verify the request origin before reading any other input.
        $nonce = isset($_POST['siren_assign_edd_product_collaborator_nonce'])
            ? sanitize_text_field(wp_unslash($_POST['siren_assign_edd_product_collaborator_nonce']))
            : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'siren_assign_edd_product_collaborator')) {
            return;
        }

        if (! current_user_can('edit_post', $productId)) {
            return;
        }

        $postType = filter_input(INPUT_POST, 'post_type', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        if ('download' !== $postType) {
            return;
        }

        $collaboratorId = filter_input(INPUT_POST, 'edd_siren_product_collaborator', FILTER_SANITIZE_NUMBER_INT);
        if ($collaboratorId === null || $collaboratorId === '') {
            return;
        }

        if (edd_doing_autosave()) {
            return;
        }

        try {
            $collaboratorId = absint($collaboratorId);

            if (! empty($productId)) {
                /** @var Collaborator $collaborator */
                $collaborators = $this->collaborators->findMultiple(Arr::cast([$collaboratorId], 'int'));

                // Clear existing mappings.
                $this->mappings->deleteWhere([
                  ['column' => 'externalId', 'operator' => '=', 'value' => $productId],
                  ['column' => 'externalType', 'operator' => '=', 'value' => $this->externalType],
                  ['column' => 'localType', 'operator' => '=', 'value' => 'collaborator'],
                ]);

                // Create new mappings only if any collaborator is assigned.
                if (! empty($collaboratorId)) {
                    foreach ($collaborators as $collaborator) {
                        $this->mappings->create([
                          'externalId'   => $productId,
                          'localId'      => $collaborator->getId(),
                          'localType'    => 'collaborator',
                          'externalType' => $this->externalType,
                        ]);
                    }
                }
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Handles the deletion of a product and clears associated mappings.
     *
     * This method is triggered when a product is deleted. It removes any existing mappings related to the specified
     * product ID to ensure there are no orphaned entries in the datastore.
     *
     * @param int      $productId The ID of the product being deleted.
     * @param \WP_Post $post      The WordPress post object for the product being deleted.
     *
     * @return void
     *
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException If an error occurs during datastore operations.
     */
    protected function handleDelete(int $productId, \WP_Post $post) : void
    {
        try {
            if (! empty($productId)) {
                // Clear existing mappings.
                $this->mappings->deleteWhere([
                  ['column' => 'externalId', 'operator' => '=', 'value' => $productId],
                  ['column' => 'externalType', 'operator' => '=', 'value' => $this->externalType],
                  ['column' => 'localType', 'operator' => '=', 'value' => 'collaborator'],
                ]);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Enqueues the necessary admin scripts and styles for the download page.
     *
     * This method ensures that the required styles and scripts are loaded
     * only on the 'download' post type pages in the WordPress admin area.
     *
     * @return void
     */
    protected function enqueueScripts() : void
    {
        $screen = get_current_screen();

        if ($screen->post_type !== 'download') {
            return;
        }

        // Load styles & scripts only on the download page.
        $this->scripts->enqueueAdminScripts();
    }

    /**
     * Initializes actions and filters for the plugin.
     *
     * Registers WordPress actions and filters related to the "Assign To Collaborator"
     * metabox and handling the saving of meta data when a download is created/updated.
     *
     * @return void
     */
    public function init() : void
    {
        // Render `edd_siren_product_collaborator` metabox.
        add_action('add_meta_boxes', fn() => $this->render(), 9);
        add_action('admin_enqueue_scripts', fn() => $this->enqueueScripts());

        // Handle created/updated download action.
        add_action(
          'save_post_download',
          fn($postId, $post, $update) => $this->handleSave($postId, $post, $update),
          8,
          3
        );

        // Handle delete download action.
        add_action('delete_post_download', fn($postId, $post) => $this->handleDelete($postId, $post), 10, 2);
    }
}
