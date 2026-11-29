<?php

namespace Siren\RuleTriggers\Service\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\RuleTriggers\Core\Events\RuleTriggerRegistryInitiated;
use Siren\RuleTriggers\Core\Interfaces\HasOppositeTrigger;
use Siren\RuleTriggers\Core\Interfaces\RuleTrigger;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerStorageService;
use Siren\RuleTriggers\Core\Enums\CoreRuleTriggerIds;
use Siren\RuleTriggers\Core\Registries\RuleTriggerRegistry;
use Siren\Utilities\Core\Traits\FillsPieceRegistryOnce;

/**
 * The rule triggers, filled the first time anything reads them, by every
 * handler of {@see RuleTriggerRegistryInitiated}, through the shared fill
 * guard ({@see \Siren\Utilities\Core\Traits\FillsPieceRegistryOnce}). Its core
 * ids are {@see \Siren\RuleTriggers\Core\Enums\CoreRuleTriggerIds::getValues()}.
 *
 * **Opposite pairs (N665).** Once every handler has returned and before the
 * registry is kept, the fill checks each trigger that implements
 * {@see \Siren\RuleTriggers\Core\Interfaces\HasOppositeTrigger}: its
 * opposite must be registered, must implement the marker, must not be the
 * trigger itself, and must name it back. A trigger that fails throws
 * `LogicException`, in registration order, with one of these messages:
 * - "Rule trigger {a} names itself as its opposite."
 * - "Rule trigger {a} names {b} as its opposite, but {b} isn't registered."
 * - "Rule trigger {a} names {b} as its opposite, but {b} doesn't name an opposite."
 * - "Rule trigger {a} names {b} as its opposite, but {b} names {c}."
 * The registry is then not kept, so the next read fills again
 * and throws again, and the bound `RuleTriggerBootPolicy` decides what boot
 * does, as for any handler that throws.
 */
class RuleTriggerRegistryService implements RuleTriggerStorageService
{
    use FillsPieceRegistryOnce;

    protected RuleTriggerRegistry $registry;

    public function __construct(protected EventStrategy $events, protected LoggerStrategy $logger)
    {
        $this->registry = new RuleTriggerRegistry();
    }

    public function get(string $id): ?RuleTrigger
    {
        return $this->filled()->get($id);
    }

    public function getAll(): array
    {
        return $this->filled()->all();
    }

    public function listeningTo(string $eventClass): array
    {
        $matching = [];

        foreach ($this->filled()->all() as $trigger) {
            if (in_array($eventClass, $trigger->getTriggeringEvents(), true)) {
                $matching[] = $trigger;
            }
        }

        return $matching;
    }

    public function argExtensionsFor(string $triggerId): array
    {
        return $this->filled()->argExtensionsFor($triggerId);
    }

    public function eventClasses(): array
    {
        $classes = [];

        foreach ($this->filled()->all() as $trigger) {
            foreach ($trigger->getTriggeringEvents() as $eventClass) {
                $classes[$eventClass] = true;
            }
        }

        return array_keys($classes);
    }

    protected function filled(): RuleTriggerRegistry
    {
        $this->fillOnce();

        return $this->registry;
    }

    protected function fill(): void
    {
        $registry = new RuleTriggerRegistry();
        $this->events->broadcast(new RuleTriggerRegistryInitiated($registry));
        $this->checkOppositePairs($registry);
        $this->registry = $registry;
    }

    /**
     * Refuses a registry where an opposite pair is broken, in registration
     * order, with the four messages the class docblock lists. Nothing is
     * kept when this throws, since the caller keeps the registry after it.
     *
     * @throws \LogicException
     */
    protected function checkOppositePairs(RuleTriggerRegistry $registry): void
    {
        foreach ($registry->all() as $trigger) {
            if (!$trigger instanceof HasOppositeTrigger) {
                continue;
            }

            $a = $trigger::getId();
            $b = $trigger->getOppositeTriggerId();

            if ($b === $a) {
                throw new \LogicException(\esc_html("Rule trigger {$a} names itself as its opposite."));
            }

            $opposite = $registry->get($b);

            if ($opposite === null) {
                throw new \LogicException(\esc_html("Rule trigger {$a} names {$b} as its opposite, but {$b} isn't registered."));
            }

            if (!$opposite instanceof HasOppositeTrigger) {
                throw new \LogicException(\esc_html("Rule trigger {$a} names {$b} as its opposite, but {$b} doesn't name an opposite."));
            }

            $c = $opposite->getOppositeTriggerId();

            if ($c !== $a) {
                throw new \LogicException(\esc_html("Rule trigger {$a} names {$b} as its opposite, but {$b} names {$c}."));
            }
        }
    }

    protected function registryName(): string
    {
        return 'rule trigger';
    }

    protected function coreIds(): array
    {
        return CoreRuleTriggerIds::getValues();
    }

    protected function registeredIds(): array
    {
        return $this->registry->registered();
    }
}
