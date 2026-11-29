<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Loader\Traits;

use Siren\Vendor\PHPNomad\Console\Interfaces\ConsoleStrategy;
use Siren\Vendor\PHPNomad\Console\Interfaces\HasCommands;
use Siren\Vendor\PHPNomad\Di\Exceptions\DiException;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Interfaces\HasBindings;
use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasEventBindings;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Facade\Interfaces\HasFacades;
use Siren\Vendor\PHPNomad\Events\Interfaces\ActionBindingStrategy;
use Siren\Vendor\PHPNomad\Loader\Exceptions\LoaderException;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasLoadCondition;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Vendor\PHPNomad\Mutator\Interfaces\HasMutations;
use Siren\Vendor\PHPNomad\Mutator\Interfaces\MutationStrategy;
use Siren\Vendor\PHPNomad\GraphQL\Interfaces\GraphQLStrategy;
use Siren\Vendor\PHPNomad\GraphQL\Interfaces\HasTypeDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Vendor\PHPNomad\Rest\Interfaces\RestStrategy;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\HasTaskHandlers;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\TaskStrategy;
use Siren\Vendor\PHPNomad\Update\Events\UpgradeRoutinesRequested;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;

trait CanLoadInitializers
{
    protected InstanceProvider $container;

    /**
     * @var array[HasClassDefinitions|Loadable|HasLoadCondition|HasFacades|HasListeners|HasMutations|HasEventBindings|HasTaskHandlers]
     */
    protected array $initializers = [];

    /**
     * @return void
     * @throws LoaderException
     */
    protected function loadInitializers()
    {
        foreach ($this->initializers as $initializer) {
            $this->loadInitializer($initializer);
        }
    }

    protected function loadInitializer($initializer): void
    {
        try {
            if ($initializer instanceof CanSetContainer) {
                $initializer->setContainer($this->container);
            }

            if ($initializer instanceof HasLoadCondition && !$initializer->shouldLoad()) {
                return;
            }

            if ($initializer instanceof HasClassDefinitions && $this->container instanceof HasBindings) {
                foreach ($initializer->getClassDefinitions() as $concrete => $abstracts) {
                    $this->container->bind($concrete, ...Arr::wrap($abstracts));
                }
            }

            if ($initializer instanceof HasMutations) {
                foreach ($initializer->getMutations() as $mutation => $actions) {
                    $strategy = $this->container->get(MutationStrategy::class);
                    foreach ($actions as $action) {
                        $strategy->attach(fn() => $this->container->get($mutation), $action);
                    }
                }
            }

            if ($initializer instanceof HasEventBindings) {
                foreach ($initializer->getEventBindings() as $binding => $actions) {
                    $strategy = $this->container->get(ActionBindingStrategy::class);
                    foreach (Arr::wrap($actions) as $action) {
                        if (is_array($action)) {
                            $strategy->bindAction($binding, $action['action'], $action['transformer']);
                        } else {
                            $strategy->bindAction($binding, $action);
                        }
                    }
                }
            }

            if ($initializer instanceof HasListeners) {
                $events = $this->container->get(EventStrategy::class);

                foreach ($initializer->getListeners() as $event => $handlers) {
                    foreach (Arr::wrap($handlers) as $handler) {
                        $events->attach(
                            $event,
                            fn(Event $event) => $this->container->get($handler)->handle($event)
                        );
                    }
                }
            }

            if ($initializer instanceof HasTaskHandlers) {
                $strategy = $this->container->get(TaskStrategy::class);

                foreach ($initializer->getTaskHandlers() as $taskClass => $handlers) {
                    foreach (Arr::wrap($handlers) as $handlerClass) {
                        $strategy->attach($taskClass, fn(Task $task) =>
                            $this->container->get($handlerClass)->handle($task)
                        );
                    }
                }
            }

            if ($initializer instanceof HasUpdates) {
                $events = $this->container->get(EventStrategy::class);

                $events->attach(
                    UpgradeRoutinesRequested::class,
                    fn(UpgradeRoutinesRequested $event) => $event->maybeRegisterRoutines(...$initializer->getRoutines())
                );
            }

            if ($initializer instanceof HasTypeDefinitions) {
                $strategy = $this->container->get(GraphQLStrategy::class);
                foreach ($initializer->getTypeDefinitions() as $typeDefinition) {
                    $strategy->registerTypeDefinition(fn() => $this->container->get($typeDefinition));
                }
            }

            if ($initializer instanceof HasControllers) {
                $strategy = $this->container->get(RestStrategy::class);
                foreach ($initializer->getControllers() as $controller) {
                    $strategy->registerRoute(fn() => $this->container->get($controller));
                }
            }

            if ($initializer instanceof HasCommands) {
                $strategy = $this->container->get(ConsoleStrategy::class);
                foreach ($initializer->getCommands() as $command) {
                    $strategy->registerCommand(fn() => $this->container->get($command));
                }
            }

            if ($initializer instanceof HasFacades) {
                foreach ($initializer->getFacades() as $facade) {
                    $facade->setContainer($this->container);
                }
            }

            if ($initializer instanceof Loadable) {
                $initializer->load();
            }
        } catch (DiException $e) {
            throw new LoaderException(\esc_html('Failed to load ' . get_class($initializer)), 500, $e);
        }
    }
}
