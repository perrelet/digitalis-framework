<?php

declare(strict_types=1);

namespace Lattice;

use Closure;
use ReflectionClass;

trait Autoloader {

    protected $path;
    protected $autoload_map          = [];
    protected $autoload_declarations = [];
    protected $autoloader_registered = false;
    protected $classmap              = null;

    private array $autoload_walks = [];
    private array $autoload_fired = [];

    public function autoload (string|array|null $path = null, bool $recursive = true, string $ext = 'php', ?array &$objs = [], mixed $instantiation = null) : ?array {

        if (is_null($path)) $path = $this->path;

        if (is_array($path))                  return $this->autoload_multiple($path, $objs);

        if ((($real = realpath($path)) === false) || !is_dir($real)) {

            Strict::report(static::class, "autoload() was given {$path}, which is not a directory, so nothing under it loaded.", "Correct the path (autoload() takes an absolute path; build it from \$this->path, the App file's directory, as \$this->path . 'dir'), check out the submodule it points into, or pass a file to load_class() instead.");
            return $objs;

        }

        $path = $real;

        $files = $this->collect_files($path, $recursive, $ext);

        $this->map_files($files, $this->classmap?->key($path, $recursive, $ext));
        $this->register_autoloader();

        return $this->walk_files($files, $instantiation, $objs);

    }

    private function walk_files (array $files, mixed $instantiation, ?array &$objs) : ?array {

        $this->autoload_walks[] = array_fill_keys($files, true);

        try {

            Strict::walk(function () use ($files, $instantiation, &$objs) {

                foreach ($files as $file) {

                    $obj = $this->load_class($file, $instantiation);
                    if (is_object($obj)) $objs[] = $obj;

                }

            });

        } finally {

            array_pop($this->autoload_walks);

        }

        return $objs;

    }

    public function use_classmap (string $file) : static {

        $this->classmap = new Classmap($file);

        return $this;

    }

    protected function map_files (array $files, ?string $key = null) : void {

        if ($key && ($cached = $this->classmap->read($key, $files))) {

            foreach ($cached as $file => $names) $this->remember_declarations($file, $names);
            return;

        }

        foreach ($files as $file) {

            if (isset($this->autoload_declarations[$file])) continue;

            $this->remember_declarations($file, $this->extract_declarations($file));

        }

        if ($key) $this->classmap->record($key, array_intersect_key($this->autoload_declarations, array_flip($files)));

    }

    protected function remember_declarations (string $file, array $names) : void {

        $this->autoload_declarations[$file] = $names;

        foreach ($names as $name) $this->autoload_map[$name] = $file;

    }

    // Prepended: answers before every other autoloader on the site.
    protected function register_autoloader () : void {

        if ($this->autoloader_registered) return;

        $this->autoloader_registered = true;

        spl_autoload_register(function ($name) {

            if (!$path = $this->autoload_map[$name] ?? null) return;

            include_once $path;

            if ($this->is_walk_pending($path)) return; // a running walk fires it when it reaches the file, keeping walk order

            $class_name = $this->autoload_declarations[$path][0] ?? '';
            if ($class_name && class_exists($class_name, false)) $this->fire_lifecycle($path, $class_name);

        }, true, true);

    }

    private function is_walk_pending (string $path) : bool {

        foreach ($this->autoload_walks as $walk) if (isset($walk[$path])) return true;

        return false;

    }

    private function fire_lifecycle (string $path, string $class_name) : void {

        if (isset($this->autoload_fired[$path])) return;

        $this->autoload_fired[$path] = true;

        try {

            if (method_exists($class_name, 'hello'))       $class_name::hello();
            if (method_exists($class_name, 'static_init')) $class_name::static_init();

            Replacements::record($class_name);

            Strict::audit($class_name); // After static_init, so audits can see what it registered.

        } catch (\Throwable $e) {

            unset($this->autoload_fired[$path]); // a lifecycle that threw fires again on the next reach
            throw $e;

        }

    }

    protected function collect_files (string $path, bool $recursive = true, string $ext = 'php', int $depth = 0) : array {

        $files = [];

        if ($depth && basename($path)[0] == '_') return $files;

        foreach (glob($path . '/*.' . $ext) as $file) $files[] = $file;

        if ($recursive) foreach (glob($path . '/*', GLOB_ONLYDIR) as $dir) {

            if ((basename($dir)[0] == '~') && !$this->plugin_is_active(substr(basename($dir), 1))) continue;

            $files = array_merge($files, $this->collect_files($dir, $recursive, $ext, $depth + 1));

        }

        return $files;

    }

    protected function plugin_is_active (string $plugin_dir) : bool {

        return Plugins::is_active($plugin_dir);

    }

    public function autoload_multiple (array $autoloads, ?array &$objs = []) : array {

        $objs ??= [];

        foreach ($autoloads as $directory => $instantiation) {

            $this->autoload($this->path . $directory, true, 'php', $objs, $instantiation);

        }

        return $objs;

    }

    public function load_class (string $path, mixed $instantiation = null) : mixed {

        if (!is_file($path)) {

            Strict::report(static::class, "load_class() was given {$path}, which is not a file.", 'Pass the absolute path of an existing file, or load a library feature with load_feature().');
            return false;

        }

        $this->map_files([$path]);

        include_once $path;

        if (!$class_name = $this->autoload_declarations[$path][0] ?? '') return false;

        // Never asks the autoloaders: load_class() must not adopt a class another loader supplies.
        if (!class_exists($class_name, false)) {

            if (!interface_exists($class_name, false) && !trait_exists($class_name, false)) {
                Strict::report(static::class, "{$path} declares {$class_name}, but including it declared nothing: a condition or a return at file scope stopped it.", 'Declare the class unconditionally and gate its work in instance_condition(), a ~plugin/ directory or a _dir/ the App loads where the condition holds.');
            }

            return false;

        }

        $this->fire_lifecycle($path, $class_name);

        if (is_null($instantiation)) $instantiation = $this->resolve_auto_instantiation($class_name, $path);

        return $this->instantiate_class($class_name, $instantiation);

    }

    protected function resolve_auto_instantiation (string $class_name, string $path = '') : mixed {

        $instantiation = false;
        if (method_exists($class_name, 'get_auto_instantiation')) $instantiation = $class_name::get_auto_instantiation();

        $reflection = new ReflectionClass($class_name);
        if ($reflection->isAbstract())                                $instantiation = false;
        if ($path && strpos(basename($path), '.abstract.') !== false) $instantiation = false;

        $instantiation = Hook::filter('lattice.instantiate', $instantiation, $class_name, $path);
        $instantiation = Hook::filter(['lattice', 'instantiate', $class_name], $instantiation, $path);

        return $instantiation;

    }

    protected function instantiate_class (string $class_name, mixed $instantiation) : mixed {

        if ($instantiation === false) {

            return $class_name;

        } elseif ($instantiation === true) {

            return new $class_name();

        } elseif (!is_scalar($instantiation)) {

            $call = [$class_name, 'declare'];
            if (is_callable($call)) return call_user_func($call, $instantiation);

        } else {

            $call = [$class_name, $instantiation];
            if (is_callable($call)) return call_user_func($call);

        }

        $answer = is_array($instantiation) ? 'an array' : (is_object($instantiation) ? get_class($instantiation) : var_export($instantiation, true));

        Strict::report($class_name, "get_auto_instantiation() or the lattice.instantiate filter answered {$answer}, which {$class_name} cannot call, so nothing was built.", "Answer 'get_instance', false, true (an inert new) or an array of config for declare().");

        return false;

    }

    protected function extract_class_name (string $file) : string {

        return $this->extract_declarations($file)[0] ?? '';

    }

    // Reads the whole file: a second declaration can sit anywhere, e.g. Debug_Options at line 406 of debug.view.php.
    protected function extract_declarations (string $file) : array {

        $tokens    = token_get_all(file_get_contents($file) ?: '');
        $count     = count($tokens);
        $namespace = '';
        $names     = [];
        $keywords  = [T_CLASS, T_TRAIT, T_INTERFACE];

        if (defined('T_ENUM')) $keywords[] = T_ENUM;

        for ($i = 0; $i < $count; $i++) {

            if (!is_array($tokens[$i])) continue;

            if ($tokens[$i][0] === T_NAMESPACE) {

                $namespace = '';

                for ($j = $i + 1; $j < $count; $j++) {

                    if (is_array($tokens[$j]) && in_array($tokens[$j][0], [T_STRING, T_NAME_QUALIFIED])) $namespace = $tokens[$j][1];
                    if ($tokens[$j] === ';' || $tokens[$j] === '{') break;

                }

                continue;

            }

            if (!in_array($tokens[$i][0], $keywords))                 continue;
            if ($this->is_anonymous_or_constant_class($tokens, $i))    continue;
            if (!$name = $this->declared_name($tokens, $i))            continue;

            $names[] = $namespace ? "{$namespace}\\{$name}" : $name;

        }

        return $names;

    }

    protected function is_anonymous_or_constant_class (array $tokens, int $i) : bool {

        $previous = $this->adjacent_token($tokens, $i, -1);

        return $previous && in_array($previous[0], [T_NEW, T_DOUBLE_COLON]);

    }

    protected function declared_name (array $tokens, int $i) : ?string {

        $next = $this->adjacent_token($tokens, $i, 1);

        return ($next && $next[0] === T_STRING) ? $next[1] : null;

    }

    protected function adjacent_token (array $tokens, int $i, int $direction) : ?array {

        $count = count($tokens);

        for ($j = $i + $direction; $j >= 0 && $j < $count; $j += $direction) {

            if (!is_array($tokens[$j])) return null;
            if (!in_array($tokens[$j][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])) return $tokens[$j];

        }

        return null;

    }

}
