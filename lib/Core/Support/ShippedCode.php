<?php

namespace Siren\Core\Support;

/**
 * Tells whether this build ships a class.
 *
 * Every WordPress edition is cut from the same code, and its build strips the
 * folders a lower edition must not ship (bin/build.php). Code that every
 * edition loads registers a paid edition's class through here, so the
 * registration drops away where the class was stripped instead of fataling
 * when the container goes to build it.
 *
 * Siren Cloud ships everything, so there every class counts.
 */
final class ShippedCode
{
    /**
     * Stands in for the build while a test reads an edition's composition.
     *
     * @var (callable(string): bool)|null
     */
    private static $assumption = null;

    public static function has(string $class): bool
    {
        if (self::$assumption !== null) {
            return (self::$assumption)($class);
        }

        return class_exists($class) || interface_exists($class);
    }

    /**
     * The given classes this build ships, in their order.
     *
     * @template T of string
     * @param array<int, T> $classes
     * @return array<int, T>
     */
    public static function only(array $classes): array
    {
        return array_values(array_filter($classes, [self::class, 'has']));
    }

    /**
     * Answers as a given edition's build would, until reset with null. For
     * tests that read what an edition composes without building it.
     *
     * @param (callable(string): bool)|null $ships
     */
    public static function assume(?callable $ships): void
    {
        self::$assumption = $ships;
    }

    /**
     * The assumption a test set with {@see assume()}, or null, so a helper
     * that sets its own can put the caller's back.
     *
     * @return (callable(string): bool)|null
     */
    public static function assumed(): ?callable
    {
        return self::$assumption;
    }
}
