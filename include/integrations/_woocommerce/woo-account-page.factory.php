<?php

declare(strict_types=1);

namespace Lattice;

class Woo_Account_Page extends Registrant {

    protected static $cache_group    = self::class;
    protected static $cache_property = 'slug';    

    protected $slug = null;
    protected $title = 'Account Page';
    protected $endpoint = null;
    protected $icon = null;
    protected $view = false;

    protected $active = true;
    protected $hidden = false;
    protected $render = true;
    protected $capability = false;
    protected $position = 0;
    protected $parent = false;
    protected $collapsable = true;

    protected $children = [];

    protected static $pages = [];
    protected static $removed_pages = [];
    protected static $hidden_pages = [];
    protected static $renamed_pages = [];
    protected static $protected_pages = [];     
    protected static $page_positions = [];      // $slug => $position

    protected static $current_endpoint;

    public static function get_page ($slug) : ?Woo_Account_Page {

        return isset(self::$pages[$slug]) ? self::$pages[$slug] : null;

    }

    public static function get_current_page () : ?Woo_Account_Page {
    
        return static::get_page(static::get_current_endpoint());
    
    }

    public static function remove_page ($slug) : void {

        self::$removed_pages[$slug] = $slug;

    }

    public static function hide_page ($slug) : void {

        self::$hidden_pages[$slug] = $slug;

    }

    public static function rename_page ($slug, $title) : void {

        self::$renamed_pages[$slug] = $title;

    }

    public static function position_page ($slug, $position) : void {

        self::$page_positions[$slug] = $position;

    }

    public static function get_current_endpoint () : string {

        if (is_null(self::$current_endpoint)) self::$current_endpoint = WC()->query->get_current_endpoint();
        return self::$current_endpoint;

    }

    //

    public static function run_once () : void {

        add_filter('woocommerce_get_query_vars',     [static::class, 'get_query_vars_static']);
        add_filter('woocommerce_account_menu_items', [static::class, 'account_menu_items_static'], PHP_INT_MAX - 1);

    }

    public static function strict_audit (string $class) : void {

        $reflection = new \ReflectionClass($class);

        if ($reflection->isAbstract()) return;

        $capability = $reflection->getDefaultProperties()['capability'] ?? null;

        if ((is_string($capability) && ($capability !== '0')) || is_null($capability) || ($capability === false)) return;

        Strict::violation($class, 'declares $capability ' . var_export($capability, true) . ', which is not a capability name.', "Declare \$capability as a capability name such as 'read', or false for an open page.");

    }

    private static bool $ran_once = false;

    public function __construct () {

        if (is_null($this->endpoint)) $this->endpoint = $this->slug;

    }

    protected function switch_on () : void {

        if (!self::$ran_once) {
            self::$ran_once = true;
            self::run_once();
        }

        self::$pages[$this->slug] = $this;

        if ($parent = $this->get_parent_page()) $parent->add_child($this);

        $position = ($parent) ? ($parent->get_position() + $this->position * 0.01) : $this->position;

        self::$page_positions[$this->slug] = $position;

        $this->add_action('init', [$this, 'add_endpoints'], 10, 1);
        // is_account_page() reads the main query, which parse_request runs before.
        $this->add_action('template_redirect', [$this, 'maybe_add_permission_notice'], 10, 1);
        $this->add_filter('woocommerce_get_query_vars', [$this, 'get_query_vars'], 10, 1);
        if ($this->render) $this->add_action('woocommerce_account_content', [$this, 'maybe_render_content'], 9, 1);

        parent::switch_on();

    }

    // OVERRIDE

    protected function render_before () : void {}
    protected function render () : void {}
    protected function render_after () : void {}
    protected function render_no_access () : void {}

    // INTERNAL

    protected function add_child ($page) : void {

        $this->children[$page->get_slug()] = $page;

    }

    // GETTERS

    public function get_slug () : ?string {

        return $this->slug;

    }

    public function get_endpoint () : ?string {

        return $this->endpoint;

    }

    public function get_url ($value = '', $permalink = null) : string {

        if (is_null($permalink)) $permalink = wc_get_page_permalink('myaccount');
    
        return wc_get_endpoint_url($this->get_endpoint(), $value, $permalink);
    
    }

    public function get_title () : string {

        return $this->title;

    }

    public function get_position () : int|float {

        return $this->position;

    }

    public function get_icon () : ?string {

        return $this->icon;

    }

    public function get_capability () : string|bool|null {

        return $this->capability;

    }

    public function get_parent () : string|false {

        return $this->parent;

    }

    public function get_parent_page () : Woo_Account_Page|false|null {

        return $this->parent ? self::get_page($this->parent) : false;

    }

    public function get_children () : array {

        return $this->children;

    }

    public function get_child ($slug) : ?Woo_Account_Page {

        return isset($this->children[$slug]) ? $this->children[$slug] : null;

    }

    public function get_collapsable () : bool {

        return $this->collapsable;

    }

    // STATE

    public function is_active () : bool {

        return (bool) $this->active;

    }

    public function is_hidden () : bool {

        return (bool) $this->hidden;

    }

    public function is_protected () : bool {

        return (bool) $this->get_capability();

    }

    public function can_access ($user = null) : bool {

        if (!$this->is_protected()) return true; 

        if (is_null($user)) $user = User::get_instance(null, true);

        return $user ? $this->get_user_permission($user) : false;

    }

    public function get_user_permission ($user) : bool {

        return $user->can($this->get_capability());

    }

    public function is_current () : bool {

        if (!is_account_page()) return false;
        return (self::get_current_endpoint() == ($this->slug == 'dashboard' ? false : $this->slug));

    }

    public function is_open () : bool {

        if ($this->is_current()) return true;

        if ($parent = $this->get_parent_page()) {

            if ($parent->is_current()) return true;
            if ($children = $parent->get_children()) foreach ($children as $child) if ($child->is_current()) return true;

        }

        return false;

    }

    // HOOKS

	public function add_endpoints () : void {

        if ($this->active) add_rewrite_endpoint($this->endpoint, EP_ROOT | EP_PAGES);

	}

    public function maybe_add_permission_notice () : void {

        if (!$this->is_current() || !is_user_logged_in()) return; // a guest gets WooCommerce's login form

        if (!$this->can_access()) wc_add_notice(__('You do not have permission to access this page.', 'lattice'), 'error');

    }

    public function get_query_vars ($vars) : mixed {

        if ($this->active) $vars[$this->slug] = $this->endpoint;

        return $vars;

    }

    // STATIC HOOKS

    public static function get_query_vars_static ($vars) : mixed {

        if (self::$removed_pages) foreach (self::$removed_pages as $slug) if (isset($vars[$slug])) unset($vars[$slug]);
        
        if ($vars) foreach ($vars as $slug => $endpoint) {

            if ($page = self::get_page($slug)) $vars[$slug] = $page->get_endpoint();

        }

        return $vars;

    }

    public static function account_menu_items_static ($old_items) : array {

        $positions = [];

        $position = 0;
        foreach ($old_items as $slug => $title) {

            $position++;
            $positions[$slug] = $position;

        }

        self::$page_positions = wp_parse_args(self::$page_positions, $positions);
        asort(self::$page_positions, SORT_NUMERIC);

        $items = [];

        foreach (self::$page_positions as $slug => $position) {

            if ($page = self::get_page($slug)) {

                $visible = true;

                if ($page->is_hidden() || !$page->is_active() || !$page->can_access()) $visible = false;

                if ($visible && ($parent = $page->get_parent_page()) && $parent->get_collapsable() && !$page->is_open()) $visible = false;

                if ($visible) $items[$page->get_endpoint()] = $page->get_title();

            } else if (isset($old_items[$slug])) {

                if (!isset(self::$hidden_pages[$slug]) && !isset(self::$removed_pages[$slug])) {
                    
                    $title = isset(self::$renamed_pages[$slug]) ? self::$renamed_pages[$slug] : $old_items[$slug];
                    $items[$slug] = $title;

                }

            }

        }

        return $items;

    }

    public function maybe_render_content () : void {

        if (!$this->is_current()) {

            remove_action('woocommerce_account_content', [$this, 'maybe_render_content']);
            return;

        }

        $view = $this->view;

        if ($view && ($error = View::class_error($view))) {

            Strict::fail_or_log(static::class, $error, 'Set $view to the View class name, or leave it unset and override render().');
            $view = false;

        }

        remove_action('woocommerce_account_content', 'woocommerce_account_content');

        if ($this->can_access()) {

            $this->render_before();

            if ($view) {

                $class = Call::get_class_name($view);
                echo new $class();

            } else {

                $this->render();

            }

            $this->render_after();

        } else {

            $this->render_no_access();

        }

    }

}