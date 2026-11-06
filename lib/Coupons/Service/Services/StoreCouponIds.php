<?php

namespace Siren\Coupons\Service\Services;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Coupons\Core\Interfaces\HasCouponRecords;
use Siren\Coupons\Core\Kinds\CouponRecordKind;
use Siren\Extensions\Service\Services\ExtensionRegistryService;
use Siren\StoreRecords\Core\Interfaces\StoreRecordKinds;
use Siren\StoreRecords\Core\Models\StoreFact;
use Siren\StoreRecords\Service\Services\StoreIdentityService;

/**
 * The store's own id for a coupon code, which a site's migration sends with
 * the code, and which Siren Cloud records when the code lands.
 *
 * The site asks its stores. Each active integration that lists its coupons
 * ({@see HasCouponRecords}) is read once, and a code takes an id only when
 * one coupon in those stores has it. A store that can't answer gives no ids,
 * and the codes move without them.
 *
 * Siren Cloud records the id as the store's own coupon event would
 * ({@see StoreIdentityService}): it adopts the identity the code landed in,
 * or joins the coupon of a wider identity that covers the store.
 */
class StoreCouponIds
{
    /** How many coupons one read takes. */
    public const PAGE = 100;

    /** The most reads one integration gets, so a huge store can't stall a migration page. */
    public const MAX_PAGES = 200;

    /** @var array<string, list<array{integration: string, platformId: string}>>|null */
    protected ?array $index = null;

    public function __construct(
        protected ExtensionRegistryService $extensions,
        protected StoreRecordKinds $kinds,
        protected StoreIdentityService $identities,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * The store's id for a code, and the integration it belongs to, or null
     * when no store or more than one has the code. An integration narrows
     * the search to that store.
     *
     * @return array{integration: string, platformId: string}|null
     */
    public function of(string $code, string $integration = ''): ?array
    {
        $code = mb_strtolower(trim($code));

        if ($code === '') {
            return null;
        }

        $found = array_values(array_filter(
            $this->index()[$code] ?? [],
            fn (array $coupon): bool => $integration === '' || $coupon['integration'] === $integration
        ));

        return count($found) === 1 ? $found[0] : null;
    }

    /**
     * Records a store's id for a code at one store. Answers false when this
     * install keeps no coupon records or the record failed, which is logged.
     */
    public function record(int $propertyId, string $integration, string $platformId, string $code): bool
    {
        $kind = $this->kinds->get(CouponRecordKind::KIND);

        if ($kind === null || trim($integration) === '' || trim($platformId) === '' || trim($code) === '') {
            return false;
        }

        try {
            $this->identities->record($kind, new StoreFact($propertyId, strtolower(trim($integration)), trim($platformId), ['code' => trim($code)]));
        } catch (\Throwable $e) {
            $this->logger->warning('Siren could not record the store\'s id for a moved coupon code.', [
                'integration' => $integration,
                'platformId' => $platformId,
                'reason' => $e->getMessage(),
            ]);

            return false;
        }

        return true;
    }

    /**
     * Every live store coupon by lowercase code, read once.
     *
     * @return array<string, list<array{integration: string, platformId: string}>>
     */
    protected function index(): array
    {
        if ($this->index !== null) {
            return $this->index;
        }

        $this->index = [];

        foreach ($this->extensions->getExtensions() as $extension) {
            if (!$extension instanceof HasCouponRecords || !$extension->getIsActive()) {
                continue;
            }

            try {
                $integration = $extension->getCouponIntegration();

                for ($page = 0, $offset = 0; $page < self::MAX_PAGES; $page++) {
                    $coupons = $extension->listCoupons($offset, self::PAGE);

                    foreach ($coupons as $coupon) {
                        $code = mb_strtolower(trim($coupon->code));

                        if ($code !== '' && !$coupon->deleted) {
                            $this->index[$code][] = ['integration' => $integration, 'platformId' => $coupon->platformId];
                        }
                    }

                    if (count($coupons) < self::PAGE) {
                        break;
                    }

                    $offset += count($coupons);
                }
            } catch (\Throwable $e) {
                $this->logger->warning('Siren could not read a store\'s coupons, so its codes move without the store\'s ids.', ['reason' => $e->getMessage()]);
            }
        }

        return $this->index;
    }
}
