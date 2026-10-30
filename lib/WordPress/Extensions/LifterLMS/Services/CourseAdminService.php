<?php

namespace Siren\WordPress\Extensions\LifterLMS\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Services\ProductOwnerService;
use Siren\WordPress\Integration\Services\ProductOwnersPanel;
use Siren\WordPress\Integration\Traits\ProvidesAdminFormAllowedHtml;

/**
 * The product owners box on LifterLMS's course and membership screens.
 *
 * A LifterLMS order sells a course or a membership, so each is a product
 * whose owners are kept under `llms_product`. The box is the field every
 * product screen shows ({@see ProductOwnersPanel}): up to ten collaborators,
 * saved with the course or membership, and cleared when it is deleted for
 * good.
 *
 * The first instructor is the default owner, when they are a collaborator.
 * It applies only while the product has no owners and nobody has chosen its
 * owners in the box: the box offers the instructor until someone saves a
 * choice, and a save that does not come from the box, such as an import,
 * sets the instructor as the owner. Once a person saves the box, even with no
 * owners, the instructor is never set over their choice.
 */
class CourseAdminService
{
    use ProvidesAdminFormAllowedHtml;

    public const PLATFORM = 'llms';

    /** The course and membership post types, LifterLMS's products. */
    public const POST_TYPES = ['course', 'llms_membership'];

    /** The id of the box on the course and membership screens. */
    public const META_BOX_ID = 'llms_siren_product_owners';

    /** Post meta set once a person saves the box, so the default never overwrites their choice. */
    public const CHOSEN_META = '_siren_product_owners_chosen';

    public function __construct(
        protected ProductOwnersPanel $panel,
        protected ProductOwnerService $owners,
        protected MappingDatastore $mappings,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Adds the box to the course and membership screens.
     */
    protected function addMetaBoxes(): void
    {
        add_meta_box(
            self::META_BOX_ID,
            __('Product owners', 'siren-affiliates'),
            [$this, 'renderMetaBox'],
            self::POST_TYPES,
            'normal',
            'default'
        );
    }

    /**
     * The box's content: the product owners field, offering the first
     * instructor while no owners have been chosen.
     *
     * @param mixed $post
     */
    public function renderMetaBox($post = null): void
    {
        $postId = is_object($post) && isset($post->ID) ? (int) $post->ID : (int) get_the_ID();
        $defaults = $this->hasChosenOwners($postId) ? [] : $this->instructorCollaboratorIds($postId);

        echo wp_kses(
            '<div id="siren_collaborator_data">' . $this->panel->render(self::PLATFORM, $postId, $defaults) . '</div>',
            $this->getAdminFormAllowedHtml()
        );
    }

    /**
     * A course or membership was saved. A save from the box keeps the owners
     * the person chose. Any other save sets the first instructor as the
     * owner, but only while there are no owners and nobody has chosen them.
     *
     * @param mixed $postId
     */
    public function handleSave($postId): void
    {
        $postId = is_numeric($postId) ? (int) $postId : 0;

        if ($postId <= 0 || (function_exists('wp_is_post_revision') && wp_is_post_revision($postId))) {
            return;
        }

        // The nonce is checked before the owners are read.
        if ($this->panel->wasSent($_POST)) {
            if (current_user_can('edit_post', $postId) && $this->panel->save(self::PLATFORM, $postId, $_POST)) {
                update_post_meta($postId, self::CHOSEN_META, '1');
            }

            return;
        }

        $this->applyDefaultOwner($postId);
    }

    /**
     * Sets the first instructor as the owner of a course or membership that
     * has no owners and whose owners nobody chose.
     */
    public function applyDefaultOwner(int $postId): void
    {
        // Owners that can't be read are never taken for none.
        if ($this->hasChosenOwners($postId) || $this->panel->ownerIds(self::PLATFORM, $postId) !== []) {
            return;
        }

        $defaults = $this->instructorCollaboratorIds($postId);

        if ($defaults === []) {
            return;
        }

        try {
            $this->owners->replace(ProductOwnerService::typeFor(self::PLATFORM), (string) $postId, $defaults);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Whether a person saved the box for this course or membership.
     */
    public function hasChosenOwners(int $postId): bool
    {
        return $postId > 0 && get_post_meta($postId, self::CHOSEN_META, true) === '1';
    }

    /**
     * The collaborator the first instructor is, as a list of one, or none
     * when the course has no instructor or the instructor is no collaborator.
     *
     * @return list<int>
     */
    public function instructorCollaboratorIds(int $postId): array
    {
        $product = $postId > 0 && function_exists('llms_get_post') ? llms_get_post($postId) : null;

        if (!is_object($product) || !method_exists($product, 'get_instructors')) {
            return [];
        }

        $instructors = $product->get_instructors();
        $first = is_array($instructors) ? reset($instructors) : null;
        $userId = is_array($first) ? ($first['id'] ?? null) : null;

        if (!is_numeric($userId) || (int) $userId <= 0) {
            return [];
        }

        try {
            return [$this->mappings->getByExternalId((int) $userId, 'user', 'collaborator')->getLocalId()];
        } catch (RecordNotFoundException $e) {
            return [];
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return [];
        }
    }

    /**
     * Removes the owners of a course or membership deleted for good.
     *
     * @param mixed $postId
     */
    protected function handleDelete($postId): void
    {
        if (is_numeric($postId) && in_array(get_post_type((int) $postId), self::POST_TYPES, true)) {
            $this->panel->forget(self::PLATFORM, (int) $postId);
        }
    }

    protected function enqueueScripts(): void
    {
        $screen = get_current_screen();

        if (isset($screen->post_type) && in_array($screen->post_type, self::POST_TYPES, true)) {
            $this->panel->enqueue();
        }
    }

    public function init(): void
    {
        add_action('add_meta_boxes', fn() => $this->addMetaBoxes());
        add_action('admin_enqueue_scripts', fn() => $this->enqueueScripts());

        foreach (self::POST_TYPES as $postType) {
            add_action('save_post_' . $postType, fn($postId) => $this->handleSave($postId));
        }

        add_action('before_delete_post', fn($postId) => $this->handleDelete($postId));
    }
}
