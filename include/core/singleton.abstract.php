<?php

declare(strict_types=1);

namespace Lattice;

use Exception;

abstract class Singleton extends Creational {

    use Auto_Instantiate, Is_Registrant;

    const INSTANCE_KIND = 'registrant';

    // A family base (Post_Type, Taxonomy, ...) sets its own, so its members are audited for the names they claim.
    protected static $cache_group = self::class;

    public function __construct () {}
    public function __clone() : void        { throw new Exception("One for all and all for one."); }
    public function __wakeup() : void       { throw new Exception("You may not dream me into existence."); }

    public static function get_instance () : ?static {

        $class_name = Call::get_class_name(static::class);

        if ($class_name != static::class) return $class_name::get_instance();
        if (($held = Registry::get(self::INSTANCE_KIND, static::$cache_group, $class_name)) instanceof static) return $held;
        if (!$class_name::may_build())    return null;

        $instance = new $class_name();

        self::audit_slug($instance);

        Registry::set(self::INSTANCE_KIND, static::$cache_group, $class_name, $instance);
        static::construct_instance($instance);
        Batch::defer($instance, fn () => $instance->switch_on());

        return $instance;

    }

    // Two members of a family claiming one WordPress name: the later registration wins in WordPress.
    private static function audit_slug (self $instance) : void {

        $slug = fn (object $o) => property_exists($o, 'slug') ? (new \ReflectionProperty($o, 'slug'))->getValue($o) : null;

        if (is_null($claimed = $slug($instance))) return;

        foreach (Registry::get_group(self::INSTANCE_KIND, static::$cache_group) as $other) if ($slug($other) === $claimed) Strict::report($instance::class, "claims '{$claimed}', which " . $other::class . ' already registers', 'give one of them its own slug, or opt the other out');

    }

    public function run () : void {}

    // Strict

    // 0.x switched a singleton on through init(); 1.0 never calls it, so an init() left over from 0.x or written from habit drops its hooks silently.
    public static function strict_audit (string $class) : void {

        static $reported = [];

        if (!method_exists($class, 'init') || ($method = new \ReflectionMethod($class, 'init'))->isStatic() || $method->isPrivate()) return;

        $culprit = $method->getDeclaringClass();

        if (isset($reported[$culprit->name])) return;
        $reported[$culprit->name] = true;

        // A trait's init() is declared, for reflection, by the class using it.
        $from = $method->getFileName() === $culprit->getFileName() ? '' : ' from ' . basename((string) $method->getFileName());

        Strict::violation($culprit->name, "declares init(){$from}, which a singleton never calls in 1.0, so its work never runs.", 'Rename it public run() (or move its body into run() where the class has one), and parent::init() to parent::run(): a singleton switches on through get_hooks(), then run().');

    }

}