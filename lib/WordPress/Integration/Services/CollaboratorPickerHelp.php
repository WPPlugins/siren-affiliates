<?php

namespace Siren\WordPress\Integration\Services;

use Siren\Collaborators\Core\Services\CollaboratorPickerScope;

/**
 * The note a collaborator picker shows when it offers only some of the
 * organization's collaborators, as on a site connected to Siren Cloud
 * ({@see CollaboratorPickerScope}). Every product owners field and coupon
 * panel shows the same words, in the host screen's own help.
 */
class CollaboratorPickerHelp
{
    public function __construct(protected CollaboratorPickerScope $scope)
    {
    }

    /**
     * The note, or empty text when the pickers offer every collaborator.
     */
    public function note(): string
    {
        if (!$this->scope->offersOnlyThisStoresPrograms()) {
            return '';
        }

        return __('Not seeing someone? Collaborators appear here once they\'re enrolled in a program that runs on this store.', 'siren-affiliates');
    }
}
