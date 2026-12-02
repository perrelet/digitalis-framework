<?php

declare(strict_types=1);

namespace Lattice;

use ReflectionClass;

abstract class App extends Registrant {

    use Autoloader;

    const INSTANCE_KIND = 'app';

    protected static $cache_group = self::class;

    protected $reflection;
    protected $path;
    protected $url;

    public function __construct () {

        $this->reflection = new ReflectionClass(static::class);
        $this->path       = plugin_dir_path($this->reflection->getFileName());
        $this->url        = plugin_dir_url($this->path);

        $this->use_classmap($this->path . '.classmap.php');

    }

    protected function switch_on () : void {

        if (static::plugins_loaded_done()) {
            $this->boot();
        } else {
            $this->add_action('plugins_loaded', [$this, 'boot'], $this->get_boot_priority(), 1);
        }

        parent::switch_on();

    }

    // An app built during plugins_loaded boots later in the same pass: WordPress skips a callback added at a priority already run.
    protected function get_boot_priority () : int {

        return doing_action('plugins_loaded') ? $GLOBALS['wp_filter']['plugins_loaded']->current_priority() + 1 : 10;

    }

    // One App per class: stored and looked up by class whatever get_instance() was given (Factory only looks up a scalar key).
    protected function get_cache_key () : string {

        return static::class;

    }

    // do_action() counts the hook before its callbacks run, so an app built by one of them is "doing", not "done".
    protected static function plugins_loaded_done () : bool {

        return did_action('plugins_loaded') && !doing_action('plugins_loaded');

    }

    public function get_path () : string {

        return $this->path;

    }

    public function get_url () : string {

        return $this->url;

    }

    // Everything the contexts load is built, then switched on together, before any boot_*() runs.
    public function boot () : void {

        $contexts = $this->get_boot_contexts();

        Batch::run(function () use ($contexts) {
            $this->load();
            foreach ($contexts as $context) if ($context !== 'front') $this->{"load_{$context}"}();
        }, static::class);

        $this->ensure_schema();
        $this->boot_shared();

        foreach ($contexts as $context) $this->{"boot_{$context}"}();

        // REST_REQUEST is defined at parse_request, long after plugins_loaded, so the REST branch waits for the server.
        if (!array_intersect($contexts, ['cli', 'cron'])) $this->add_action('rest_api_init', [$this, 'boot_rest_request'], 0, 0);

    }

    public function boot_rest_request () : void {

        if (!defined('REST_REQUEST') || !REST_REQUEST) return;

        Batch::run(fn () => $this->load_rest(), static::class);

        $this->boot_rest();

    }

    protected function get_boot_contexts () : array {

        if (defined('WP_CLI') && WP_CLI) return ['cli'];
        if (wp_doing_cron())             return ['cron'];

        $contexts = wp_doing_ajax() ? ['ajax'] : [];

        if (is_admin()) return [...$contexts, 'admin'];

        return [...$contexts, 'front'];

    }

    public function load () : void {

        $this->autoload();

    }

    public function load_admin () : void {
        $this->autoload_context('_admin');
    }

    public function load_cli(): void {
        $this->autoload_context('_cli');
    }

    public function load_cron(): void {
        $this->autoload_context('_cron');
    }

    public function load_ajax(): void {
        $this->autoload_context('_ajax');
    }

    public function load_rest(): void {
        $this->autoload_context('_rest');
    }

    // The context directories are optional: a missing one is no mistake, unlike an explicit autoload() path.
    private function autoload_context (string $dir) : void {

        if (is_dir($this->path . $dir)) $this->autoload($this->path . $dir);

    }

    public function boot_shared () : void {}
    public function boot_cli    () : void {}
    public function boot_cron   () : void {}
    public function boot_ajax   () : void {}
    public function boot_rest   () : void {}
    public function boot_admin  () : void {}
    public function boot_front  () : void {}

    //

    public function ensure_schema () : void {

        // $tables = new Table_Registry();
        // $logger = new Option_Migration_Logger();
        //
        // (new Migration_Runner($tables, $logger))
        //     ->migrate_module(Custom_Schema::class);

    }

    //

    protected array $loading_features = [];
    protected array $loaded_features  = [];

    // Requirements load first, with their defaults.
    public function load_feature (string $file, mixed $options = null) : ?string {

        return $this->load_feature_as($file, $options, false);

    }

    protected function load_feature_as (string $file, mixed $options, bool $required) : ?string {

        if (!$feature = $this->find_feature($file))         return $this->refuse_feature("No feature {$file}.");
        if (isset($this->loading_features[$feature]))       return $this->refuse_feature("{$feature} requires itself through {$file}.");
        if (!$feature::instance_condition($options ?? []))  return $this->refuse_feature("{$feature} did not load: its instance_condition() refused.");

        if (!is_null($options) && (($this->loaded_features[$feature] ?? '') === 'requirement')) $this->refuse_feature("{$feature} already loaded as a requirement, so its options were ignored: load it before what requires it.");

        $this->loading_features[$feature] = true;

        $missing = is_subclass_of($feature, Feature::class) ? array_filter($feature::get_requirements(), fn ($each) => !$this->load_feature_as($each, null, true)) : [];

        unset($this->loading_features[$feature]);

        if ($missing)                          return $this->refuse_feature("{$feature} needs " . implode(', ', $missing) . ', which did not load.');
        if (!is_null($options) && !is_array($options)) return $this->refuse_feature("{$feature} takes an array of options, not " . gettype($options) . '.');
        if (!(is_null($options) ? $feature::get_instance() : $feature::declare($options))) return $this->refuse_feature("{$feature} did not load.");

        $this->loaded_features[$feature] ??= $required ? 'requirement' : 'site';

        return $feature;

    }

    protected function refuse_feature (string $message) : null {

        _doing_it_wrong(static::class . '::load_feature', esc_html($message), '');

        return null;

    }

    protected function find_feature (string $file) : ?string {

        $paths = apply_filters('lattice.feature.paths', [LATTICE_LIBRARY_PATH]);
        $file  = ltrim($file, '/');

        foreach ($paths as $base) {

            $path = realpath($base . $file) ?: '';

            // Directory shorthand: `foo/bar` → `foo/bar/bar.feature.php`.
            if (is_dir($path)) {
                $candidate = $path . '/' . basename($path) . '.feature.php';
                if (is_file($candidate)) $path = $candidate;
            }

            // File shorthand: `foo/bar` → `foo/bar.feature.php`.
            if (!is_file($path)) {
                $candidate = realpath($base . $file . '.feature.php');
                if ($candidate && is_file($candidate)) $path = $candidate;
            }

            if (!is_file($path)) continue;

            $feature = $this->load_class($path, false);
            if ($feature && class_exists($feature)) return $feature;

        }

        return null;

    }

    //

    // Layout System

    public static function render () : void {

        $apps = static::get_apps();
        if (!$apps) return;

        foreach ($apps as $app) {
            $app->render_app();
        }

        $resolver     = Request_Resolver::get_instance();
        $layout_class = $resolver->resolve_layout() ?? Layout::class;
        $page         = $resolver->resolve_page();
        $overrides    = $page ? $page::get_layout_overrides() : [];

        echo new $layout_class(['body' => $page] + $overrides);

    }

    public function render_app () : void {}

    public static function get_apps () : array {

        return static::get_group_instances();

    }

}