<?php

namespace Siren\WordPress\Integration\Services;

use Siren\Collaborators\Core\Services\CollaboratorDisplayName;
use Siren\Products\Core\Interfaces\ProductListingReader;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolvePaths;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolveUrls;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Mappings\Core\Exceptions\TooManyProductOwnersException;
use Siren\Mappings\Core\Services\ProductOwnerService;
use Siren\WordPress\Extensions\Core\Services\CollaboratorSelect2EnqueueService;
use Siren\WordPress\Integration\Traits\ProvidesAdminFormAllowedHtml;
use Siren\WordPress\Integration\Traits\ProvidesPluginAssetVersion;

/**
 * The product owners field every WordPress product screen shows: WooCommerce's
 * product data tab, EDD's download box, North Commerce's product form,
 * LifterLMS's course and membership box, LearnDash's course and group box,
 * and the settings of a Gravity Forms product field.
 *
 * It is one multi-select of collaborators, capped at
 * {@see ProductOwnerService::MAX_OWNERS}, beside a hidden field that holds the
 * chosen ids as text split by commas. The hidden field is what is saved, so an
 * empty selection is sent too and clears the owners, and a form that sends
 * each field once, as North Commerce's does, still sends every owner.
 *
 * Each integration places the field in its own screen, checks the person may
 * edit the product, and hands the submitted fields here. On the Siren Cloud
 * connector the owners are read and written in Siren Cloud, where the
 * product owners screen shows the same owners. There the field offers the
 * site's own collaborators and those enrolled in a program that runs on the
 * store, and its help says so ({@see CollaboratorPickerHelp}). An owner Siren
 * Cloud's screen chose from the rest of the organization still shows, and
 * stays when the product is saved.
 */
class ProductOwnersPanel
{
    use ProvidesAdminFormAllowedHtml;
    use ProvidesPluginAssetVersion;

    public const NONCE_ACTION = 'siren_product_owners';
    public const NONCE_FIELD = 'siren_product_owners_nonce';

    /** The hidden field holding the chosen owner ids, split by commas. */
    public const OWNERS_FIELD = 'siren_product_owners';

    /** The id of the multi-select. */
    public const SELECT_ID = 'siren-product-owners';

    public function __construct(
        protected CanRender $render,
        protected CanResolvePaths $paths,
        protected CanResolveUrls $urls,
        protected CollaboratorDatastore $collaborators,
        protected ProductOwnerService $owners,
        protected CollaboratorSelect2EnqueueService $select2,
        protected LoggerStrategy $logger,
        protected ?ProductListingReader $products = null,
        protected ?CollaboratorPickerHelp $pickerHelp = null
    ) {
    }

    /**
     * The field's markup, with the product's owners chosen.
     *
     * When the owners can't be read, such as when Siren Cloud does not answer
     * a connected site, the field says so and carries no owners to save, so
     * saving the product leaves its owners as they are.
     *
     * @param string $platform The integration's short name, such as `edd`.
     * @param int|string $productId The platform's product id, such as `77`, or `3__5` for a Gravity Forms product field.
     * @param list<int> $defaultOwnerIds Chosen when the product has no owners yet.
     */
    public function render(string $platform, int|string $productId, array $defaultOwnerIds = []): string
    {
        $owners = $this->owners($platform, $productId, $defaultOwnerIds);
        $otherStores = $this->otherStores($platform, $productId);
        // On a site connected to Siren Cloud, the owners of a product other
        // stores sell too are changed in Siren Cloud, where every store shows.
        $readOnly = $otherStores !== [] && $this->products?->readsFromCloud() === true;

        return wp_kses(
            $this->render->render($this->paths->getPath('wordpress-core::public/product-owners/field'), [
                'selectId' => self::SELECT_ID,
                'fieldName' => self::OWNERS_FIELD,
                'readable' => $owners !== null,
                'value' => implode(',', array_column($owners ?? [], 'id')),
                'owners' => $owners ?? [],
                'maxOwners' => ProductOwnerService::MAX_OWNERS,
                'nonceAction' => self::NONCE_ACTION,
                'nonceField' => self::NONCE_FIELD,
                'helpStyle' => self::helpStyle($platform),
                'otherStores' => $otherStores,
                'readOnly' => $readOnly,
                'pickerNote' => $this->pickerHelp?->note() ?? '',
            ]),
            $this->allowedHtml()
        );
    }

    /**
     * The other integrations the product sells through, by name, when it is
     * a Siren product also sold on other stores. Empty when it sells only
     * here, when Siren doesn't know it yet, or when it can't be read.
     *
     * @param int|string $productId
     * @return list<string>
     */
    public function otherStores(string $platform, int|string $productId): array
    {
        $productId = self::productId($productId);

        if ($productId === null || $this->products === null) {
            return [];
        }

        $product = $this->products->productOfListing($platform, $productId);
        $names = [];

        foreach ($product['listings'] ?? [] as $listing) {
            $isThis = $listing['integration'] === $platform && (string) $listing['platformId'] === $productId;

            if (!$isThis && !$listing['removed']) {
                $names[] = self::integrationName($listing['integration']);
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * The name a merchant knows an integration by.
     */
    protected static function integrationName(string $integration): string
    {
        return match ($integration) {
            'wc' => 'WooCommerce',
            'edd' => 'Easy Digital Downloads',
            'nc' => 'North Commerce',
            'llms' => 'LifterLMS',
            'ld' => 'LearnDash',
            'gf' => 'Gravity Forms',
            'shopify' => 'Shopify',
            'stripe' => 'Stripe',
            default => $integration,
        };
    }

    /**
     * How the host screen shows a field's help. WooCommerce and EDD put it in
     * their own help tip beside the field. The other hosts show it as a line
     * under the field, as their own fields do.
     *
     * @return 'woocommerce'|'edd'|'description'
     */
    public static function helpStyle(string $platform): string
    {
        return match ($platform) {
            'wc' => 'woocommerce',
            'edd' => 'edd',
            default => 'description',
        };
    }

    /**
     * The markup the field may hold: the admin form elements, and a help tip
     * a keyboard can reach.
     *
     * @return array<string, array<string, bool>>
     */
    protected function allowedHtml(): array
    {
        $allowed = $this->getAdminFormAllowedHtml();
        $allowed['span'] = array_merge($allowed['span'] ?? [], [
            'class' => true,
            'tabindex' => true,
            'title' => true,
            'data-tip' => true,
        ]);

        return $allowed;
    }

    /**
     * The product's owners as the field lists them, by name, or null when
     * they can't be read. A product with no owners yet lists the defaults.
     *
     * @param int|string $productId
     * @param list<int> $defaultOwnerIds
     * @return list<array{id: int, label: string}>|null
     */
    public function owners(string $platform, int|string $productId, array $defaultOwnerIds = []): ?array
    {
        $ids = $this->ownerIds($platform, $productId);

        if ($ids === null) {
            return null;
        }

        try {
            return $this->describe($ids === [] ? ProductOwnerService::ownerIds($defaultOwnerIds) : $ids);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return null;
        }
    }

    /**
     * The product's owners, by collaborator id, or null when they can't be
     * read. A product not saved yet has none.
     *
     * @param int|string $productId
     * @return list<int>|null
     */
    public function ownerIds(string $platform, int|string $productId): ?array
    {
        $productId = self::productId($productId);

        if ($productId === null) {
            return [];
        }

        try {
            return $this->owners->owners(ProductOwnerService::typeFor($platform), $productId);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return null;
        }
    }

    /**
     * Saves the owners the field sent. Answers whether it saved: false when
     * the fields hold no field of this panel, its nonce does not check out, or
     * they name more than {@see ProductOwnerService::MAX_OWNERS} owners, which
     * changes nothing. An empty field clears the owners. An id that names no
     * collaborator is left out.
     *
     * The caller checks the person may edit the product first.
     *
     * @param int|string $productId
     * @param array<mixed> $fields The submitted fields, unslashed or not.
     */
    public function save(string $platform, int|string $productId, array $fields): bool
    {
        $productId = self::productId($productId);

        if ($productId === null || !$this->wasSent($fields)) {
            return false;
        }

        $ids = ProductOwnerService::ownerIds(sanitize_text_field(wp_unslash((string) $fields[self::OWNERS_FIELD])));

        if (count($ids) > ProductOwnerService::MAX_OWNERS) {
            $this->logger->warning('A product panel sent more owners than a product can have, so its owners were left as they were.', [
                'platform' => $platform,
                'productId' => $productId,
                'count' => count($ids),
            ]);

            return false;
        }

        try {
            $known = array_column($this->describe($ids), 'id');
            $this->owners->replace(ProductOwnerService::typeFor($platform), $productId, $known);
        } catch (TooManyProductOwnersException | DatastoreErrorException $e) {
            $this->logger->logException($e);

            return false;
        }

        return true;
    }

    /**
     * Whether the fields hold this panel's owners, with a nonce that checks out.
     *
     * @param array<mixed> $fields
     */
    public function wasSent(array $fields): bool
    {
        if (!array_key_exists(self::OWNERS_FIELD, $fields) || !is_scalar($fields[self::OWNERS_FIELD])) {
            return false;
        }

        $nonce = $fields[self::NONCE_FIELD] ?? '';

        return is_string($nonce) && $nonce !== '' && wp_verify_nonce(sanitize_text_field(wp_unslash($nonce)), self::NONCE_ACTION) !== false;
    }

    /**
     * Removes every owner of a product deleted for good.
     *
     * @param int|string $productId
     */
    public function forget(string $platform, int|string $productId): void
    {
        $productId = self::productId($productId);

        if ($productId === null) {
            return;
        }

        try {
            $this->owners->forget(ProductOwnerService::typeFor($platform), $productId);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Loads the multi-select's script and styles: a select2 library, and the
     * collaborator search that every owner and coupon field uses.
     *
     * A screen whose plugin already loads its own select2 build names it, as
     * WooCommerce's product screen does with `selectWoo`, so its own selects
     * keep the library they were built for. Every other screen gets the
     * select2 library Siren ships.
     *
     * @param string|null $select2Handle The handle of the screen's own select2 build, or null for Siren's.
     */
    public function enqueue(?string $select2Handle = null): void
    {
        if ($select2Handle !== null && wp_script_is($select2Handle, 'registered')) {
            $this->select2->enqueue([$select2Handle]);

            return;
        }

        wp_enqueue_style(
            'siren-select2-css',
            $this->urls->getUrl('wordpress-core::public/css/select2.css'),
            [],
            $this->getPluginAssetVersion()
        );

        wp_enqueue_script(
            'siren-select2-js',
            $this->urls->getUrl('wordpress-core::public/js/select2.min.js'),
            ['jquery'],
            $this->getPluginAssetVersion(),
            true
        );

        $this->select2->enqueue(['siren-select2-js']);
    }

    /**
     * A product id as owners are kept by, or null for a product not saved
     * yet: a whole number of 0 or less, or empty text.
     *
     * @param int|string $productId
     */
    protected static function productId(int|string $productId): ?string
    {
        if (is_int($productId)) {
            return $productId > 0 ? (string) $productId : null;
        }

        $productId = trim($productId);

        return $productId === '' || $productId === '0' ? null : $productId;
    }

    /**
     * What the field calls a collaborator: their name, or their email when
     * they have none. On a site connected to Siren Cloud the owner may be
     * someone in the organization who isn't the site's own, whose email the
     * site never reads, so the fallback is their number.
     */
    protected static function nameOf(Collaborator $collaborator): string
    {
        foreach ([CollaboratorDisplayName::nameOf($collaborator), $collaborator->getEmail()] as $name) {
            $name = trim((string) $name);

            if ($name !== '') {
                return $name;
            }
        }

        /* translators: %d: a collaborator's id */
        return sprintf(__('Collaborator #%d', 'siren-affiliates'), $collaborator->getId());
    }

    /**
     * The collaborators among the ids, in their order, as the field lists them.
     *
     * @param list<int> $ids
     * @return list<array{id: int, label: string}>
     * @throws DatastoreErrorException
     */
    protected function describe(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $found = [];

        foreach ($this->collaborators->findMultiple($ids) as $collaborator) {
            if ($collaborator instanceof Collaborator) {
                $found[$collaborator->getId()] = $collaborator;
            }
        }

        $owners = [];

        foreach ($ids as $id) {
            if (isset($found[$id])) {
                $owners[] = ['id' => $id, 'label' => self::nameOf($found[$id]) . ' (' . $id . ')'];
            }
        }

        return $owners;
    }
}
