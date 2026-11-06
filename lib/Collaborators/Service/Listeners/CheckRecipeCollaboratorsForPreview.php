<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Models\Alias;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Services\TrackingCodeService;
use Siren\Collaborators\Service\Services\ImportedCollaboratorEmails;
use Siren\Recipes\Core\Events\RecipePreviewRequested;
use Siren\Recipes\Core\Models\RecipeCollaboratorEntry;

/**
 * Says, for each collaborator a recipe names, what applying it would do,
 * before anything is written:
 *
 * - whether the email matches someone already here (`match`: new or
 *   existing, with their `existingStatus`),
 * - problems that would fail the entry: an email that isn't valid or comes
 *   twice, and a referral code another collaborator holds, comes twice, or
 *   can't be used in a link,
 * - notices, such as a referral code that stays as it is on someone who
 *   exists unless the import updates them,
 * - and, when the entry asks for an email, what becomes of it (`invitation`:
 *   send, alreadyInvited or hasAccount).
 *
 * The section also says whether this site sends those emails, whether they
 * wait for the organization to confirm its email, and exactly how many go.
 *
 * Lookups run in chunks, so a file of thousands of people costs a handful
 * of queries, apart from the account check on people who already exist.
 *
 * @implements CanHandle<RecipePreviewRequested>
 */
class CheckRecipeCollaboratorsForPreview implements CanHandle
{
    protected const STANZA = 'collaborators';
    protected const CHUNK = 500;

    public function __construct(
        protected CollaboratorDatastore $collaborators,
        protected CollaboratorAliasesDatastore $aliases,
        protected ImportedCollaboratorEmails $emails,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param RecipePreviewRequested $event
     */
    public function handle(Event $event): void
    {
        /** @var array<string, RecipeCollaboratorEntry> $entries */
        $entries = [];

        foreach ($event->payload->getCollaborators() as $key => $data) {
            $entries[(string) $key] = RecipeCollaboratorEntry::fromArray($data);
        }

        if ($entries === []) {
            return;
        }

        try {
            $this->check($event, $entries);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $event->setSectionDetail(self::STANZA, 'checked', false);
        }
    }

    /**
     * @param array<string, RecipeCollaboratorEntry> $entries
     * @throws DatastoreErrorException
     */
    protected function check(RecipePreviewRequested $event, array $entries): void
    {
        $existing = $this->existingByEmail(array_map(static fn (RecipeCollaboratorEntry $entry) => $entry->email, $entries));
        $holders = $this->codeHolders(array_values(array_filter(array_map(static fn (RecipeCollaboratorEntry $entry) => $entry->referralCode, $entries))));
        $seenEmails = [];
        $seenCodes = [];
        $toEmail = [];

        foreach ($entries as $key => $entry) {
            $email = strtolower($entry->email);
            $match = $existing[$email] ?? null;

            $event->setEntryDetail(self::STANZA, $key, 'match', $match === null ? 'new' : 'existing');
            $event->setEntryDetail(self::STANZA, $key, 'existingStatus', $match?->getStatus());

            if (isset($seenEmails[$email])) {
                $event->addEntryProblem(self::STANZA, $key, 'email', 'This email address is on an earlier row too.');
            }

            $seenEmails[$email] = true;
            $this->checkReferralCode($event, $key, $entry, $match, $holders, $seenCodes);

            if ($entry->invite && !($match !== null && $entry->onExisting === RecipeCollaboratorEntry::SKIP)) {
                $toEmail[$key] = [$entry, $match];
            }
        }

        $this->checkEmails($event, $toEmail);
    }

    /**
     * @param array<string, int> $holders By lower-case code.
     * @param array<string, true> $seenCodes
     */
    protected function checkReferralCode(RecipePreviewRequested $event, string $key, RecipeCollaboratorEntry $entry, ?Collaborator $match, array $holders, array &$seenCodes): void
    {
        $code = $entry->referralCode;

        if ($code === null) {
            return;
        }

        $problem = RecipeCollaboratorEntry::referralCodeProblem($code);

        if ($problem !== null) {
            $event->addEntryProblem(self::STANZA, $key, 'referralCode', $problem);

            return;
        }

        $lower = mb_strtolower($code);

        if (isset($seenCodes[$lower])) {
            $event->addEntryProblem(self::STANZA, $key, 'referralCode', 'The referral code ' . $code . ' is on an earlier row too. Codes ignore upper and lower case.');

            return;
        }

        $seenCodes[$lower] = true;
        $holder = $holders[$lower] ?? null;

        if ($holder !== null && $holder !== $match?->getId()) {
            $event->addEntryProblem(self::STANZA, $key, 'referralCode', 'Another collaborator already uses the referral code ' . $code . '. Codes ignore upper and lower case.');

            return;
        }

        if ($match !== null && $holder === null && $entry->onExisting !== RecipeCollaboratorEntry::UPDATE) {
            $event->addEntryNotice(self::STANZA, $key, 'referralCode', 'They already have a referral code, so this one is used only if you update people already in Siren.');
        }
    }

    /**
     * @param array<string, array{0: RecipeCollaboratorEntry, 1: Collaborator|null}> $toEmail
     * @throws DatastoreErrorException
     */
    protected function checkEmails(RecipePreviewRequested $event, array $toEmail): void
    {
        if ($toEmail === []) {
            return;
        }

        $available = $this->emails->isAvailable();
        $people = [];

        foreach ($toEmail as [$entry, $match]) {
            $people[$entry->email] = $match;
        }

        $states = $available ? $this->emails->plan($people) : [];
        $count = 0;

        foreach ($toEmail as $key => [$entry, $match]) {
            if (!$available) {
                $event->setEntryDetail(self::STANZA, $key, 'invitation', ImportedCollaboratorEmails::UNAVAILABLE);
                continue;
            }

            $status = $this->statusAfter($entry, $match);

            if (!in_array($status, ['active', 'pending', Collaborator::INVITED], true)) {
                $event->setEntryDetail(self::STANZA, $key, 'invitation', null);
                $event->addEntryNotice(self::STANZA, $key, 'invitation', 'They will not be emailed, because they are ' . $status . '.');
                continue;
            }

            $state = $states[$entry->email] ?? ImportedCollaboratorEmails::SEND;
            $event->setEntryDetail(self::STANZA, $key, 'invitation', $state);

            if ($state === ImportedCollaboratorEmails::SEND) {
                $count++;
            } elseif ($state === ImportedCollaboratorEmails::ALREADY_INVITED) {
                $event->addEntryNotice(self::STANZA, $key, 'invitation', 'They were sent an invitation in the last week, so they won\'t get another.');
            } elseif ($state === ImportedCollaboratorEmails::HAS_ACCOUNT) {
                $event->addEntryNotice(self::STANZA, $key, 'invitation', 'They already have an account, so they won\'t be emailed.');
            }
        }

        $event->setSectionDetail(self::STANZA, 'invitations', [
            'available' => $available,
            'held' => $available && $this->emails->isHeld(),
            'count' => $count,
        ]);
    }

    /**
     * The status the collaborator will have once the entry is applied.
     */
    protected function statusAfter(RecipeCollaboratorEntry $entry, ?Collaborator $match): string
    {
        if ($match === null) {
            return $entry->statusForNew();
        }

        $current = (string) $match->getStatus();

        if ($entry->onExisting !== RecipeCollaboratorEntry::UPDATE || $current === Collaborator::INVITED) {
            return $current;
        }

        return $entry->statusForUpdate() ?? $current;
    }

    /**
     * The collaborators already here under the given addresses, by lower-case address.
     *
     * @param array<array-key, string> $emails
     * @return array<string, Collaborator>
     * @throws DatastoreErrorException
     */
    protected function existingByEmail(array $emails): array
    {
        $emails = array_values(array_unique(array_filter(array_map('trim', $emails), static fn (string $email) => $email !== '')));
        $found = [];

        foreach (array_chunk($emails, self::CHUNK) as $chunk) {
            /** @var list<Collaborator> $rows */
            $rows = $this->collaborators->andWhere([['column' => 'email', 'operator' => 'IN', 'value' => $chunk]]);

            foreach ($rows as $row) {
                $found[strtolower((string) $row->getEmail())] = $row;
            }
        }

        return $found;
    }

    /**
     * Who holds each referral code, by lower-case code.
     *
     * @param list<string> $codes
     * @return array<string, int>
     * @throws DatastoreErrorException
     */
    protected function codeHolders(array $codes): array
    {
        $holders = [];

        foreach (array_chunk(array_values(array_unique($codes)), self::CHUNK) as $chunk) {
            /** @var list<Alias> $rows */
            $rows = $this->aliases->andWhere([
                ['column' => 'code', 'operator' => 'IN', 'value' => $chunk],
                ['column' => 'type', 'operator' => '=', 'value' => TrackingCodeService::TYPE],
            ]);

            foreach ($rows as $row) {
                $holders[mb_strtolower($row->getCode())] = $row->getCollaboratorId();
            }
        }

        return $holders;
    }
}
