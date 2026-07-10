<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 10-July-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Di\Container;

use Siren\Vendor\PHPNomad\Di\Exceptions\DiException;
use Siren\Vendor\PHPNomad\Di\Interfaces\HasBindings;
use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use ReflectionClass;
use ReflectionException;
use ReflectionNamedType;
use Throwable;

class Container implements InstanceProvider, HasBindings
{
    /**
     * @var array<string, string>
     */
    private array $bindings = [];

    /**
     * @var array<null|object>
     */
    private array $instances = [];

    /**
     * Associate an abstract class or interface with a concrete class.
     *
     * @param class-string $concrete
     * @param class-string $abstract
     * @param class-string ...$abstracts Additional abstract classes to bind to this instance.
     * @return static
     */
    public function bind(string $concrete, string $abstract, string ...$abstracts): static
    {
        $instance = null;
        /** @var array<string, class-string> $abstracts */
        $abstracts = Arr::merge([$abstract], $abstracts);

        foreach ($abstracts as $abstractClass) {
            $this->bindings[$abstractClass] = $concrete;

            // This ensures all bound abstracts will return the same instance
            $this->instances[$abstractClass] = &$instance;
        }

        return $this;
    }

    /**
     * Binds an instance using a factory.
     *
     * @param string $abstract
     * @param callable $factory
     * @return static
     */
    public function bindFactory(string $abstract, callable $factory): static
    {
        $this->bindings[$abstract] = $factory;

        return $this;
    }

    /**
     * Get an instance of the class, with dependencies autowired
     *
     * @template T of object
     * @param class-string<T> $abstract
     * @return T
     * @throws DiException
     */
    public function get(string $abstract): object
    {
        try {
            /** @var T $result */
            $result = Arr::get($this->instances, $abstract);

            if(is_null($result)){
                $result = $this->instantiate($abstract);
            }

            return $result;
        } catch (ReflectionException $e) {
            throw new DiException('Failed to get instance from the provided abstract.', 0, $e);
        }
    }

    /**
     * Create instance of the class, with dependencies autowired
     *
     * @template T of object
     * @param class-string<T> $abstract
     * @return T
     * @throws DiException
     */
    protected function instantiate(string $abstract)
    {
        $concrete = $this->bindings[$abstract] ?? $abstract;

        //TODO: OPTIMIZE THIS BY MAKING IT POSSIBLE TO CACHE THE INSTANCES BETWEEN REQUESTS.
        try {
            if(is_callable($concrete)){
                $object = $concrete();
            }else {
                $object = $this->resolve($concrete);
            }

            if (!$object instanceof $abstract) {
                throw new DiException(\esc_html('The provided instance for ' . $abstract . ' Is not an instance of the abstraction'), 0);
            }
        } catch (ReflectionException $e) {
            throw new DiException(\esc_html('Could not instantiate the provided class ' . $concrete . ' Using ' . $abstract), 0, $e);
        }

        $this->instances[$abstract] = $object;

        return $object;
    }

    /**
     * Resolves the instance, instantiating constructor arguments.
     * @template T of object
     * @param class-string<T> $concrete
     * @return T
     * @throws DiException
     * @throws ReflectionException
     */
    protected function resolve(string $concrete)
    {
        $reflectionClass = new ReflectionClass($concrete);

        if($reflectionClass->isInterface()){
            throw new DiException(\esc_html('Failed creating instance from interface ' . $concrete . '. Usually this happens when you either forget to bind the instance to a concrete, or the container has not yet bound the concrete instance when this was requested.'));
        }

        $constructor = $reflectionClass->getConstructor();
        if (!$constructor) {
            try {
                return new $concrete();
            } catch (Throwable $e) {
                throw new DiException(\esc_html('Failed creating instance ' . $concrete . ':' . $e->getMessage()), 0, $e);
            }
        }

        $constructorParams = $constructor->getParameters();

        $dependencies = [];
        foreach ($constructorParams as $param) {
            $paramType = $param->getType();
            if (!$paramType->isBuiltin() && $paramType instanceof ReflectionNamedType) {
                $dependencies[] = $this->get($paramType->getName());
            } else {
                $dependencies[] = $param;
            }
        }

        return $reflectionClass->newInstanceArgs($dependencies);
    }
}
