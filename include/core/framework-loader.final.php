<?php

declare(strict_types=1);

namespace Lattice;

use ReflectionClass;
use ReflectionMethod;

final class Framework_Loader {

    use Autoloader;

    // File-scope code no autoloader can run: the fixture's file-scope scan keeps this list honest.
    private const AT_INCLUDE = [
        'functions.php',
        'services/task-handler.singleton.php',
    ];

    // Effects at include that something reads before naming the class: the strict check below keeps this list honest.
    private const LIFECYCLE = [
        'integrations/acf/acf-field-provider.final.php',
        'integrations/acf/acf-row.model.php',
        'models/attachment.post.php',
        'models/comment.model.php',
        'models/nav-menu-item.post.php',
        'models/nav-menu.term.php',
        'models/options.model.php',
        'models/page.post.php',
        'models/post.model.php',
        'models/revision.post.php',
        'models/term.model.php',
        'models/user.model.php',
    ];

    private static bool $loaded = false;

    public function load () : void {

        if (self::$loaded) return;

        self::$loaded = true;

        $path  = realpath(LATTICE_PATH . 'include');
        $files = $this->collect_files($path);

        if (!Strict::enabled() && ($cached = $this->classmap?->read($this->classmap->key($path, true, 'php'), $files))) {

            foreach ($cached as $file => $names) $this->remember_declarations($file, $names);

            $this->register_autoloader();

            $eager = array_flip([...self::AT_INCLUDE, ...self::LIFECYCLE]);
            $objs  = [];

            // Kept in walk order: it is the order of Model::$class_map, and a non-strict tie goes to the last registered.
            $this->walk_files(array_values(array_filter($files, fn ($file) => isset($eager[$this->relative_to($path, $file)]))), false, $objs);

            return;

        }

        $this->autoload($path, true, 'php', instantiation: false);

        if (Strict::enabled()) Strict::walk(fn () => $this->audit_eager_list($path, $files));

    }

    private function audit_eager_list (string $path, array $files) : void {

        foreach ([...self::AT_INCLUDE, ...self::LIFECYCLE] as $relative) {

            if (!is_file("{$path}/{$relative}")) Strict::violation(self::class, "lists {$relative}, which no longer exists.", 'Remove it from the list.');

        }

        foreach ($files as $file) {

            $relative = $this->relative_to($path, $file);
            $class    = $this->autoload_declarations[$file][0] ?? null;
            $eager    = !$class || $this->has_effect_at_include($class, $file);

            if ($eager && !in_array($relative, [...self::AT_INCLUDE, ...self::LIFECYCLE], true)) {
                Strict::violation($class ?? self::class, "is not loaded at boot in production, but {$relative} " . ($class ? 'has a lifecycle effect at include.' : 'declares nothing.'), 'Add it to Framework_Loader::LIFECYCLE.');
            }

            if (!$eager && in_array($relative, self::LIFECYCLE, true)) {
                Strict::violation($class, "is loaded at boot in production, but {$relative} no longer has a lifecycle effect at include.", 'Remove it from Framework_Loader::LIFECYCLE.');
            }

        }

    }

    // A declared $replaces counts whatever the class; otherwise concrete as the autoloader reads it: an `.abstract.` file name counts as abstract (Model's static_init() registers nothing for Model itself).
    private function has_effect_at_include (string $class, string $file) : bool {

        if (!class_exists($class, false))                    return false;
        if (Replacements::declares($class))                  return true;
        if ((new ReflectionClass($class))->isAbstract())     return false;
        if (str_contains(basename($file), '.abstract.'))     return false;
        if (method_exists($class, 'hello'))                  return true;
        if (!method_exists($class, 'static_init'))           return false;

        return !in_array((new ReflectionMethod($class, 'static_init'))->getDeclaringClass()->name, [Creational::class, View::class], true);

    }

    private function relative_to (string $path, string $file) : string {

        return substr($file, strlen($path) + 1);

    }

}
