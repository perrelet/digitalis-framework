<?php

declare(strict_types=1);

namespace Lattice;

abstract class View implements \ArrayAccess {

    use Dependency_Injection, Inherits_Props;

    protected static $defaults      = [];      // Default params. Inherited by all derivative classes. 
    protected static $required      = [];      // Param keys that are required.
    protected static $merge         = [];      // Param keys to be merged (rather than overridden) in derivative classes.
    protected static $injections    = [];      // Param key => model class: the param resolves through its get_instance().
    protected static $name          = null;

    protected static $template      = null;    // The name of the template file to load (omit .php extension).
    protected static $template_path = __DIR__; // Absolute path to the template directory.

    protected static $indexes      = [];
    protected static $loaded_views = [];
    protected static $render_stack = [];
    protected static $shell        = false; // Header, Footer and Modals set true: they belong to the Layout, and strict refuses them inside a Page_View.

    protected static $inherited_props = [
        'defaults',
        'required',
        'merge',
        'injections',
    ];

    public static function static_init () : void {

        if ((new \ReflectionClass(static::class))->isAbstract()) return;

        self::$loaded_views[] = static::class;

    }

    /** @return list<class-string<View>> */
    public static function get_loaded_views () : array {

        return self::$loaded_views;

    }

    public static function get_name () : string {

        if (static::$name) return static::$name;
        return ucwords(str_replace(['\\', '_'], ' ', static::class));

    }

    // One judgement for every property that names a View to render by class (Route, Shortcode, ACF_Block, Woo_Account_Page): the problem text, or null when the name will render.
    public static function class_error (mixed $view, ?string $owner = null) : ?string {

        $on = $owner ? " on {$owner}" : '';

        if (!is_string($view))                                return '$view must be the class name of a \Lattice\View subclass, ' . (is_object($view) ? 'an instance of ' : '') . get_debug_type($view) . " provided{$on}.";
        if (!is_subclass_of($view, self::class))              return "\$view must be a subclass of \Lattice\View, '{$view}' provided{$on}.";
        if (!($class = new \ReflectionClass($view))->isInstantiable()) return "\$view must be a concrete \Lattice\View subclass, " . ($class->isAbstract() ? "the abstract '{$view}'" : "'{$view}' (constructor not public)") . " provided{$on}.";

        return null;

    }

    public static function get_defaults () : array {

        return static::get_inherited_prop('defaults', static::get_merge_keys()) + array_fill_keys(array_keys(static::get_injections()), null);

    }

    public static function get_required_keys () : array {

        return static::get_inherited_prop('required');
    
    }

    public static function get_merge_keys () : array {

        return static::get_inherited_prop('merge');
    
    }

    public static function get_injections () : array {

        return (array) static::get_inherited_prop('injections');

    }

    //

    protected $params      = [];
    protected $constructed = false;

    public function __construct (mixed $params = []) {
    
        $this->set_params(static::get_defaults());
        $this->merge_params($params);

        $this->constructed = true;

    }

    public function __toString() : string {

        return $this->print(true);

    }

    public function print (bool $return = false) : ?string {

        if (Strict::enabled() && !$this->constructed) $this->strict_constructor();

        $level      = ob_get_level();
        $configured = $this->params; // A render derives into the params; the view reads as configured again once it ends.

        self::$render_stack[] = $this;

        try {

            return $this->output($return);

        } catch (\Throwable $e) {

            while ((ob_get_level() > $level) && ob_end_clean()); // A throw mid-render must not leave the return buffer open.

            throw $e;

        } finally {

            $this->params = $configured;
            array_pop(self::$render_stack);

        }

    }

    // The innermost view being rendered that is an instance of $class, or null.
    public static function rendering (string $class) : ?string {

        for ($i = count(self::$render_stack) - 1; $i >= 0; $i--) {

            if (self::$render_stack[$i] instanceof $class) return self::$render_stack[$i]::class;

        }

        return null;

    }

    protected function output (bool $return = false) : ?string {

        if (Strict::enabled() && static::$shell && ($page = self::rendering(Page_View::class))) Strict::fail(static::class, "rendered inside {$page}, a Page_View, which renders body content only; the Layout renders the shell.", "Remove it from the page view; a page that needs its own shell part declares protected static \$layout = ['header' => My_Header::class] (or footer, modals), honoured when the page renders through App::render().");

        if (!isset(self::$indexes[static::class])) self::$indexes[static::class] = 0;

        $this->set_param('view_index', self::$indexes[static::class]);
        $this->inject_dependencies($this->params);

        if (!(Strict::enabled() ? $this->strict_prepare() : $this->prepare())) return '';

        self::$indexes[static::class]++;

        if ($return) ob_start();

        if ($this->is_first()) $this->before_first();
        $this->before();

        if ($template = $this->get_template()) {

            if ($path = realpath(trailingslashit($this->get_template_path()) . $template . '.php')) $this->include_template($path);

        } else {

            $this->view();

        }

        if ($this->is_first()) $this->after_first();
        $this->after();

        if ($return) {

            $html = ob_get_contents();
            ob_end_clean();
            return $html;

        }

        return null;

    }

    // A method so templates keep $this; EXTR_SKIP behind the prefixed local so no param can shadow the path.
    protected function include_template (string $__path) : void {

        extract($this->params, EXTR_SKIP);
        require $__path;

    }

    protected function prepare () : bool {

        if (!$this->pre_validate()) return false;

        $this->params($this->params);

        return $this->validate();

    }

    protected function inject_dependencies (array &$params) : void {

        foreach (static::get_injections() as $key => $class) {

            $value = $params[$key] ?? null;
            static::value_inject($class, $value);
            $params[$key] = $value;

        }

    }

    public function params (array &$p) : void {}

    protected static function get_injected_class (int|string $key) : ?string {

        $class = static::get_injections()[$key] ?? null;

        return is_string($class) ? $class : null;

    }

    public function pre_validate () : bool {

        foreach (static::get_required_keys() as $key) {

            if (!($class_name = static::get_injected_class($key))) continue;
            if (!(($this[$key] ?? null) instanceof $class_name))             return false;

        }

        return true;

    }

    public function validate () : bool {

        if (!$this->required())   return false;
        if (!$this->permission()) return false;
        if (!$this->condition())  return false;

        return true;
    
    }

    public function required () : bool {

        foreach (static::get_required_keys() as $key) {

            $value = $this[$key] ?? null;

            if ($class_name = static::get_injected_class($key)) {

                if (!($value instanceof $class_name)) return false;

            } else {

                if (is_null($value)) return false;

            }

        }

        return true;
    
    }

    public function permission () : bool {
    
        return true;
    
    }

    public function condition () : bool {
    
        return true;
    
    }

    public function get_template_path () : string {
        
        return static::$template_path;
    
    }

    public function get_template () : ?string {
        
        return static::$template;
    
    }

    // @phpstan-impure: an empty hook reads as pure, so a parent:: call to it would be reported as a no-op (staticMethod.resultUnused).
    /** @phpstan-impure */ public function before_first () : void {}
    /** @phpstan-impure */ public function before       () : void {}
    /** @phpstan-impure */ public function view         () : void {}
    /** @phpstan-impure */ public function after_first  () : void {}
    /** @phpstan-impure */ public function after        () : void {}

    // Params

    public function get_params () : array {
    
        return $this->params;
    
    }

    public function set_params (array $params) : static {
    
        $this->params = $params;
        return $this;
    
    }

    public function merge_params (mixed $params) : static {
    
        $this->params = static::deep_parse_args($params, $this->params, static::get_merge_keys());
        return $this;
    
    }

    public function get_param (int|string $key) : mixed {
    
        return $this->params[$key] ?? null;
    
    }

    public function set_param (int|string|null $key = null, mixed $value = null) : static {
    
        if (is_null($key)) {
            $this->params[] = $value;
        } else {
            $this->params[$key] = $value;
        }

        return $this;
    
    }

    public function unset_param (int|string $key) : static {
    
        unset($this->params[$key]);
        return $this;
    
    }

    public function has_param (int|string $key) : bool {
    
        return isset($this->params[$key]);
    
    }

    public function merge_param (int|string $key, mixed ...$values) : static {

        $values             = array_map(fn($value) => is_array($value) ? $value : [$value], $values);
        $values             = call_user_func_array('array_merge', $values);
        $current            = $this->params[$key] ?? [];

        if ($current === '' || $current === false) $current = [];         // a placeholder default is the empty list
        if (is_scalar($current))                   $current = [$current]; // one entry; an object still fails in array_merge, loudly

        $this->params[$key] = array_merge($current, $values);
        static::make_list_unique($this->params[$key]);
        return $this;
    
    }

    public function get_index () : ?int {
    
        return $this->get_param('view_index');
    
    }

    public function is_first () : bool {
    
        return $this->get_param('view_index') === 0;
    
    }

    // Property Overloading

    public function &__get ($key) : mixed {

        if (isset($this->params[$key])) { // Terinaries, null coalesce, etc cause `Only variable references should be returned by reference`

            return $this->params[$key];

        } else {

            $null = null;
            return $null;

        }

    }

    public function __set ($key, $value) : void {

        $this->set_param($key, $value);

    }

    public function __unset ($key) : void {

        $this->unset_param($key);

    }

    public function __isset ($key) : bool {

        return $this->has_param($key);

    }

    // ArrayAccess

    public function &offsetGet (mixed $key): mixed { // Return by reference, see: https://www.php.net/manual/en/arrayaccess.offsetget.php

        return $this->__get($key);

    }

    public function offsetSet (mixed $key, mixed $value): void {

        $this->__set($key, $value);

    }

    public function offsetUnset (mixed $key): void {

        $this->__unset($key);

    }

    public function offsetExists (mixed $key): bool {

        return $this->__isset($key);

    }

    // Strict

    // Runs once per walked subclass at load time, so one boot lists every problem.
    public static function strict_audit (string $class) : void {

        $reflection = new \ReflectionClass($class);
        $class      = $reflection->getName();
        $abstract   = $reflection->isAbstract();

        if (!$abstract && !in_array($class, self::$loaded_views)) self::strict_audit_static_init($class);

        if (self::declares($class, 'params') && ($victim = self::params_victim($class)) && !self::calls_parent($class, 'params')) {

            Strict::violation($class, "params() overrides {$victim}::params() without calling it, so {$victim}'s work never runs.", "Call parent::params(\$p): last if it reads params you set, first if you use what it builds. If its work is unwanted, extend its parent instead.");

        }

        if (!$abstract) self::strict_audit_required($class);

        self::strict_audit_injections($class, $reflection);

        if (!is_a($class, Layout::class, true) && !is_a($class, Page_View::class, true)) self::strict_audit_resolvable($class, $reflection);

    }

    protected static function strict_audit_static_init (string $class) : void {

        static $reported = [];

        $culprit = (new \ReflectionMethod($class, 'static_init'))->getDeclaringClass()->name;

        if (isset($reported[$culprit])) return;
        $reported[$culprit] = true;

        $problem = ($culprit === $class)
            ? "static_init() overrides View::static_init() without calling it, so the view never registers in get_loaded_views()."
            : "inherits {$culprit}::static_init(), which never calls parent::static_init(), so the view never registers in get_loaded_views().";

        Strict::violation($class, $problem, "Call parent::static_init() first in {$culprit}::static_init().");

    }

    protected static function strict_audit_required (string $class) : void {

        $defaults = (array) $class::get_defaults(); // Under strict this primes the Inherits_Props cache at load time rather than at first print.

        foreach ((array) $class::get_required_keys() as $key) {

            $default = $defaults[$key] ?? null;

            if (is_null($default) || isset($class::get_injections()[$key])) continue;

            if (self::is_injectable($default)) {

                Strict::violation($class, "\$required lists '{$key}' but \$defaults gives it the class string '{$default}', which is never injected, so required() can never fail.", "To receive a model, declare protected static \$injections = ['{$key}' => \\{$default}::class]; and drop the key from \$defaults (or default it to null).");
                continue;

            }

            $shown = json_encode($default) ?: var_export($default, true);
            if (strlen($shown) > 40) $shown = substr($shown, 0, 37) . '...';

            Strict::violation($class, "\$required lists '{$key}' but \$defaults gives it {$shown}, so required() can never fail.", "Default it to null in the class that requires it, or test emptiness in condition() and drop it from \$required.");

        }

    }

    protected static function strict_audit_injections (string $class, \ReflectionClass $reflection) : void {

        if ($reflection->hasProperty('skip_inject') && $reflection->getProperty('skip_inject')->getDeclaringClass()->name === $class) {

            Strict::violation($class, "declares \$skip_inject, which 1.0 removed: a \$defaults value is never injected.", "Delete \$skip_inject; list the keys to resolve in protected static \$injections = ['key' => Model::class];.");

        }

        if ($reflection->getProperty('injections')->getDeclaringClass()->name !== $class) return;

        foreach ((array) $reflection->getStaticPropertyValue('injections') as $key => $target) {

            if (self::is_injectable($target)) continue;

            $shown = is_string($target) ? "'{$target}'" : get_debug_type($target);
            Strict::violation($class, "\$injections maps '{$key}' to {$shown}, which is not a class with get_instance(), so the param is never resolved.", "Name a model class: Post::class, User::class or your own model.");

        }

    }

    private static function is_injectable (mixed $target): bool {

        return is_string($target) && (class_exists($target) ? method_exists($target, 'get_instance') : str_contains($target, '\\')); // A model class may come from a plugin that loads later.

    }

    protected static function strict_audit_resolvable (string $class, \ReflectionClass $reflection) : void {

        foreach (['context', 'post_type', 'taxonomy', 'term', 'priority'] as $prop) {

            if (!$reflection->hasProperty($prop)) continue;

            $property = $reflection->getProperty($prop);

            if (!$property->isStatic() || ($property->getDeclaringClass()->name !== $class)) continue;

            Strict::violation($class, "declares static \${$prop}, which only Layout and Page_View subclasses resolve.", "Extend Page_View, or rename it if it means something else here.");

        }

    }

    protected function strict_constructor () : void {

        $culprit = static::class;

        for ($class = static::class; $class && ($class !== self::class); $class = get_parent_class($class)) {

            if (self::declares($class, '__construct') && !self::calls_parent($class, '__construct')) { $culprit = $class; break; }

        }

        Strict::fail(static::class, "{$culprit}::__construct() never calls parent::__construct(), so get_defaults() and merge_params() never ran.", 'Call parent::__construct($params) first.');

    }

    // Anything printed during the prepare phase is markup that left params(); the guard exists only under strict.
    protected function strict_prepare () : bool {

        $level = ob_get_level();

        if (!ob_start()) return $this->prepare(); // No buffer can open inside an output handler.

        try {

            $ok = $this->prepare();

        } finally {

            $now  = ob_get_level();
            $leak = ($now === $level + 1) ? ob_get_contents() : '';

            while ((ob_get_level() > $level) && ob_end_clean());

        }

        $where = 'during the prepare phase (pre_validate/params/validate, own or inherited)';

        if ($now < $level + 1) Strict::fail(static::class, "closed an output buffer it did not open {$where}.", 'Only close buffers params() itself opened.');
        if ($now > $level + 1) Strict::fail(static::class, "opened an output buffer {$where} and never closed it.", 'Balance every ob_start() before params() returns.');

        if ($leak !== '') {

            $snippet = trim(preg_replace('/\s+/', ' ', $leak));
            if (strlen($snippet) > 80) $snippet = substr($snippet, 0, 77) . '...';

            Strict::fail(static::class, "emits output {$where}: \"{$snippet}\". A displayed PHP notice counts.", 'Move markup to view(), a template or before()/after(); render sub-views to a string with (string) new Sub_View([...]).');

        }

        return $ok;

    }

    protected static function params_victim (string $class) : ?string {

        for ($victim = get_parent_class($class); $victim && ($victim !== self::class); $victim = get_parent_class($victim)) {

            if (self::declares($victim, 'params')) return $victim;

        }

        return null;

    }

    protected static function declares (string $class, string $method) : bool {

        return method_exists($class, $method) && ((new \ReflectionMethod($class, $method))->getDeclaringClass()->name === $class);

    }

    // Token scan of the declared body for `parent::$method`, so a comment cannot fool it. An early return past the call can; that hole is documented.
    protected static function calls_parent (string $class, string $method) : bool {

        $reflection = new \ReflectionMethod($class, $method);
        $file       = $reflection->getFileName();

        if (!$file || !is_file($file)) return true;

        $lines  = array_slice(file($file), $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1);
        $tokens = array_values(array_filter(token_get_all('<?php ' . implode('', $lines)), fn ($t) => !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])));

        foreach ($tokens as $i => $token) {

            if (!is_array($token) || ($token[0] !== T_STRING) || strcasecmp($token[1], 'parent'))   continue;
            if (!is_array($tokens[$i + 1] ?? null) || ($tokens[$i + 1][0] !== T_DOUBLE_COLON))    continue;
            if (is_array($tokens[$i + 2] ?? null) && !strcasecmp($tokens[$i + 2][1], $method))      return true;

        }

        return false;

    }

}
