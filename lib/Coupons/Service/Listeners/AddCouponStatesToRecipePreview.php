<?php

namespace Siren\Coupons\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Coupons\Service\Services\CouponCodeHolders;
use Siren\Recipes\Core\Events\RecipePreviewRequested;

/**
 * Says, for each recipe collaborator's coupon codes, what linking them
 * would do: `store` when a store already sent the code, `waiting` when no
 * store has yet, so it credits them once the store sends it, and `taken`
 * when it credits another collaborator, which is a problem on the entry,
 * since the import never moves a code from one person to another.
 *
 * @implements CanHandle<RecipePreviewRequested>
 */
class AddCouponStatesToRecipePreview implements CanHandle
{
    public function __construct(
        protected CouponCodeHolders $holders,
        protected CollaboratorDatastore $collaborators,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param RecipePreviewRequested $event
     */
    public function handle(Event $event): void
    {
        $codesByKey = [];
        $emails = [];

        foreach ($event->payload->getCollaborators() as $key => $data) {
            $codes = [];

            foreach (is_array($data['coupons'] ?? null) ? $data['coupons'] : [] as $coupon) {
                $code = is_array($coupon) && is_string($coupon['code'] ?? null) ? trim($coupon['code']) : '';

                if ($code !== '') {
                    $codes[] = $code;
                }
            }

            if ($codes !== []) {
                $codesByKey[(string) $key] = $codes;
                $emails[(string) $key] = is_string($data['email'] ?? null) ? trim($data['email']) : '';
            }
        }

        if ($codesByKey === []) {
            return;
        }

        try {
            $known = $this->holders->lookup(array_merge(...array_values($codesByKey)));
            $ids = $this->idsByEmail(array_values($emails));
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return;
        }

        $seen = [];

        foreach ($codesByKey as $key => $codes) {
            $ownId = $ids[strtolower($emails[$key])] ?? null;
            $states = [];

            foreach ($codes as $code) {
                $lower = strtolower($code);
                $found = $known[$lower] ?? null;

                if (isset($seen[$lower]) && $seen[$lower] !== $key) {
                    $states[] = ['code' => $code, 'state' => 'taken'];
                    $event->addEntryProblem('collaborators', $key, 'coupons', 'The coupon code ' . $code . ' is on an earlier row too.');
                    continue;
                }

                $seen[$lower] = $key;

                if ($found !== null && $found['holderId'] !== null && $found['holderId'] !== $ownId) {
                    $states[] = ['code' => $code, 'state' => 'taken'];
                    $event->addEntryProblem('collaborators', $key, 'coupons', 'The coupon code ' . $code . ' already credits another collaborator.');
                    continue;
                }

                $state = $found['state'] ?? CouponCodeHolders::WAITING;
                $states[] = ['code' => $code, 'state' => $state];

                if ($state === CouponCodeHolders::WAITING) {
                    $event->addEntryNotice('collaborators', $key, 'coupons', 'Your store has not sent the coupon code ' . $code . ' yet. It credits them once the store sends it.');
                }
            }

            $event->setEntryDetail('collaborators', $key, 'coupons', $states);
        }
    }

    /**
     * @param list<string> $emails
     * @return array<string, int>
     * @throws DatastoreErrorException
     */
    protected function idsByEmail(array $emails): array
    {
        $emails = array_values(array_unique(array_filter($emails, static fn (string $email) => $email !== '')));
        $ids = [];

        foreach (array_chunk($emails, 500) as $chunk) {
            /** @var list<Collaborator> $rows */
            $rows = $this->collaborators->andWhere([['column' => 'email', 'operator' => 'IN', 'value' => $chunk]]);

            foreach ($rows as $row) {
                $ids[strtolower((string) $row->getEmail())] = $row->getId();
            }
        }

        return $ids;
    }
}
