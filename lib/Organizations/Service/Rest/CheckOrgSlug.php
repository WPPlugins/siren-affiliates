<?php

namespace Siren\Organizations\Service\Rest;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Organizations\Core\Exceptions\InvalidOrgSlugException;
use Siren\Organizations\Core\Exceptions\OrgSlugTakenException;

/**
 * GET /orgs/slug-check?slug={slug}: whether the caller's org could take the
 * slug, before the admin is asked to confirm the change.
 *
 * Answers 200 with `available`, and `reason` when it is false. The slug being
 * unique across every org, "taken" is the one thing it reveals about another
 * org, and it says nothing of whose it is. See {@see ManagesOrgSlug} for who
 * may ask and the limit per account.
 */
class CheckOrgSlug extends ManagesOrgSlug
{
    public function getResponse(Request $request): Response
    {
        try {
            $this->slugs->assertAvailable($request->getParam('slug'), $this->tenantContext->getOrgId());

            return $this->response->setStatus(200)->setJson(['available' => true]);
        } catch (InvalidOrgSlugException | OrgSlugTakenException $e) {
            return $this->response->setStatus(200)->setJson(['available' => false, 'reason' => $e->getMessage()]);
        } catch (DatastoreErrorException $e) {
            return $this->response->setError('Could not check the slug', 500);
        }
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    protected function getEndpointTail(): string
    {
        return '/slug-check';
    }
}
