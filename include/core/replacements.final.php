<?php

declare(strict_types=1);

namespace Lattice;

use ReflectionClass;
use ReflectionProperty;

final class Replacements {

    private static array $replacements = [];
    private static array $recorded     = [];
    private static array $examined     = [];

    // An inherited $replaces is no declaration: a grandchild of a replacement replaces nothing unless it declares its own.
    public static function declares (string $class) : bool {

        if (!property_exists($class, 'replaces')) return false;

        $property = new ReflectionProperty($class, 'replaces');

        return $property->isStatic() && ($property->getDeclaringClass()->name === $class) && $property->isInitialized() && ($property->getValue() === true);

    }

    public static function record (string $class) : void {

        if (!self::declares($class) || isset(self::$recorded[self::key($class)])) return;

        self::$examined[self::key($class)] = true;

        $reflection = new ReflectionClass($class);

        if (!$parent = $reflection->getParentClass()) {

            Strict::report($class, 'declares $replaces but has no parent to replace, so it replaces nothing.', 'Remove $replaces, or extend the class it answers for.');
            return;

        }

        if ($parent->isInstantiable() && !$reflection->isInstantiable()) {

            Strict::report($class, "declares \$replaces but cannot be built where its parent {$parent->name} can, so it replaces nothing.", 'Make it concrete with a public constructor, or remove $replaces.');
            return;

        }

        $slot = self::key($parent->name);
        $held = self::$replacements[$slot] ?? null;

        if ($held) {

            Strict::report($parent->name, "is replaced by both {$held} and {$class}; outside strict the last recorded, {$class}, answers.", 'Keep $replaces on one of them.');
            if (Strict::enabled()) return;

        }

        self::$replacements[$slot]         = $class;
        self::$recorded[self::key($class)] = true;

    }

    public static function resolve (string $class) : string {

        while ($replacement = self::$replacements[self::key($class)] ?? null) $class = $replacement;

        return $class;

    }

    // Under strict at wp_loaded: a declaration no lifecycle reached (a bare require, a _dir/ file, another autoloader, a second class in its file); a class outside Lattice's families may mean something else by $replaces.
    public static function audit () : void {

        if (!Strict::enabled()) return;

        Strict::walk(function () {

            foreach (get_declared_classes() as $class) {

                if (isset(self::$examined[self::key($class)]) || !self::declares($class) || !self::extends_lattice($class)) continue;

                Strict::violation($class, 'declares $replaces but was never recorded, so it replaces nothing.', 'Let an autoloader walk reach its file as the first class the file declares.');

            }

        });

    }

    private static function extends_lattice (string $class) : bool {

        foreach (class_parents($class) as $parent) if (str_starts_with($parent, __NAMESPACE__ . '\\')) return true;

        return false;

    }

    private static function key (string $class) : string {

        return strtolower(ltrim($class, '\\'));

    }

}
