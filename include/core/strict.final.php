<?php

declare(strict_types=1);

namespace Lattice;

use ReflectionClass;
use ReflectionMethod;

final class Strict {

    private static array $frames = [];
    private static ?\WeakMap $lists = null;
    private static array $walked = [];
    private static array $logged = [];

    public static function enabled () : bool {

        if (defined('LATTICE_STRICT')) return (bool) LATTICE_STRICT;

        return defined('WP_DEBUG') && WP_DEBUG;

    }

    public static function fail (string $class, string $problem, string $fix) : void {

        if (!self::enabled()) return;

        throw new Strict_Violation(self::message($class, $problem, $fix));

    }

    // The production counterpart of fail(): one error_log line per class and problem per request beside the fallback, so a tag rendered fifty times logs once; under strict the violation is the diagnosis.
    public static function log_once (string $class, string $problem) : void {

        if (self::enabled() || isset(self::$logged["{$class}: {$problem}"])) return;

        self::$logged["{$class}: {$problem}"] = true;
        error_log("Lattice: {$class}: {$problem}");

    }

    // Audits accumulate across a walk so one boot lists everything; outside a walk they surface at once.
    public static function violation (string $class, string $problem, string $fix) : void {

        if (!self::enabled()) return;

        $message = self::message($class, $problem, $fix);

        if (!self::$frames) self::flush([$message]);

        self::$frames[array_key_last(self::$frames)][] = $message;

    }

    public static function fail_or_log (string $class, string $problem, string $fix) : void {

        self::fail($class, $problem, $fix);
        self::log_once($class, $problem);

    }

    public static function report (string $class, string $problem, string $fix) : void {

        self::violation($class, $problem, $fix);
        self::log_once($class, $problem);

    }

    public static function audit (string $class) : void {

        if (!self::enabled()) return;

        self::$walked[$class] = true;

        foreach (array_reverse(class_parents($class)) as $ancestor) {

            if (!method_exists($ancestor, 'strict_audit'))                                            continue;
            if ((new ReflectionMethod($ancestor, 'strict_audit'))->getDeclaringClass()->name !== $ancestor) continue;

            $ancestor::strict_audit($class);

        }

    }

    // For a __call fall-through: reproduces PHP's own text for an undefined, protected or private method so the magic hides nothing.
    public static function undefined_method (object $object, string $name) : void {

        if (method_exists($object, $name)) {

            $method = new ReflectionMethod($object, $name);
            $scope  = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 3)[2]['class'] ?? null;

            throw new \Error('Call to ' . ($method->isPrivate() ? 'private' : 'protected') . " method {$method->class}::{$name}() from " . ($scope ? "scope {$scope}" : 'global scope'));

        }

        throw new \Error('Call to undefined method ' . get_class($object) . "::{$name}()");

    }

    public static function was_walked (string $class) : bool {

        return isset(self::$walked[$class]);

    }

    public static function walk (callable $walk) : mixed {

        $depth = count(self::$frames); // frames above it on any exit are this walk's, a begin_walk() its callable left open included
        self::begin_walk();

        try {

            $result = $walk();

        } catch (Strict_Violation $violation) {

            $queued = array_merge(...array_splice(self::$frames, $depth));

            if (!$queued) throw $violation;

            self::raise([...$queued, ...(self::$lists[$violation] ?? [$violation->getMessage()])], $violation);

        } catch (\Throwable $error) {

            array_splice(self::$frames, $depth);
            throw $error;

        }

        $found = array_merge(...array_splice(self::$frames, $depth));

        if (self::$frames) array_push(self::$frames[array_key_last(self::$frames)], ...$found);
        else               self::flush($found);

        return $result;

    }

    public static function begin_walk () : void {

        self::$frames[] = [];

    }

    // A completed inner walk hands its findings to the walk around it, so only the outermost lists them; an aborted walk's are dropped: what stopped it is the finding.
    public static function end_walk (bool $completed) : void {

        if (!self::$frames) return;

        $frame = array_pop(self::$frames);

        if (!$completed) return;

        if (self::$frames) array_push(self::$frames[array_key_last(self::$frames)], ...$frame);
        else               self::flush($frame);

    }

    private static function flush (array $list) : void {

        if ($list) self::raise($list);

    }

    private static function raise (array $list, ?\Throwable $previous = null) : never {

        $violation = new Strict_Violation(count($list) . " strict violation(s):\n  " . implode("\n  ", $list), 0, $previous);

        self::$lists ??= new \WeakMap();
        self::$lists[$violation] = $list;

        throw $violation;

    }


    private static function message (string $class, string $problem, string $fix) : string {

        $file = class_exists($class, false) ? (new ReflectionClass($class))->getFileName() : '';
        $at   = $file ? ' (' . basename(dirname($file)) . '/' . basename($file) . ')' : '';

        return "{$class}{$at}: {$problem} {$fix}";

    }

}
