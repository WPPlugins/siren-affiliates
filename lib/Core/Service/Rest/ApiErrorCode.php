<?php

namespace Siren\Core\Service\Rest;

use Siren\Vendor\PHPNomad\Http\Interfaces\Response;

/**
 * The machine-readable `error.code` values a refusal carries beside its
 * message, as in `{"error": {"message": "...", "code": "hold_no_credit"}}`.
 *
 * Connected sites, through the Siren PHP SDK, decide what a refusal means
 * from the code, so the message can be reworded for people without breaking
 * them. Each value is a contract: rename one only together with the SDK's
 * own list, `Siren\Sdk\Exception\ErrorCode`.
 *
 * The codes cover the refusals a connected site meets on its connector
 * routes: a revoked site (401), a missing scope or a policy refusal (403),
 * and a held code, an existing link or a store credit hold conflict (409).
 *
 * `hold_limit` is retired. Cloud once answered 429 with it when a
 * collaborator held credit for ten other checkouts on one site, and no
 * longer caps holds. Siren PHP SDK 0.2.0 still maps the code to its
 * `HoldLimitException`, so never give the name to another refusal.
 */
final class ApiErrorCode
{
    /** 401: the organization revoked or deleted the site's connection. */
    public const SITE_DISCONNECTED = 'site_disconnected';

    /**
     * 403: the token or API key lacks the scope the route needs.
     * `context.scope` names it.
     */
    public const MISSING_SCOPE = 'missing_scope';

    /** 403: a site may not send this field here. `context.param` names it. */
    public const FIELD_NOT_ALLOWED = 'field_not_allowed';

    /** 403: a site creates collaborators as pending. */
    public const PENDING_STATUS_REQUIRED = 'pending_status_required';

    /** 403: a site may not use the `user` mapping type, which names a Cloud account. */
    public const USER_TYPE_NOT_ALLOWED = 'user_type_not_allowed';

    /** 403: the program does not run on the site's Property. */
    public const PROGRAM_NOT_ON_SITE = 'program_not_on_site';

    /**
     * 403: the collaborator does not belong to the site's Property. A site
     * reads and changes only collaborators enrolled in a program that runs on
     * it, or that it signed up or migrated.
     */
    public const COLLABORATOR_NOT_ON_SITE = 'collaborator_not_on_site';

    /**
     * 503: Siren Cloud could not read the organization's plan because the
     * entitlement service did not answer. A connected store keeps the plan
     * it last read.
     */
    public const PLAN_UNAVAILABLE = 'plan_unavailable';

    /**
     * 403: a site reads these records only through a filter that ties them to
     * its own store, such as one collaborator, one obligation or one order.
     * `context.anyOf` names the filters that do.
     */
    public const SITE_FILTER_REQUIRED = 'site_filter_required';

    /**
     * 403: a site reads only the reports its collaborator portal shows: a
     * collaborator's activity and their standing. `context.param` names the
     * part of the query that asked for another.
     */
    public const REPORT_NOT_ALLOWED = 'report_not_allowed';

    /**
     * 403: the site's migration into Cloud is closed. An organization admin
     * reopens it by approving the site's connection again.
     */
    public const MIGRATION_CLOSED = 'migration_closed';

    /**
     * 403: the route's own authorization refused the caller, and no plan or
     * role change would lift it. A refusal with no code of its own gets this.
     */
    public const NOT_PERMITTED = 'not_permitted';

    /** 403: the organization's plan does not include the feature. `context.capability` names it. */
    public const PLAN_REQUIRED = 'plan_required';

    /** 403: only an organization admin may do this. */
    public const ADMIN_REQUIRED = 'admin_required';

    /** 409: someone already holds the code under that type. */
    public const CODE_HELD = 'code_held';

    /** 422: the collaborator can't be permanently deleted or erased yet, because money is still owed to them: a draft or approved obligation, an unpaid, processing or failed payout, or a credit balance. */
    public const COLLABORATOR_DELETION_REFUSED = 'collaborator_deletion_refused';

    /** 409: the mapping already exists. */
    public const MAPPING_EXISTS = 'mapping_exists';

    /** 409: the collaborator has no credit available in that currency. */
    public const HOLD_NO_CREDIT = 'hold_no_credit';

    /** 422: a choice for a migrating store's currency can't be used, such as a new code that is taken. */
    public const INVALID_CURRENCY_RESOLUTION = 'invalid_currency_resolution';

    /** 409: a migration batch names currencies the org already has, and the merchant has not chosen what to do with them. */
    public const CURRENCY_RESOLUTION_REQUIRED = 'currency_resolution_required';

    /** 409: the currency is not bound to the store asking, so its credit can't be held there. */
    public const HOLD_CURRENCY_NOT_AT_STORE = 'hold_currency_not_at_store';

    /** 409: another checkout already holds credit under that token. */
    public const HOLD_TOKEN_IN_USE = 'hold_token_in_use';

    /**
     * 422: the address is one Siren Cloud keeps for its own records, such as
     * a store's record that waits for a person to confirm it, so no sign-up
     * may use it.
     */
    public const RESERVED_ADDRESS = 'reserved_address';

    /**
     * 403: an API key bound to one store asked for records that carry no
     * store, such as payouts or webhook subscriptions, so the key cannot be
     * kept to its own store there. An organization-wide key can read them.
     */
    public const STORE_KEY_NOT_ALLOWED = 'store_key_not_allowed';

    /**
     * 401: a route that needs a signed-in session was sent an API key. The
     * routes that accept a key are listed in the API key reference.
     */
    public const API_KEY_NOT_ACCEPTED = 'api_key_not_accepted';

    /**
     * 403: the organization's owner has not confirmed their email address
     * yet, and the request would reach people or move money. Confirming the
     * address with the emailed code opens it.
     */
    public const EMAIL_CONFIRMATION_REQUIRED = \Siren\Organizations\Core\Exceptions\OutreachRequiresConfirmedEmailException::CODE;

    /**
     * 422: an email names merge tags that it does not offer. `context.tags`
     * lists them, and `context.fields` maps each field at fault to a message.
     */
    public const UNKNOWN_MERGE_TAGS = 'unknown_merge_tags';

    /**
     * A notification's scope or condition names a record the org does not
     * keep. The 422 carries `context.field` (`scope` or `conditions`) and
     * `context.id`, the first record that is not the org's.
     */
    public const UNKNOWN_RECORD = 'unknown_record';

    /**
     * Answers with an error that carries a code beside its message:
     * `{"error": {"message", "code"}}`. Clients that read `error` as a plain
     * string read `error.message` instead, as they already do for the
     * structured sign-in errors. A refusal with facts to show beside the
     * message puts them in `error.context`.
     *
     * @param array<string, mixed> $context
     */
    public static function respond(Response $response, string $message, int $status, string $code, array $context = []): Response
    {
        $error = ['message' => $message, 'code' => $code];

        if ($context !== []) {
            $error['context'] = $context;
        }

        return $response->setStatus($status)->setJson(['error' => $error]);
    }

    /**
     * 410: the organization archived this event of its own, so Siren no
     * longer records sends to its address. An unknown address is a 404.
     */
    public const EVENT_ARCHIVED = 'event_archived';

    /**
     * 403: the organization's plan allows no more events of its own, or none.
     */
    public const EVENT_LIMIT_REACHED = 'event_limit_reached';
}
