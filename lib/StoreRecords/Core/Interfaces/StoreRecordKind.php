<?php

namespace Siren\StoreRecords\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\StoreRecords\Core\Models\MatchCandidate;
use Siren\StoreRecords\Core\Models\StoreFact;

/**
 * One kind of record Siren keeps of things stores also own: coupons, and
 * later products and customers.
 *
 * The parts every kind shares (the identity service, the suggestion service,
 * the merge and split service and the record capability service) work from
 * this definition, so a kind plugs in by implementing it and registering it
 * on {@see \Siren\StoreRecords\Core\Events\StoreRecordKindRegistryInitiated}.
 * Nothing in the shared parts names a kind.
 *
 * {@see \Siren\StoreRecords\Core\Abstracts\AbstractStoreRecordKind} holds
 * the defaults most kinds keep.
 */
interface StoreRecordKind
{
    /**
     * The kind's short name, such as `coupon`. It names the kind in the
     * registry, keeps one kind's locks apart from another's, and is the note
     * record type.
     */
    public static function getKind(): string;

    /**
     * The feature an integration declares when it provides this kind, from
     * {@see \Siren\Extensions\Core\Enums\Features}, such as `coupons`.
     */
    public static function getFeature(): string;

    /**
     * The identity column that names the Siren record, such as `couponId`.
     */
    public function getRecordIdColumn(): string;

    /**
     * The Siren records. Their models implement {@see StoreRecord}.
     */
    public function getRecords(): Datastore&DatastoreHasWhere&DatastoreHasCounts&DatastoreHasPrimaryKey;

    /**
     * The store copies. Their models implement {@see StoreIdentity}.
     */
    public function getIdentities(): Datastore&DatastoreHasWhere&DatastoreHasCounts&DatastoreHasPrimaryKey;

    /**
     * The kind's `{kind}MergeSuggestions` rows.
     */
    public function getSuggestions(): Datastore&DatastoreHasWhere&DatastoreHasCounts&DatastoreHasPrimaryKey;

    /**
     * The identity columns the kind matches by, such as a coupon's `code`
     * and `bindingCode`. A change to one is a rename, and the record's own
     * name follows it while the record has one identity.
     *
     * @return list<string>
     */
    public function getMatchColumns(): array;

    /**
     * The kind's own identity columns to write for a fact, such as a coupon's
     * `code` and `bindingCode`. Only the columns the fact says something
     * about: a column left out keeps its value.
     *
     * @return array<string, mixed>
     */
    public function identityValues(StoreFact $fact): array;

    /**
     * The Siren record's columns for a fact: a new record's, or the ones a
     * rename changes when the record has only this identity, such as a
     * coupon's `code`. Empty leaves the record alone on a rename.
     *
     * @param bool $isNew True for the record the fact creates, false for a rename.
     * @return array<string, mixed>
     */
    public function recordValues(StoreFact $fact, bool $isNew): array;

    /**
     * Clauses that find an identity holding the same match values as the
     * fact, any one of which may match, such as `code` or `bindingCode` equal
     * to the fact's code. The identity service adds the store and the
     * deleted flag. Empty when the kind never joins an identity by value.
     *
     * @return list<array{column: string, operator: string, value: mixed}>
     */
    public function matchClauses(StoreFact $fact): array;

    /**
     * Whether the fact's match values name only identities that have no
     * store id yet. A customer's guest is known by an email hash among the
     * store's guests only, because a guest and an account with the same
     * email are two identities. A fact with a store id always looks among
     * identities without one, to adopt them.
     */
    public function matchesOnlyWithoutPlatformId(StoreFact $fact): bool;

    /**
     * Whether a new identity may join this record by value: through a wide
     * identity that covers its store, or a deleted one the store recreated.
     * A coupon refuses for a store credit coupon, whose code never credits
     * anyone. Adopting an identity at the same store is always allowed,
     * because it is the same store copy.
     */
    public function acceptsJoin(StoreRecord $record): bool;

    /**
     * Other records that may be the same thing as this one, found in Siren's
     * own rows only, never by asking an integration. Leave out merged
     * records and records on the same store, which the kind keeps apart on
     * purpose.
     *
     * @return list<MatchCandidate>
     */
    public function findMatchCandidates(StoreRecord $record): array;
}
