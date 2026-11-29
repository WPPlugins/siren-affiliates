<?php

namespace Siren\Recipes\Service\Listeners;

use Siren\Collaborators\Core\Exceptions\TrackingCodeTakenException;
use Siren\Collaborators\Core\Services\CollaboratorFields;
use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\Models\MembershipPlace;
use Siren\Collaborators\Core\Services\CollaboratorJoins;
use Siren\Collaborators\Core\Services\MembershipLedger;
use Siren\Collaborators\Core\Services\TrackingCodeService;
use Siren\Collaborators\Service\Services\ImportedCollaboratorEmails;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Recipes\Core\Models\RecipeCollaboratorEntry;
use Siren\Validations\Core\IsEmailAddress;
use Siren\Core\Interfaces\UnitOfWork;
use DateTime;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Recipes\Core\Events\RecipeCollaboratorBindingRequested;
use Siren\Recipes\Core\Events\RecipeCollaboratorCouponsRequested;
use Siren\Recipes\Core\Events\RecipeApplyRequested;
use Siren\Recipes\Service\Exceptions\RecipeCollaboratorRefused;

/**
 * Handler that upserts collaborators from a recipe payload, writes their
 * referral code, typed aliases, coupons and custom fields, and wires their
 * bindings to programs, distributors and groups, whether the recipe created
 * them or names existing ones by ID. Bindings to records other domains own,
 * such as distributors, are bound by that domain through
 * {@see RecipeCollaboratorBindingRequested}.
 *
 * Upsert is by email. What happens to someone who already exists follows
 * the entry's `onExisting` ({@see RecipeCollaboratorEntry}): merge (the
 * default) reuses them and adds what the entry names, update also sets their
 * name, status, referral code and custom fields, and skip leaves them alone.
 * What a recipe adds a collaborator it found to is announced through
 * {@see CollaboratorJoins}, with the recipe as the cause, naming the member
 * who applied it.
 *
 * Programs are bound through the {@see MembershipLedger} with the recipe as
 * the cause, for every program the entry names, whether or not the person
 * is in it already. A program they are in already gets the recipe's hold
 * beside the holds there, so an enroller letting go of them, or its time
 * limit running out, leaves them in. Aliases are created per-entry. A duplicate alias
 * (same code and type) counts as written, so re-applying is idempotent.
 *
 * A referral code is set exactly as given, and replaces the code Siren
 * generates for someone new. One another collaborator holds fails the whole
 * entry rather than giving them a different code, since keeping the codes
 * people already shared is the reason to import them.
 *
 * Each entry is reported once in the import's result
 * ({@see RecipeApplyRequested::recordCollaboratorResult()}): added, updated,
 * skipped or failed with the reason, plus notes for smaller problems such as
 * a coupon code someone else holds. Every entry counts as handled in the
 * batch's progress, failed or not, so a batch never comes back to it.
 *
 * An entry with an `invitation` is emailed a link to set up their account,
 * once its unit of work is saved ({@see ImportedCollaboratorEmails}).
 *
 * Must run after CreateRecipePrograms and CreateRecipeDistributors so the
 * event's created-entity accumulators contain the targets bindings
 * reference.
 *
 * @see \Siren\Recipes\Core\Events\RecipeApplyRequested
 */
class CreateRecipeCollaborators implements CanHandle
{
    public function __construct(
        protected CollaboratorDatastore $collaboratorDatastore,
        protected CollaboratorAliasesDatastore $aliasesDatastore,
        protected EventStrategy $events,
        protected DateFormatterService $dateFormatter,
        protected LoggerStrategy $logger,
        protected UnitOfWork $unitOfWork,
        protected CollaboratorJoins $joins,
        protected TrackingCodeService $trackingCodes,
        protected CollaboratorFields $fields,
        protected ProgramDatastore $programs,
        protected ImportedCollaboratorEmails $emails,
        protected MembershipLedger $ledger,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof RecipeApplyRequested) {
            return;
        }

        if (!$event->isInBatch('collaborators')) {
            return;
        }

        $payload = $event->getPayload();
        $slice = $event->sliceForBatch('collaborators', $payload->getCollaborators());

        foreach ($slice as $key => $data) {
            $this->apply((string) $key, $data, $event);

            // Every entry counts, failed or not, so the next batch starts
            // after it rather than handling it again.
            $event->reportProgress('collaborators', 1);
        }
    }

    /**
     * Applies one entry and records what happened to it.
     *
     * @param array<mixed> $data
     */
    protected function apply(string $key, array $data, RecipeApplyRequested $event): void
    {
        $entry = RecipeCollaboratorEntry::fromArray($data);

        // Checked before the lookup: the column's collation treats accented
        // and full-width look-alikes as equal, so an invalid address could
        // land on, or later link to, someone else's collaborator.
        if ($entry->email === '' || !IsEmailAddress::check($entry->email)) {
            $event->recordCollaboratorResult($key, $entry->email, 'failed', 'The email address is not valid.');

            return;
        }

        try {
            $existing = $this->findByEmail($entry->email);

            if ($existing !== null && $entry->onExisting === RecipeCollaboratorEntry::SKIP) {
                $event->recordCollaboratorResult($key, $entry->email, 'skipped', 'Already in Siren, so they were left as they are.');

                return;
            }

            // Checked before anything is written, since WordPress runs the
            // unit of work below without a transaction and can't undo it.
            $this->assertReferralCodeUsable($entry, $existing);

            $notes = [];

            // One collaborator and everything written with it is one unit
            // of work. If a write fails part way, the whole record is
            // undone and reported as not created, so a recipe never
            // leaves half a collaborator behind.
            [$collaborator, $created] = $this->unitOfWork->run(function () use ($event, $data, $entry, $existing, &$notes) {
                [$collaborator, $created] = $existing === null
                    ? $this->create($entry)
                    : [$this->update($existing, $entry, $notes), false];

                // A collaborator the recipe found already, whose new
                // programs and distributors are announced once bound.
                $before = $created ? null : $this->joins->snapshot($collaborator->getId());

                $this->writeReferralCode($collaborator, $entry, $created, $notes);
                $this->writeAliases($collaborator, $data);
                $this->writeCoupons($collaborator, $data, $notes);
                $this->writeBindings($collaborator, $data, $event, $notes);
                $this->writeFields($collaborator, $entry, $created, $notes);

                $this->joins->announceSince($before, self::causeOf($event));

                // One the recipe created was paid nothing before it, so what
                // it bound her to may start her money.
                if ($created) {
                    $this->joins->announceCreated($collaborator->getId());
                }

                return [$collaborator, $created];
            });
        } catch (RecipeCollaboratorRefused $e) {
            $event->recordCollaboratorResult($key, $entry->email, 'failed', $e->getMessage());

            return;
        } catch (\Exception $e) {
            $this->logger->logException($e);
            $event->recordCollaboratorResult($key, $entry->email, 'failed', 'Siren could not save this collaborator. Try again, and contact support if it keeps happening.');

            return;
        }

        // Report the record only once its unit of work has been saved.
        $event->addCreatedCollaborator($key, $collaborator);
        $emailed = $this->email($collaborator, $entry, $notes);
        $event->recordCollaboratorResult($key, $entry->email, $created ? 'added' : 'updated', null, $notes, $emailed);
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function findByEmail(string $email): ?Collaborator
    {
        try {
            return $this->collaboratorDatastore->getByEmail($email);
        } catch (RecordNotFoundException $e) {
            return null;
        }
    }

    /**
     * Creates the collaborator, or finds the one another writer created a
     * moment earlier under the same email.
     *
     * @return array{0: Collaborator, 1: bool} The collaborator, and whether the recipe created them.
     * @throws DatastoreErrorException
     * @throws RecipeCollaboratorRefused
     */
    protected function create(RecipeCollaboratorEntry $entry): array
    {
        try {
            /** @var Collaborator $collaborator */
            $collaborator = $this->collaboratorDatastore->create([
                'email' => $entry->email,
                'fullName' => $entry->fullName ?? '',
                'nickname' => $entry->nickname ?? '',
                'status' => $entry->statusForNew(),
            ]);

            return [$collaborator, true];
        } catch (DuplicateEntryException $e) {
            // Race: another writer inserted the email between our find and create.
            $collaborator = $this->findByEmail($entry->email);

            if ($collaborator === null) {
                throw new RecipeCollaboratorRefused('Someone else was saving the same email address at the same moment. Try again.');
            }

            return [$collaborator, false];
        }
    }

    /**
     * Sets the name and status the entry gives on someone who exists, when
     * it asks for an update. A merge leaves them as they are.
     *
     * @param list<string> $notes
     * @throws DatastoreErrorException
     */
    protected function update(Collaborator $collaborator, RecipeCollaboratorEntry $entry, array &$notes): Collaborator
    {
        if ($entry->onExisting !== RecipeCollaboratorEntry::UPDATE) {
            return $collaborator;
        }

        $changes = [];

        if ($entry->fullName !== null && $entry->fullName !== trim((string) $collaborator->getFullName())) {
            $changes['fullName'] = $entry->fullName;
        }

        if ($entry->nickname !== null && $entry->nickname !== trim((string) $collaborator->getNickname())) {
            $changes['nickname'] = $entry->nickname;
        }

        $status = $entry->statusForUpdate();

        if ($status !== null && $status !== $collaborator->getStatus()) {
            if ($collaborator->getStatus() === Collaborator::INVITED) {
                // Only accepting the invitation makes them a collaborator.
                $notes[] = 'They have not accepted their invitation yet, so their status was left as invited.';
            } else {
                $changes['status'] = $status;
            }
        }

        if ($changes === []) {
            return $collaborator;
        }

        try {
            $this->collaboratorDatastore->update($collaborator->getId(), $changes);
            /** @var Collaborator $updated */
            $updated = $this->collaboratorDatastore->find($collaborator->getId());

            return $updated;
        } catch (RecordNotFoundException $e) {
            throw new DatastoreErrorException('The collaborator was removed while the recipe was applied.', 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
        }
    }

    /**
     * Makes the entry's referral code the collaborator's current one: in
     * place of the generated code for someone new, and on someone who exists
     * only when the entry asks for an update.
     *
     * @param list<string> $notes
     * @throws RecipeCollaboratorRefused When another collaborator holds the code, or it can't be used in a link.
     * @throws DatastoreErrorException
     */
    protected function writeReferralCode(Collaborator $collaborator, RecipeCollaboratorEntry $entry, bool $created, array &$notes): void
    {
        if ($entry->referralCode === null) {
            return;
        }

        $problem = RecipeCollaboratorEntry::referralCodeProblem($entry->referralCode);

        if ($problem !== null) {
            throw new RecipeCollaboratorRefused(\esc_html($problem));
        }

        if (!$created && $entry->onExisting !== RecipeCollaboratorEntry::UPDATE) {
            if ($this->trackingCodes->holderOf($entry->referralCode) !== $collaborator->getId()) {
                $notes[] = 'Their referral code was left as it is. Choose to update people already in Siren to change it.';
            }

            return;
        }

        try {
            $this->trackingCodes->assign($collaborator->getId(), $entry->referralCode, $created);
        } catch (TrackingCodeTakenException $e) {
            throw new RecipeCollaboratorRefused(\esc_html('Another collaborator already uses the referral code ' . $entry->referralCode . '.'));
        }
    }

    /**
     * Refuses a referral code the entry would set that can't be used in a
     * link or that another collaborator holds.
     *
     * @throws RecipeCollaboratorRefused
     * @throws DatastoreErrorException
     */
    protected function assertReferralCodeUsable(RecipeCollaboratorEntry $entry, ?Collaborator $existing): void
    {
        if ($entry->referralCode === null) {
            return;
        }

        $problem = RecipeCollaboratorEntry::referralCodeProblem($entry->referralCode);

        if ($problem !== null) {
            throw new RecipeCollaboratorRefused(\esc_html($problem));
        }

        // Someone who exists keeps their code on a merge, so it doesn't matter who holds this one.
        if ($existing !== null && $entry->onExisting !== RecipeCollaboratorEntry::UPDATE) {
            return;
        }

        if (!$this->trackingCodes->isAvailableTo($entry->referralCode, $existing?->getId())) {
            throw new RecipeCollaboratorRefused(\esc_html('Another collaborator already uses the referral code ' . $entry->referralCode . '.'));
        }
    }

    /**
     * @param array<mixed> $data
     */
    protected function writeAliases(Collaborator $collaborator, array $data): void
    {
        $aliases = Arr::get($data, 'aliases');
        if (!is_array($aliases)) {
            return;
        }

        foreach ($aliases as $aliasData) {
            if (!is_array($aliasData)) {
                continue;
            }

            $code = Arr::get($aliasData, 'code');
            $type = Arr::get($aliasData, 'type');
            if (!is_string($code) || $code === '' || !is_string($type) || $type === '') {
                continue;
            }

            $issuedDate = $this->resolveIssuedDate($aliasData);

            try {
                $this->aliasesDatastore->create([
                    'code' => $code,
                    'type' => $type,
                    'collaboratorId' => $collaborator->getId(),
                    'dateIssued' => $this->dateFormatter->getDateStringOrNull($issuedDate),
                ]);
            } catch (DuplicateEntryException $e) {
                // Alias already exists for this collaborator + code+type; idempotent re-apply.
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
            }
        }
    }

    /**
     * Hands the entry's `coupons` list to the domain that keeps coupon
     * records. Coupon codes in `aliases`, the older shape, are written as
     * aliases above, and the alias mirror records them. A code that domain
     * leaves alone, such as one another collaborator holds, becomes a note.
     *
     * @param array<mixed> $data
     * @param list<string> $notes
     */
    protected function writeCoupons(Collaborator $collaborator, array $data, array &$notes): void
    {
        $coupons = Arr::get($data, 'coupons');
        if (!is_array($coupons)) {
            return;
        }

        $entries = [];
        foreach ($coupons as $coupon) {
            if (!is_array($coupon)) {
                continue;
            }

            $code = Arr::get($coupon, 'code');
            if (!is_string($code) || trim($code) === '') {
                continue;
            }

            $integration = Arr::get($coupon, 'integration');
            $propertyId = Arr::get($coupon, 'propertyId');

            $entries[] = [
                'code' => trim($code),
                'integration' => is_string($integration) && trim($integration) !== '' ? strtolower(trim($integration)) : null,
                'propertyId' => is_int($propertyId) && $propertyId > 0 ? $propertyId : null,
            ];
        }

        if ($entries !== []) {
            $request = new RecipeCollaboratorCouponsRequested($collaborator, $entries);
            $this->events->broadcast($request);
            array_push($notes, ...$request->getRefusals());
        }
    }

    /**
     * @param array<mixed> $aliasData
     */
    protected function resolveIssuedDate(array $aliasData): DateTime
    {
        $raw = Arr::get($aliasData, 'issuedDate');
        if (is_string($raw) && $raw !== '') {
            try {
                return new DateTime($raw);
            } catch (\Exception $e) {
                // Log the bad value so producers can be fixed, then fall
                // through to now so one bad alias doesn't abort the import.
                $this->logger->notice(
                    'Recipe alias issuedDate could not be parsed, defaulting to now.',
                    ['value' => $raw, 'error' => $e->getMessage()]
                );
            }
        }

        return new DateTime();
    }

    /**
     * @param array<mixed> $data
     * @param list<string> $notes
     */
    protected function writeBindings(Collaborator $collaborator, array $data, RecipeApplyRequested $event, array &$notes): void
    {
        $bindings = Arr::get($data, 'bindings');
        if (!is_array($bindings)) {
            return;
        }

        foreach ($bindings as $binding) {
            if (!is_array($binding)) {
                continue;
            }

            $targetType = Arr::get($binding, 'targetType');
            $targetKey = Arr::get($binding, 'targetKey');
            $targetId = Arr::get($binding, 'targetId');
            $targetKey = is_string($targetKey) && $targetKey !== '' ? $targetKey : null;
            $targetId = is_int($targetId) && $targetId > 0 ? $targetId : null;

            if (!is_string($targetType) || ($targetKey === null && $targetId === null)) {
                continue;
            }

            try {
                if ($targetType === 'program') {
                    $this->bindProgram($collaborator, $targetKey, $targetId, $event, $notes);
                    continue;
                }

                $request = new RecipeCollaboratorBindingRequested($collaborator, $targetType, $targetKey, $event, $targetId);
                $this->events->broadcast($request);
                array_push($notes, ...$request->getRefusals());
            } catch (DuplicateEntryException $e) {
                // Binding already exists; idempotent re-apply.
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
            }
        }
    }

    /**
     * Puts the collaborator in the program through the ledger with the
     * recipe's cause. A program they are in already gets the recipe's hold
     * and throws nothing.
     *
     * @param list<string> $notes
     * @throws DatastoreErrorException
     */
    protected function bindProgram(Collaborator $collaborator, ?string $programKey, ?int $programId, RecipeApplyRequested $event, array &$notes): void
    {
        if ($programId !== null) {
            // An ID from outside the recipe must name a program here.
            try {
                $this->programs->find($programId);
            } catch (RecordNotFoundException $e) {
                $notes[] = 'Program ' . $programId . ' does not exist, so they were not added to it.';

                return;
            }
        } else {
            // Use the id-by-key map: the full Program model may not be present in
            // this batch (it was created in an earlier task invocation).
            $programId = $programKey === null ? null : $event->getProgramIdForKey($programKey);
        }

        if ($programId === null) {
            return;
        }

        $this->ledger->add(MembershipPlace::program($programId), [$collaborator->getId()], self::causeOf($event));
    }

    /**
     * The recipe being applied, naming the member who applied it. Recipes
     * are not stored records, so the cause names no record.
     */
    protected static function causeOf(RecipeApplyRequested $event): MembershipCause
    {
        return MembershipCause::recipe(null, $event->getActorId());
    }

    /**
     * Keeps the entry's custom fields: all of them for someone new or on an
     * update, and only the ones they don't have yet on a merge.
     *
     * @param list<string> $notes
     * @throws DatastoreErrorException
     */
    protected function writeFields(Collaborator $collaborator, RecipeCollaboratorEntry $entry, bool $created, array &$notes): void
    {
        $fields = $entry->meta;

        if ($fields === []) {
            return;
        }

        if (!$created && $entry->onExisting !== RecipeCollaboratorEntry::UPDATE) {
            $fields = array_diff_key($fields, $this->fields->get($collaborator->getId()));
        }

        $kept = [];

        foreach ($fields as $name => $value) {
            if (CollaboratorFields::isValidKey($name)) {
                $kept[$name] = $value;
            } else {
                $notes[] = 'The custom field "' . $name . '" has a name Siren can\'t use, so it was left out.';
            }
        }

        if ($kept === []) {
            return;
        }

        try {
            $this->fields->setMany($collaborator->getId(), $kept);
        } catch (\InvalidArgumentException $e) {
            // A value Siren can't keep, such as one over its length. The
            // rest of the collaborator still comes in.
            $notes[] = 'Their custom fields were left out: ' . $e->getMessage();
        }
    }

    /**
     * Emails the collaborator a link to set up their account, when the
     * entry asks for one. Someone the merchant turned off is not emailed,
     * since they could not accept.
     *
     * @param list<string> $notes
     * @return string|null What became of the email, or null when the entry asked for none.
     */
    protected function email(Collaborator $collaborator, RecipeCollaboratorEntry $entry, array &$notes): ?string
    {
        if (!$entry->invite) {
            return null;
        }

        $status = (string) $collaborator->getStatus();
        $statusOnAccept = $status === Collaborator::INVITED ? $entry->statusOnAccept : $status;

        if (!in_array($statusOnAccept, ['active', 'pending'], true)) {
            $notes[] = 'They were not emailed, because they are ' . $status . '.';

            return null;
        }

        try {
            return $this->emails->send($collaborator, $entry->message, $statusOnAccept);
        } catch (\Exception $e) {
            $this->logger->logException($e);
            $notes[] = 'Their email could not be queued. Send it from the Collaborators screen.';

            return null;
        }
    }
}
