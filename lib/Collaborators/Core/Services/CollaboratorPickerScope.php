<?php

namespace Siren\Collaborators\Core\Services;

/**
 * Which collaborators a site's collaborator pickers can offer, such as the
 * product owners field and a coupon's "Assign To Collaborator" choice.
 *
 * A store that runs Siren itself offers every collaborator. A site connected
 * to Siren Cloud offers only the collaborators Cloud lets the store name:
 * its own, and those enrolled in a program that runs on its Property
 * ({@see \Siren\Properties\Core\Services\ConnectedSiteOwnership::assignableCollaboratorIds()}).
 * The connected site replaces this with a scope that says so
 * ({@see \Siren\CloudDatastores\Service\Services\CloudCollaboratorPickerScope}),
 * so its pickers can tell the merchant why someone is missing.
 */
class CollaboratorPickerScope
{
    /**
     * Whether the pickers offer only collaborators enrolled in a program
     * that runs on this store.
     */
    public function offersOnlyThisStoresPrograms(): bool
    {
        return false;
    }
}
