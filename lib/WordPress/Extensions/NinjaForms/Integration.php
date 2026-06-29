<?php

namespace Siren\WordPress\Extensions\NinjaForms;

use Siren\Vendor\PHPNomad\Core\Events\Ready;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasEventBindings;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasLoadCondition;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Collaborators\Core\Events\CollaboratorSubmissionComplete;
use Siren\Commerce\Events\LeadTriggered;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Extensions\Core\Enums\Features;
use Siren\Extensions\Core\Interfaces\Extension;
use Siren\Transactions\Core\Interfaces\HasTransactionSources;
use Siren\WordPress\Extensions\NinjaForms\Listeners\PopulateCollaboratorMergeTags;
use Siren\WordPress\Extensions\NinjaForms\Listeners\RegisterFormCollaboratorAssignment;
use Siren\WordPress\Extensions\NinjaForms\Listeners\RegisterNinjaFormsExtensions;
use Siren\WordPress\Extensions\NinjaForms\Transformers\LeadTriggeredTransformer;
use Siren\WordPress\Extensions\NinjaForms\Transformers\SaleTriggeredTransformer;

class Integration implements Extension, HasEventBindings, HasListeners, HasLoadCondition, CanSetContainer, Loadable, HasTransactionSources
{
    use HasSettableContainer;

    protected bool $isActive = false;

    public function getName(): string
    {
        return 'Ninja Forms';
    }

    public function getDescription(): string
    {
        return 'Integrates Ninja Forms submissions with Siren Affiliates, enabling commission tracking for form-based sales and lead generation';
    }

    public function canActivate(): bool
    {
        return class_exists('Ninja_Forms');
    }

    /**
     * @return list<string>
     */
    public function getSupports(): array
    {
        return [Features::Forms];
    }

    /**
     * Transaction sources this extension declares.
     *
     * Registered by RegisterTransactionSources, which iterates active extensions
     * implementing HasTransactionSources. The key is the source id used as the
     * transaction binding type ('nf_form'); the value is the human-readable name.
     *
     * @return array<string, string>
     */
    public function getTransactionSources(): array
    {
        return ['nf_form' => 'Ninja Forms'];
    }

    /**
     * @return array<class-string, array<int, array{action: string, transformer: callable}>>
     */
    public function getEventBindings(): array
    {
        $saleTransformerCallback = fn($subId) => $this->container->get(
            SaleTriggeredTransformer::class
        )->getSaleTriggeredEvent($subId);

        $leadTransformerCallback = fn($subId) => $this->container->get(
            LeadTriggeredTransformer::class
        )->getLeadTriggeredEvent($subId);

        return [
            SaleTriggered::class => [
                [
                    'action' => 'ninja_forms_save_sub',
                    'transformer' => $saleTransformerCallback,
                ],
            ],
            LeadTriggered::class => [
                [
                    'action' => 'ninja_forms_save_sub',
                    'transformer' => $leadTransformerCallback,
                ],
            ],
        ];
    }

    /**
     * @return array<class-string, array<int, class-string>>
     */
    public function getListeners(): array
    {
        return [
            Ready::class => [
                RegisterNinjaFormsExtensions::class,
                RegisterFormCollaboratorAssignment::class,
            ],
            CollaboratorSubmissionComplete::class => [
                PopulateCollaboratorMergeTags::class,
            ],
        ];
    }

    public function shouldLoad(): bool
    {
        return $this->canActivate();
    }

    public function getIsActive(): bool
    {
        return $this->isActive;
    }

    public function load(): void
    {
        $this->isActive = true;
    }

    public static function getId(): string
    {
        return 'nf';
    }

    public function getRootPath(): string
    {
        return SIREN_NINJAFORMS_ROOT;
    }
}
