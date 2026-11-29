<?php

namespace Siren\Notes\Service\Services;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Fulfillments\Core\Enums\PayoutWaitingReasons;
use Siren\Fulfillments\Core\Models\Payout;
use Siren\Core\Interfaces\OwnedByCollaborator;
use Siren\Notes\Core\Datastores\Note\Interfaces\NoteDatastore;
use Siren\Notes\Core\Interfaces\SharedNotes;
use Siren\Notes\Core\Models\Note;
use Siren\Notes\Core\Support\HandwrittenNote;
use Siren\Notes\Core\Support\NoteDetails;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Datastores\ObligationSupersession\Interfaces\ObligationSupersessionDatastore;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Obligations\Core\Models\ObligationSupersession;

/**
 * A collaborator's view of one of their own records (A11): its activity, a
 * "why" line, and the record's flowchart when that is safe to show.
 *
 * Record types: `obligation` (a reward), `payout` and `engagement`. A sale
 * credited to the collaborator is reached through its reward, never as a
 * transaction, since the collaborator role holds no Transaction grant.
 *
 * Isolation, in order:
 * 1. Ownership. The record must belong to `$collaboratorId`, the session's own
 *    collaborator in the tenant the request was admitted to. Any other record,
 *    and a missing one, throw the same RecordNotFoundException, so the answer
 *    never says whether someone else's id exists (KB 589 D3).
 * 2. Which notes. Only notes linked to this record, and only blueprint keys
 *    in {@see self::COLLABORATOR_KEYS}. A key that can name another
 *    collaborator, another program on a shared sale, or a group's losers is
 *    left out, and a key added later stays out until listed (deny by default,
 *    as the analytics collaborator report policy is).
 *    Handwritten notes stay out, except one a manager shared with this
 *    collaborator ({@see SharedNotes}). A shared note shows when it is
 *    written on this record, is still handwritten, and the share names this
 *    collaborator. It reads as `{id, text, date, author: "the organization"}`
 *    with the latest text only, never an older version or who wrote it, and
 *    a `{type:id}` token for a record that is not this collaborator's own
 *    reads as neutral words ({@see self::SHARED_TOKEN_WORDS}). Packet
 *    pkt/1075-v2-note-sharing (decision 6) adds this to forRecord().
 * 3. Wording. Staff are named "the organization", never by email, and the
 *    collaborator is named "you".
 * 4. Flowchart. The record chain ({@see RecordChainBuilder}) is shown only when
 *    every engagement, conversion and reward in it is this collaborator's.
 *    Otherwise `flowchart` is null and `flowchartWithheld` is true. When it
 *    shows, it is built with `readable` set to {@see self::FLOWCHART_TYPES},
 *    so it holds no transaction row of its own. It is a projection, built field
 *    by field from the chain, so a field the chain gains later never reaches the
 *    collaborator. No free text passes through: the chain's reasons, a rejection's
 *    handwritten words, a payout's provider message and its note are all dropped.
 *    A chain that was capped is withheld too, since the engagements the cap left
 *    out can't be checked. A payout's flowchart is built from its first reward. Every conversion's
 *    `decidedBy` reads `{kind: "organization", name: null}`, whoever decided.
 *    A sale reached through the chain carries its date and status only,
 *    never its products, amount or refunds. `notCreditedSales` and every
 *    `whyNotCredited` line are dropped, since they can name other sales on
 *    the opportunity.
 *
 * The collaborator role gets no grant on Note. The route checks Read on the
 * record's own type, which the role already holds, so GET /notes and GET
 * /notes/chain stay refused to collaborators (KB 589 D1).
 *
 * Answer: `{recordType, recordId, why: string|null, items: list<{id, text, date}>, flowchart: array|null, flowchartWithheld: bool}`.
 * `why` comes from the record's own reason first (a reward's hold reason,
 * worded by {@see self::HOLD_REASONS}, a payout's failure or waiting reason,
 * a reward replaced after a refund),
 * then from the newest listed note that carries a reason (a rejection's
 * reason, a reversal's order end), then, for a rejected reward, the decision
 * itself ({@see self::REJECTED_WORDS}).
 *
 * Packet pkt/1075-v2-activity (B10).
 */
class CollaboratorRecordActivity
{
    public const TYPES = ['obligation', 'payout', 'engagement'];

    /** The author a shared handwritten note shows, whoever wrote it. */
    public const SHARED_AUTHOR = 'the organization';

    /** What a token for a record that is not the collaborator's own reads as in a shared note. */
    public const SHARED_TOKEN_WORDS = 'another record';

    /** What a token for the collaborator's own record reads as in a shared note, by record type. Fixed words, never a label. */
    public const OWN_TOKEN_WORDS = [
        'collaborator' => 'you',
        'obligation' => 'your reward',
        'payout' => 'your payout',
        'engagement' => 'your activity',
    ];

    /**
     * Note blueprint keys a collaborator may read on their own record.
     *
     * The packet may add keys from the registered blueprints that pass the
     * rule above, and must keep these. `conversion_approved` and every
     * handwritten key never join: the first names the member who decided,
     * and the second is staff's own words.
     */
    public const COLLABORATOR_KEYS = [
        'obligation_issued',
        'obligation_status_changed',
        'reward_held_for_review',
        'reward_held_for_currency_review',
    ];

    /** The record types a flowchart is built over, for {@see RecordChainBuilder::build()}'s `readable`. */
    public const FLOWCHART_TYPES = ['engagement', 'conversion', 'obligation', 'payout', 'opportunity'];

    /** The `why` line of a reward on hold, by its hold reason. */
    public const HOLD_REASONS = [
        'foreign_currency' => 'This reward is on hold while the organization checks a sale in another currency.',
        'test_sale' => 'This reward came from a test sale, so it is never paid.',
    ];

    /** The most notes one answer holds, newest first. */
    public const LIMIT = 100;

    /** The words of a note, by blueprint key and no more. `{status}` words are filled by {@see self::statusWord()}. */
    public const NOTE_WORDS = [
        'obligation_issued' => 'This reward was issued to you.',
        'reward_held_for_review' => 'This reward is on hold while the organization reviews it.',
        'reward_held_for_currency_review' => 'This reward is on hold while the organization checks a sale in another currency.',
    ];

    /** What a status reads as. A status not listed here is left out of the words. */
    public const STATUS_WORDS = [
        'draft' => 'waiting for review',
        'approved' => 'approved',
        'rejected' => 'rejected',
        'complete' => 'paid',
        'cancelled' => 'cancelled',
        'deleted' => 'removed',
    ];

    /** A status-change note's own reason, by its `why` detail. */
    public const CHANGE_REASONS = [
        'conversion_rejected' => 'This reward was rejected because the organization rejected the sale it came from.',
        'conversion_approved' => 'This reward was approved because the organization approved the sale it came from.',
        'conversion_pending' => 'This reward went back to waiting for review because the sale it came from went back to pending.',
        'collaborator_never_active' => 'This reward was cancelled because your account was never made active.',
    ];

    /**
     * The `why` line of a rejected reward that no note explains further. Siren keeps no typed reason for a
     * rejection by hand, so the line states the decision (A11).
     */
    public const REJECTED_WORDS = 'The organization rejected this reward.';

    /** The `why` line of a payout, by its state. */
    public const PAYOUT_WORDS = [
        'failed' => "This payout didn't go through. Contact the organization if it stays this way.",
        'stripe_account_missing' => 'This payout is waiting for you to connect a Stripe account.',
        'stripe_account_incomplete' => 'This payout is waiting for you to finish setting up your Stripe account.',
        'paypal_email_missing' => 'This payout is waiting for you to add a PayPal email address.',
    ];

    /** The `why` line of a reward replaced after a refund. */
    public const REPLACED_WORDS = [
        'replaced' => 'This reward was replaced with a new one after part of the order was refunded.',
        'nothing' => 'This reward came to nothing after part of the order was refunded.',
    ];

    public function __construct(
        protected ObligationDatastore $obligations,
        protected PayoutDatastore $payouts,
        protected EngagementDatastore $engagements,
        protected ObligationSupersessionDatastore $supersessions,
        protected NearMissReasons $notes,
        protected RecordChainBuilder $chains,
        protected DateFormatterService $dates,
        /** Null only where a test builds the class by hand. The container passes the bound {@see SharedNotes}. */
        protected ?SharedNotes $shared = null,
        /** Null only where a test builds the class by hand, which then reads no shared note. */
        protected ?NoteDatastore $noteStore = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     * @throws RecordNotFoundException When the record is missing or not this collaborator's.
     * @throws \InvalidArgumentException When the type is not one of {@see self::TYPES}.
     * @throws DatastoreErrorException
     */
    public function forRecord(string $recordType, int $recordId, int $collaboratorId): array
    {
        if (!in_array($recordType, self::TYPES, true)) {
            throw new \InvalidArgumentException('Choose a record to see.');
        }

        // Ownership first. Every other answer of this class rests on it.
        [$obligation, $payout] = $this->owned($recordType, $recordId, $collaboratorId);

        $found = $this->notes->find([$recordType => [$recordId]], self::COLLABORATOR_KEYS);
        $items = [];
        $why = $this->ownReason($recordType, $obligation, $payout);
        $reasonFromNote = null;

        foreach ($found->linkedTo($recordType, $recordId) as $noteId) {
            $note = $found->note($noteId);

            // A note that links another collaborator is never shown, whatever its key.
            if ($note === null || array_diff($found->recordsOf($noteId, 'collaborator'), [$collaboratorId]) !== []) {
                continue;
            }

            $words = $this->wordsOf($note);

            if ($words === null) {
                continue;
            }

            if (count($items) < self::LIMIT) {
                $items[] = ['id' => $noteId, 'text' => $words['text'], 'date' => $this->dates->getDateStringOrNull($note->getCreatedDate()), 'author' => null];
            }

            $reasonFromNote ??= $words['why'];
        }

        $items = $this->withShared($items, $recordType, $recordId, $collaboratorId);

        [$flowchart, $withheld] = $this->flowchart($recordType, $obligation, $payout, $recordId, $collaboratorId);

        return [
            'recordType' => $recordType,
            'recordId' => $recordId,
            'why' => $why ?? $reasonFromNote ?? ($obligation?->getStatus() === 'rejected' ? self::REJECTED_WORDS : null),
            'items' => $items,
            'flowchart' => $flowchart,
            'flowchartWithheld' => $withheld,
        ];
    }

    /**
     * The items with the handwritten notes written on this record that a manager shared with the collaborator.
     * A shared note is read from the note itself, so it shows its latest text, and it is listed under the
     * record page's own limit. The page keeps the order it had, newest first.
     *
     * @param list<array{id: int, text: string, date: string|null, author: string|null}> $items
     * @return list<array{id: int, text: string, date: string|null, author: string|null}>
     * @throws DatastoreErrorException
     */
    protected function withShared(array $items, string $recordType, int $recordId, int $collaboratorId): array
    {
        if ($this->shared === null || $this->noteStore === null) {
            return $items;
        }

        /** @var list<Note> $written */
        $written = $this->noteStore->andWhere([
            ['column' => 'creationSource', 'operator' => '=', 'value' => $recordType],
            ['column' => 'creationSourceId', 'operator' => '=', 'value' => $recordId],
            ['column' => 'content', 'operator' => '=', 'value' => HandwrittenNote::KEY],
        ], 500, null, 'dateCreated', 'DESC');

        if ($written === []) {
            return $items;
        }

        $sharedIds = array_flip($this->shared->sharedWith($collaboratorId, array_map(static fn(Note $note): int => $note->getId(), $written)));
        $added = false;

        foreach ($written as $note) {
            if (isset($sharedIds[$note->getId()]) && HandwrittenNote::is($note)) {
                $items[] = ['id' => $note->getId(), 'text' => $this->sharedText($note, $collaboratorId), 'date' => $this->dates->getDateStringOrNull($note->getCreatedDate()), 'author' => self::SHARED_AUTHOR];
                $added = true;
            }
        }

        if ($added) {
            usort($items, static fn(array $a, array $b): int => [(string) $b['date'], $b['id']] <=> [(string) $a['date'], $a['id']]);
        }

        return array_slice($items, 0, self::LIMIT);
    }

    /**
     * What a shared handwritten note says to the collaborator: its latest text, with each `{type:id}` token
     * in fixed words, never the record's label (decision 6, A145). A token for the collaborator reads "you",
     * and one for a reward, payout or engagement of theirs reads "your reward", "your payout" or "your
     * activity". Every other token reads {@see self::SHARED_TOKEN_WORDS}, so a note never names another
     * collaborator, an email, or a program (A164). The rest of the text is the manager's own words.
     *
     * @throws DatastoreErrorException
     */
    public function sharedText(Note $note, int $collaboratorId): string
    {
        $body = (string) $note->getBody();
        $tokens = HandwrittenNote::tokensIn($body);
        $owned = $this->ownedTokens($tokens, $collaboratorId);
        $labels = [];

        foreach ($tokens as $token) {
            $key = $token['sourceType'] . ':' . $token['sourceId'];
            $labels[$key] = match (true) {
                $token['sourceType'] === 'collaborator' && $token['sourceId'] === $collaboratorId => 'you',
                isset($owned[$key]) => self::OWN_TOKEN_WORDS[$token['sourceType']],
                default => self::SHARED_TOKEN_WORDS,
            };
        }

        return HandwrittenNote::plain($body, $labels);
    }

    /**
     * The tokens that name a reward, payout or engagement of the collaborator.
     *
     * @param list<array{sourceType: string, sourceId: int}> $tokens
     * @return array<string, true> By `type:id`.
     * @throws DatastoreErrorException
     */
    protected function ownedTokens(array $tokens, int $collaboratorId): array
    {
        $ids = [];

        foreach ($tokens as $token) {
            if (isset(self::OWN_TOKEN_WORDS[$token['sourceType']]) && $token['sourceType'] !== 'collaborator') {
                $ids[$token['sourceType']][] = $token['sourceId'];
            }
        }

        $owned = [];

        foreach (['obligation' => $this->obligations, 'payout' => $this->payouts, 'engagement' => $this->engagements] as $type => $store) {
            if (!isset($ids[$type])) {
                continue;
            }

            foreach ($store->findMultiple($ids[$type]) as $record) {
                if (($record instanceof Obligation || $record instanceof Payout || $record instanceof Engagement) && $record->getCollaboratorId() === $collaboratorId) {
                    $owned[$type . ':' . $record->getId()] = true;
                }
            }
        }

        return $owned;
    }

    /**
     * The record, when it is this collaborator's.
     *
     * @return array{0: Obligation|null, 1: Payout|null}
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    protected function owned(string $type, int $id, int $collaboratorId): array
    {
        $own = match ($type) {
            'obligation' => $this->obligations->find($id),
            'payout' => $this->payouts->find($id),
            default => $this->engagements->find($id),
        };

        if (!$own instanceof OwnedByCollaborator || $own->getCollaboratorId() !== $collaboratorId) {
            throw new RecordNotFoundException('No such record.');
        }

        return [$own instanceof Obligation ? $own : null, $own instanceof Payout ? $own : null];
    }

    /**
     * The record's own reason, in fixed words.
     *
     * @throws DatastoreErrorException
     */
    protected function ownReason(string $type, ?Obligation $obligation, ?Payout $payout): ?string
    {
        if ($obligation !== null) {
            $held = self::HOLD_REASONS[(string) $obligation->getHoldReason()] ?? null;

            if ($held !== null) {
                return $held;
            }

            foreach ($this->supersessionsOf($this->supersessions->andWhere([
                ['column' => 'supersededObligationId', 'operator' => '=', 'value' => $obligation->getId()],
            ], 1, null, 'id', 'DESC')) as $supersession) {
                return self::REPLACED_WORDS[$supersession->wasReplaced() ? 'replaced' : 'nothing'];
            }
        }

        if ($payout !== null) {
            if ($payout->getStatus() === 'failed') {
                return self::PAYOUT_WORDS['failed'];
            }

            if ($payout->isWaitingOnCollaborator() && in_array($payout->getWaitingReason(), PayoutWaitingReasons::getValues(), true)) {
                return self::PAYOUT_WORDS[(string) $payout->getWaitingReason()] ?? null;
            }
        }

        return null;
    }

    /**
     * What a listed note reads as, and the reason it carries, if any. Public
     * so the person feed ({@see CollaboratorActivityFeed}) words its items
     * with the same sentences, never a copy.
     *
     * @return array{text: string, why: string|null}|null Null when the key is not on the list.
     */
    public function wordsOf(Note $note): ?array
    {
        $key = NoteDetails::keyOf($note->getContent());

        if (!in_array($key, self::COLLABORATOR_KEYS, true)) {
            return null;
        }

        if ($key !== 'obligation_status_changed') {
            return ['text' => self::NOTE_WORDS[$key], 'why' => null];
        }

        $details = NoteDetails::detailsOf($note->getContent());
        $from = self::STATUS_WORDS[$details['previousStatus'] ?? ''] ?? null;
        $to = self::STATUS_WORDS[$details['newStatus'] ?? ''] ?? null;
        $text = 'This reward was changed by the organization' . ($to === null ? '.' : ($from === null ? " to {$to}." : " from {$from} to {$to}."));

        return ['text' => $text, 'why' => self::CHANGE_REASONS[$details['why'] ?? ''] ?? null];
    }

    /**
     * The collaborator's flowchart, or null with the flag set when it can't be shown safely.
     *
     * @return array{0: array<string, mixed>|null, 1: bool}
     * @throws DatastoreErrorException
     */
    protected function flowchart(string $type, ?Obligation $obligation, ?Payout $payout, int $id, int $collaboratorId): array
    {
        [$chainType, $chainId] = match (true) {
            $payout !== null => ['obligation', $this->firstRewardOf($payout)],
            $obligation !== null => ['obligation', $id],
            default => ['engagement', $id],
        };

        // A payout with no reward has no chain to draw. Nothing is held back.
        if ($chainId === null) {
            return [null, false];
        }

        try {
            $chain = $this->chains->build($chainType, $chainId, self::FLOWCHART_TYPES);
        } catch (RecordNotFoundException $e) {
            return [null, true];
        }

        $shown = $this->project($chain, $collaboratorId);

        return $shown === null ? [null, true] : [$shown, false];
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function firstRewardOf(Payout $payout): ?int
    {
        foreach ($this->obligationsOf($this->obligations->andWhere([
            ['column' => 'payoutId', 'operator' => '=', 'value' => $payout->getId()],
        ], 1, null, 'id', 'ASC')) as $reward) {
            if ($reward->getCollaboratorId() === $payout->getCollaboratorId()) {
                return $reward->getId();
            }
        }

        return null;
    }

    /**
     * @param array<mixed> $models
     * @return list<ObligationSupersession>
     */
    protected function supersessionsOf(array $models): array
    {
        return array_values(array_filter($models, fn(mixed $model): bool => $model instanceof ObligationSupersession));
    }

    /**
     * @param array<mixed> $models
     * @return list<Obligation>
     */
    protected function obligationsOf(array $models): array
    {
        return array_values(array_filter($models, fn(mixed $model): bool => $model instanceof Obligation));
    }

    /**
     * The chain as a collaborator may see it, built field by field, or null
     * when it holds anything that isn't theirs or can't be proven to be.
     *
     * @param array<string, mixed> $chain
     * @return array<string, mixed>|null
     * @throws DatastoreErrorException
     */
    protected function project(array $chain, int $collaboratorId): ?array
    {
        if (!empty($chain['capped'])) {
            return null;
        }

        $rewardIds = [];
        $payoutIds = [];

        foreach ($chain['chains'] as $one) {
            if (!empty($one['capped'])) {
                return null;
            }

            foreach ($one['paths'] as $path) {
                if (($path['engagement']['collaborator']['id'] ?? null) !== $collaboratorId) {
                    return null;
                }

                foreach ($path['obligations'] as $reward) {
                    $rewardIds[] = $reward['id'];
                }
            }

            foreach ($one['payouts'] as $sent) {
                $payoutIds[] = $sent['id'];
            }
        }

        if (!$this->allTheirs($this->obligations->findMultiple(array_values(array_unique($rewardIds))), $collaboratorId)
            || !$this->allTheirs($this->payouts->findMultiple(array_values(array_unique($payoutIds))), $collaboratorId)) {
            return null;
        }

        $chains = [];

        foreach ($chain['chains'] as $one) {
            $chains[] = [
                'opportunity' => ['id' => $one['opportunity']['id'], 'status' => $one['opportunity']['status'], 'dateCreated' => $one['opportunity']['dateCreated']],
                'outcome' => $one['outcome'],
                'ending' => $one['ending'],
                'winningEngagementIds' => $one['winningEngagementIds'],
                'reversedEngagementIds' => $one['reversedEngagementIds'],
                'paths' => array_map(fn(array $path): array => $this->projectPath($path), $one['paths']),
                'payouts' => array_map(fn(array $sent): array => [
                    'id' => $sent['id'],
                    'status' => $sent['status'],
                    'value' => $sent['value'],
                    'currency' => $sent['currency'],
                    'waitingReason' => in_array($sent['waitingReason'], PayoutWaitingReasons::getValues(), true) ? $sent['waitingReason'] : null,
                    'datePaid' => $sent['datePaid'],
                ], $one['payouts']),
            ];
        }

        return [
            'record' => ['type' => $chain['record']['type'], 'id' => $chain['record']['id']],
            'replacedObligation' => $chain['replacedObligation'],
            'chains' => $chains,
        ];
    }

    /**
     * @param array<string, mixed> $path
     * @return array<string, mixed>
     */
    protected function projectPath(array $path): array
    {
        return [
            'engagement' => [
                'id' => $path['engagement']['id'],
                'status' => $path['engagement']['status'],
                'dateCreated' => $path['engagement']['dateCreated'],
                'couponCode' => $path['engagement']['couponCode'],
            ],
            'state' => $path['state'],
            'ending' => $path['ending'],
            'conversions' => array_map(fn(array $conversion): array => [
                'id' => $conversion['id'],
                'type' => $conversion['type'],
                'status' => $conversion['status'],
                'dateCreated' => $conversion['dateCreated'],
                'obligationId' => $conversion['obligationId'],
                'won' => $conversion['won'],
                'reversed' => $conversion['reversed'],
                'ending' => $conversion['ending'],
                'wonNothing' => $conversion['wonNothing'],
                // Whoever decided, a member or the system, reads as the organization.
                'decidedBy' => $conversion['decidedBy'] === null ? null : ['kind' => 'organization', 'name' => null],
            ], $path['conversions']),
            'obligations' => array_map(fn(array $reward): array => [
                'id' => $reward['id'],
                'status' => $reward['status'],
                'conversionId' => $reward['conversionId'],
                'dateCreated' => $reward['dateCreated'],
                'value' => $reward['value'],
                'currency' => $reward['currency'],
                'payoutId' => $reward['payoutId'],
            ], $path['obligations']),
        ];
    }

    /**
     * @param array<mixed> $records
     */
    protected function allTheirs(array $records, int $collaboratorId): bool
    {
        foreach ($records as $record) {
            if (!$record instanceof OwnedByCollaborator || $record->getCollaboratorId() !== $collaboratorId) {
                return false;
            }
        }

        return true;
    }
}
