<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Facade\Abstracts;

use Siren\Vendor\PHPNomad\Di\Exceptions\DiException;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;

/**
 * @template TAbstraction of object
 */
abstract class Facade implements CanSetContainer
{
    use HasSettableContainer;

    /**
     * @return class-string<TAbstraction>
     */
    abstract protected function abstractInstance(): string;

    /**
     * @return TAbstraction
     */
    protected function getContainedInstance()
    {
        return $this->getContainerInstance($this->abstractInstance());
    }

    protected function getContainerInstance(string $instance)
    {
        try {
            $result = $this->container->get($instance);
        } catch (DiException $e) {
            // Try to log something, if the container happens to have it.
            $this->container->get(LoggerStrategy::class)->critical(
                $e->getMessage(),
                ['container' => $this->container, 'abstract' => $this->abstractInstance()]
            );
            throw $e;
        }

        return $result;
    }
}