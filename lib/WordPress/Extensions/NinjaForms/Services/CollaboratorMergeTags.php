<?php

namespace Siren\WordPress\Extensions\NinjaForms\Services;

use NF_Abstracts_MergeTags;

/**
 * Ninja Forms merge-tag group exposing Siren collaborator/program tokens for use in a
 * form's notifications (e.g. the signup welcome email):
 *
 *   {siren_collaborator_id}, {siren_collaborator_email}, {siren_collaborator_tracking_code},
 *   {siren_program_names}, {siren_program_ids}
 *
 * These mirror the five tags the Gravity Forms integration provides (SirenMergeTagProvider).
 * The *business* meaning is identical to Gravity Forms; only the *mechanism* differs, because
 * the two plugins resolve merge tags differently:
 *
 *   - Gravity Forms persists the signup context to entry meta and re-reads it whenever a
 *     notification renders (possibly in a later request: resend, payment webhook, etc.).
 *   - Ninja Forms resolves merge tags inline, during the submission's action loop, and the
 *     resolver callbacks receive NO submission context — so a merge-tag class must hold its
 *     own state, populated earlier in the same request. This is exactly how Ninja Forms' own
 *     core merge tags work (e.g. NF_MergeTags_Form caches the form id, then a callback reads
 *     it). We mirror Ninja Forms core for the mechanism, Gravity Forms for the business.
 *
 * This class is deliberately a dumb state-holder: PopulateCollaboratorMergeTags fills it (on
 * the CollaboratorSubmissionComplete event) and the callbacks below read it back. Every value
 * defaults to '' so an unpopulated or partially-populated submission resolves to empty tags
 * rather than errors.
 *
 * Because it extends NF_Abstracts_MergeTags — a class Ninja Forms only defines at runtime —
 * this file is excluded from PHPStan analysis (see phpstan.neon.dist), the same way the
 * Gravity Forms SirenGFAddOn is excluded for extending GFFeedAddOn.
 */
class CollaboratorMergeTags extends NF_Abstracts_MergeTags
{
    /**
     * Merge-tag group id, also the key under which this group is stored in
     * Ninja_Forms()->merge_tags. Exposed as a constant so the registration listener can
     * reference it without calling the parent's get_id() (whose class Ninja Forms only
     * defines at runtime).
     */
    public const GROUP_ID = 'siren_collaborator';

    /**
     * @var string
     */
    protected $id = self::GROUP_ID;

    protected string $collaboratorId = '';

    protected string $collaboratorEmail = '';

    protected string $trackingCode = '';

    protected string $programNames = '';

    protected string $programIds = '';

    public function __construct()
    {
        parent::__construct();

        $this->title = esc_html__('Siren', 'siren-affiliates');

        $this->merge_tags = [
            'collaborator_id' => [
                'id'       => 'collaborator_id',
                'tag'      => '{siren_collaborator_id}',
                'label'    => esc_html__('Siren: Collaborator ID', 'siren-affiliates'),
                'callback' => 'getCollaboratorId',
            ],
            'collaborator_email' => [
                'id'       => 'collaborator_email',
                'tag'      => '{siren_collaborator_email}',
                'label'    => esc_html__('Siren: Collaborator Email', 'siren-affiliates'),
                'callback' => 'getCollaboratorEmail',
            ],
            'collaborator_tracking_code' => [
                'id'       => 'collaborator_tracking_code',
                'tag'      => '{siren_collaborator_tracking_code}',
                'label'    => esc_html__('Siren: Collaborator Tracking Code', 'siren-affiliates'),
                'callback' => 'getTrackingCode',
            ],
            'program_names' => [
                'id'       => 'program_names',
                'tag'      => '{siren_program_names}',
                'label'    => esc_html__('Siren: Program Names', 'siren-affiliates'),
                'callback' => 'getProgramNames',
            ],
            'program_ids' => [
                'id'       => 'program_ids',
                'tag'      => '{siren_program_ids}',
                'label'    => esc_html__('Siren: Program IDs', 'siren-affiliates'),
                'callback' => 'getProgramIds',
            ],
        ];
    }

    /**
     * Populate the request-scoped state read by the tag callbacks. Called by
     * PopulateCollaboratorMergeTags once the collaborator has been created, before the
     * form's Email action resolves its merge tags.
     */
    public function setContext(
        string $collaboratorId,
        string $collaboratorEmail,
        string $trackingCode,
        string $programNames,
        string $programIds
    ): void {
        $this->collaboratorId    = $collaboratorId;
        $this->collaboratorEmail = $collaboratorEmail;
        $this->trackingCode      = $trackingCode;
        $this->programNames      = $programNames;
        $this->programIds        = $programIds;
    }

    public function getCollaboratorId(): string
    {
        return $this->collaboratorId;
    }

    public function getCollaboratorEmail(): string
    {
        return $this->collaboratorEmail;
    }

    public function getTrackingCode(): string
    {
        return $this->trackingCode;
    }

    public function getProgramNames(): string
    {
        return $this->programNames;
    }

    public function getProgramIds(): string
    {
        return $this->programIds;
    }
}
