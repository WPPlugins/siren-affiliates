<?php

namespace Siren\StoreRecords\Service\Services;

use Siren\StoreRecords\Core\Support\Rows;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\StoreRecords\Core\Interfaces\StoreRecord;
use Siren\StoreRecords\Core\Interfaces\StoreRecordKind;
use Siren\StoreRecords\Core\Models\MatchCandidate;
use Siren\StoreRecords\Core\Models\MergeSuggestion;

/**
 * Keeps each kind's `{kind}MergeSuggestions` rows: one row for each pair of
 * records that may be the same thing, with the strongest signal that
 * matched them.
 *
 * Suggestions come only from Siren's own rows, through the kind's
 * {@see StoreRecordKind::findMatchCandidates()}. Siren never merges on its
 * own: a row is a suggestion until a merchant merges the pair or dismisses
 * it. A dismissed pair stays dismissed, whatever later matches it again,
 * because its row stays and the pair is unique.
 */
class MergeSuggestionService
{
    /** The most suggestions one record keeps. */
    public const MAX_PER_RECORD = 50;

    /**
     * Brings one record's suggestions up to date: adds a row for each new
     * candidate, raises a row's signal when a stronger one matches, and
     * removes open rows whose records no longer match. Dismissed rows stay.
     *
     * @throws DatastoreErrorException
     */
    public function refresh(StoreRecordKind $kind, int $recordId): void
    {
        $record = $this->record($kind, $recordId);

        if ($record === null || $record->getMergedIntoId() !== null) {
            return;
        }

        $best = [];
        foreach ($kind->findMatchCandidates($record) as $candidate) {
            if ($candidate->recordId === $recordId) {
                continue;
            }

            $current = $best[$candidate->recordId] ?? null;
            if ($current === null || $candidate->strength > $current->strength) {
                $best[$candidate->recordId] = $candidate;
            }
        }

        uasort($best, fn (MatchCandidate $a, MatchCandidate $b) => $b->strength <=> $a->strength);

        $existing = [];
        foreach ($this->involving($kind, [$recordId]) as $row) {
            $existing[$this->otherOf($row, $recordId)] = $row;
        }

        foreach ($existing as $otherId => $row) {
            if (!$row->isDismissed() && !isset($best[$otherId])) {
                $kind->getSuggestions()->delete($row->getId());
            }
        }

        foreach (array_slice($best, 0, static::MAX_PER_RECORD, true) as $otherId => $candidate) {
            $row = $existing[$otherId] ?? null;

            if ($row !== null) {
                if (!$row->isDismissed() && $candidate->strength > $row->getStrength()) {
                    $kind->getSuggestions()->update($row->getId(), ['matchSignal' => $candidate->signal, 'strength' => $candidate->strength]);
                }

                continue;
            }

            $other = $this->record($kind, $otherId);
            if ($other === null || $other->getMergedIntoId() !== null) {
                continue;
            }

            $this->write($kind, $recordId, $otherId, $candidate, MergeSuggestion::STATE_OPEN);
        }
    }

    /**
     * Marks a suggestion as not a match, for good.
     *
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    public function dismiss(StoreRecordKind $kind, int $suggestionId): MergeSuggestion
    {
        $suggestions = $kind->getSuggestions();
        /** @var MergeSuggestion $row */
        $row = $suggestions->find($suggestionId);

        if (!$row->isDismissed()) {
            $suggestions->update($suggestionId, ['state' => MergeSuggestion::STATE_DISMISSED]);
            /** @var MergeSuggestion $row */
            $row = $suggestions->find($suggestionId);
        }

        return $row;
    }

    /**
     * Records that two records are not a match, whether or not Siren had
     * suggested them, such as after a merchant split one off the other.
     *
     * @throws DatastoreErrorException
     */
    public function dismissPair(StoreRecordKind $kind, int $recordId, int $otherRecordId, string $signal): void
    {
        $row = $this->pair($kind, $recordId, $otherRecordId);

        if ($row === null) {
            $this->write($kind, $recordId, $otherRecordId, new MatchCandidate($otherRecordId, $signal, 0), MergeSuggestion::STATE_DISMISSED);

            return;
        }

        if (!$row->isDismissed()) {
            $kind->getSuggestions()->update($row->getId(), ['state' => MergeSuggestion::STATE_DISMISSED]);
        }
    }

    /**
     * After a merge: removes the suggestions between the merged records and
     * the survivor, and moves the merged records' other suggestions onto the
     * survivor. Where both already had a row with the same third record, a
     * dismissal on either side wins, and otherwise the stronger signal stays.
     *
     * @param list<int> $mergedIds
     * @throws DatastoreErrorException
     */
    public function foldInto(StoreRecordKind $kind, int $survivorId, array $mergedIds): void
    {
        $group = [$survivorId, ...$mergedIds];
        $suggestions = $kind->getSuggestions();

        $survivorRows = [];
        foreach ($this->involving($kind, [$survivorId]) as $row) {
            $other = $this->otherOf($row, $survivorId);

            if (in_array($other, $group, true)) {
                $suggestions->delete($row->getId());
                continue;
            }

            $survivorRows[$other] = $row;
        }

        foreach ($this->involving($kind, $mergedIds) as $row) {
            $inGroup = array_values(array_intersect([$row->getRecordId(), $row->getOtherRecordId()], $group));

            if (count($inGroup) === 2) {
                $suggestions->delete($row->getId());
                continue;
            }

            $third = in_array($row->getRecordId(), $group, true) ? $row->getOtherRecordId() : $row->getRecordId();
            $kept = $survivorRows[$third] ?? null;

            if ($kept === null) {
                [$first, $second] = MergeSuggestion::orderedPair($survivorId, $third);
                $suggestions->update($row->getId(), ['recordId' => $first, 'otherRecordId' => $second]);
                $survivorRows[$third] = $row;
                continue;
            }

            $changes = [];
            if ($row->isDismissed() && !$kept->isDismissed()) {
                $changes['state'] = MergeSuggestion::STATE_DISMISSED;
            }
            if ($row->getStrength() > $kept->getStrength()) {
                $changes['matchSignal'] = $row->getSignal();
                $changes['strength'] = $row->getStrength();
            }
            if ($changes !== []) {
                $suggestions->update($kept->getId(), $changes);
            }

            $suggestions->delete($row->getId());
        }
    }

    /**
     * The suggestions that involve any of these records, open or dismissed,
     * strongest first.
     *
     * @param list<int> $recordIds
     * @return list<MergeSuggestion>
     * @throws DatastoreErrorException
     */
    public function involving(StoreRecordKind $kind, array $recordIds, ?string $state = null): array
    {
        if ($recordIds === []) {
            return [];
        }

        $conditions = [
            ['type' => 'OR', 'clauses' => [
                ['column' => 'recordId', 'operator' => 'IN', 'value' => $recordIds],
                ['column' => 'otherRecordId', 'operator' => 'IN', 'value' => $recordIds],
            ]],
        ];

        if ($state !== null) {
            $conditions[] = ['type' => 'AND', 'clauses' => [['column' => 'state', 'operator' => '=', 'value' => $state]]];
        }

        return Rows::of($kind->getSuggestions()->where($conditions, null, null, 'strength', 'DESC'), MergeSuggestion::class);
    }

    /**
     * The other record of a pair, seen from one of them.
     */
    public function otherOf(MergeSuggestion $row, int $recordId): int
    {
        return $row->getRecordId() === $recordId ? $row->getOtherRecordId() : $row->getRecordId();
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function pair(StoreRecordKind $kind, int $recordId, int $otherRecordId): ?MergeSuggestion
    {
        [$first, $second] = MergeSuggestion::orderedPair($recordId, $otherRecordId);

        $rows = Rows::of($kind->getSuggestions()->andWhere([
            ['column' => 'recordId', 'operator' => '=', 'value' => $first],
            ['column' => 'otherRecordId', 'operator' => '=', 'value' => $second],
        ], 1), MergeSuggestion::class);

        return $rows[0] ?? null;
    }

    /**
     * Adds a row for the pair. When another request added the same pair a
     * moment before, its row stands.
     *
     * @throws DatastoreErrorException
     */
    protected function write(StoreRecordKind $kind, int $recordId, int $otherRecordId, MatchCandidate $candidate, string $state): void
    {
        [$first, $second] = MergeSuggestion::orderedPair($recordId, $otherRecordId);

        try {
            $kind->getSuggestions()->create([
                'recordId' => $first,
                'otherRecordId' => $second,
                'matchSignal' => $candidate->signal,
                'strength' => $candidate->strength,
                'state' => $state,
            ]);
        } catch (DuplicateEntryException $e) {
            // Another request suggested the same pair. One row is enough.
        }
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function record(StoreRecordKind $kind, int $recordId): ?StoreRecord
    {
        try {
            $record = $kind->getRecords()->find($recordId);
        } catch (RecordNotFoundException $e) {
            return null;
        }

        return $record instanceof StoreRecord ? $record : null;
    }
}
