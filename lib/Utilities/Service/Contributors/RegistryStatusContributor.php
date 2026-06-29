<?php

namespace Siren\Utilities\Service\Contributors;

use Siren\Utilities\Core\Interfaces\StatusContributor;

/**
 * Generic status contributor that surfaces a PHPNomad registry's contents
 * on the Status tab.
 *
 * Registry initialization follows the Siren 3-tier pattern: the raw
 * {@see \PHPNomad\Registry\Interfaces\CanGet} registry is just an array;
 * population happens lazily in a "service" tier that broadcasts a
 * `*RegistryInitiated` event on first access. Reading `getKeys()`
 * directly on a registry returns an empty list because the init event
 * never fires.
 *
 * To cover both concerns, this contributor is constructed with a closure
 * that returns `id => object` entries. Callers pass the appropriate
 * service method (e.g. `fn () => $service->getAll()`), which triggers
 * init on its way to returning data.
 *
 * Instances are registered per-registry against
 * {@see \Siren\Utilities\Core\Events\StatusReportRequested}.
 */
class RegistryStatusContributor implements StatusContributor
{
    /**
     * @var callable():array<string, object|null>
     */
    protected $listAll;

    /**
     * @var (callable(string $id, mixed $value): (string|null))|null
     */
    protected $labeler;

    /**
     * @var (callable(string $id, mixed $value): ('ok'|'warn'|'error'|'info'))|null
     */
    protected $statusResolver;

    /**
     * @param callable():array<string, object|null> $listAll Triggered when the
     *     contributor is asked for its rows. Should return `id => object`
     *     entries. Typically the relevant service's `getAll()` method.
     * @param (callable(string $id, mixed $value): (string|null))|null $labeler Optional
     *     callback returning a human-readable value string, or null to fall back.
     * @param string|null $emptyHint Message shown on the empty-registry row in place
     *     of the default "No entries registered.". Useful for registries that
     *     populate from external conditions (e.g. "No active e-commerce extension").
     * @param (callable(string $id, mixed $value): ('ok'|'warn'|'error'|'info'))|null $statusResolver
     *     Optional callback returning the row status. Default is 'ok'. Use 'info'
     *     to render a neutral row (e.g. A registered-but-inactive extension).
     */
    public function __construct(
        protected string $key,
        protected string $label,
        callable $listAll,
        ?callable $labeler = null,
        protected ?string $emptyHint = null,
        ?callable $statusResolver = null,
    ) {
        $this->listAll = $listAll;
        $this->labeler = $labeler;
        $this->statusResolver = $statusResolver;
    }

    public function getKey(): string
    {
        return 'registry-' . $this->key;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getRows(): array
    {
        try {
            $items = ($this->listAll)();
        } catch (\Exception $e) {
            return [[
                'label' => '(error)',
                'value' => 'Unable to list registry: ' . $e->getMessage(),
                'status' => 'error',
            ]];
        }

        if ($items === []) {
            return [[
                'label' => '(empty)',
                'value' => $this->emptyHint ?? 'No entries registered.',
                'status' => 'warn',
            ]];
        }

        $ids = array_keys($items);
        sort($ids);

        $rows = [];
        foreach ($ids as $id) {
            $value = $items[$id] ?? null;
            $rows[] = [
                'label' => (string) $id,
                'value' => $this->describeValue((string) $id, $value),
                'status' => $this->resolveStatus((string) $id, $value),
            ];
        }
        return $rows;
    }

    /**
     * @return 'ok'|'warn'|'error'|'info'
     */
    protected function resolveStatus(string $id, mixed $value): string
    {
        if ($this->statusResolver !== null) {
            return ($this->statusResolver)($id, $value);
        }
        return 'ok';
    }

    protected function describeValue(string $id, mixed $value): string
    {
        if ($this->labeler !== null) {
            $custom = ($this->labeler)($id, $value);
            if ($custom !== null) {
                return $custom;
            }
        }
        if (is_object($value)) {
            return get_class($value);
        }
        if (is_scalar($value)) {
            return (string) $value;
        }
        return gettype($value);
    }
}
