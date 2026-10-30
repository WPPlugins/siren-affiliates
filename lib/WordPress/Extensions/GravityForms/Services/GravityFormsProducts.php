<?php

namespace Siren\WordPress\Extensions\GravityForms\Services;

use DateTimeImmutable;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Commerce\Events\ProductCreated;
use Siren\Commerce\Events\ProductDeleted;
use Siren\Commerce\Events\ProductUpdated;
use Siren\Commerce\Models\StoreProduct;

/**
 * The store's Gravity Forms products, its forms' product fields, as Siren
 * records them.
 *
 * A sale names a product field by form and field (`3__5`), so that is a
 * product's id. Its name is the field's label with its form's title. A field
 * of a form in the trash or switched off is a product the store no longer
 * offers.
 *
 * One form save can add, rename and drop several product fields, so the
 * form hooks raise one product event for each field, rather than one event
 * through a binding: {@see ProductUpdated} for each field the form has,
 * {@see ProductCreated} for each field of a new or copied form, and
 * {@see ProductDeleted} for each field the save dropped or the deletion took.
 */
class GravityFormsProducts
{
    public const INTEGRATION = 'gf';

    public function __construct(
        protected GravityFormsProductFields $fields,
        protected EventStrategy $events
    ) {
    }

    /**
     * Hooks the form saves, status changes, copies and deletions.
     */
    public function hook(): void
    {
        add_action('gform_after_save_form', [$this, 'formSaved'], 10, 3);
        foreach (['gform_post_form_trashed', 'gform_post_form_restored', 'gform_post_form_activated', 'gform_post_form_deactivated'] as $hook) {
            add_action($hook, [$this, 'formChanged']);
        }
        add_action('gform_post_form_duplicated', [$this, 'formCopied'], 10, 2);
        add_action('gform_before_delete_form', [$this, 'formDeleting']);
    }

    /**
     * @param mixed $form
     * @param mixed $isNew
     * @param mixed $deletedFields
     */
    public function formSaved($form, $isNew = false, $deletedFields = []): void
    {
        $this->announceForm($form, (bool) $isNew);

        $formId = (int) GravityFormsProductFields::value($form, 'id');
        foreach (is_array($deletedFields) ? $deletedFields : [] as $fieldId) {
            if ($formId > 0 && (int) $fieldId > 0) {
                $this->events->broadcast(new ProductDeleted(0, self::INTEGRATION, $this->fields->productId($formId, (int) $fieldId), new DateTimeImmutable()));
            }
        }
    }

    /**
     * A form was trashed, restored, switched on or switched off.
     *
     * @param mixed $formId
     */
    public function formChanged($formId): void
    {
        $this->announceForm($this->fields->form((int) $formId), false);
    }

    /**
     * @param mixed $formId
     * @param mixed $newId
     */
    public function formCopied($formId, $newId): void
    {
        $this->announceForm($this->fields->form((int) $newId), true);
    }

    /**
     * @param mixed $formId
     */
    public function formDeleting($formId): void
    {
        foreach ($this->fields->idsOfForm($this->fields->form((int) $formId)) as $productId) {
            $this->events->broadcast(new ProductDeleted(0, self::INTEGRATION, $productId, new DateTimeImmutable()));
        }
    }

    public function count(): int
    {
        return count($this->all());
    }

    /**
     * Every product field of every form not in the trash, by form then field.
     * Fields of trashed forms are left out, so the import's last page marks
     * them removed.
     *
     * @return list<StoreProduct>
     */
    public function page(int $offset, int $limit): array
    {
        return array_slice($this->all(), max(0, $offset), max(1, $limit));
    }

    /**
     * @return list<StoreProduct>
     */
    protected function all(): array
    {
        $products = [];
        foreach ($this->fields->forms() as $form) {
            array_push($products, ...$this->ofForm($form));
        }

        return $products;
    }

    /**
     * @param mixed $form
     */
    protected function announceForm($form, bool $isNew): void
    {
        if (!is_array($form)) {
            return;
        }

        foreach ($this->ofForm($form) as $product) {
            $this->events->broadcast($isNew ? new ProductCreated(0, $product) : new ProductUpdated(0, $product));
        }
    }

    /**
     * @param array<string, mixed> $form
     * @return list<StoreProduct>
     */
    protected function ofForm(array $form): array
    {
        $offered = GravityFormsProductFields::statusOf($form) === 'active';

        return array_map(fn(array $field): StoreProduct => new StoreProduct(
            self::INTEGRATION,
            $field['id'],
            $field['formTitle'] !== '' ? sprintf('%s (%s)', $field['label'], $field['formTitle']) : $field['label'],
            '',
            $offered,
            new DateTimeImmutable()
        ), $this->fields->ofForm($form));
    }
}
