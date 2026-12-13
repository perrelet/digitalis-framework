<?php

declare(strict_types=1);

namespace Lattice;

use WP_Query;
use WP_Post;

/**
 * Optional subclass hooks; switch_on() wires each only when the subclass defines it.
 * @method mixed ajax_query()
 * @method void  filter_post_data(array &$data, array $postarr, array|object $unsanitized_postarr, bool $update)
 * @method void  after_insert(int $post_id, WP_Post $post, bool $update, ?WP_Post $post_before)
 * @method void  after_delete(int $post_id, WP_Post $post)
 */
abstract class Post_Type extends Singleton {

    protected static $cache_group = self::class;

    const AJAX_FLAG = 'lattice_ajax_query';

    protected $slug         = 'post-type';
    protected $archive      = null;
    protected $icon         = 'dashicons-format-aside';

    protected $text_domain  = 'default';
    protected $singular     = 'Post Type';
    protected $plural       = null;
    
    protected $position     = 5;
    protected $model_class  = false;
    protected $register     = true;

    //

    protected $post_type;
    protected $removed_supports = [];

    protected function switch_on () : void {

        if ($this->register) $this->add_action('init', [$this, 'register'], 10, 1);
        $this->add_action('template_redirect', [$this, 'instantiate_model'], 10, 1);

        // Admin Query

        $this->add_action('pre_get_posts', [$this, 'admin_query_wrap'], 10, 1);

        // CRUD

        if (method_exists($this, 'filter_post_data')) $this->add_filter('wp_insert_post_data', [$this, 'filter_post_data_wrap'], 10, 4);
        if (method_exists($this, 'after_insert'))     $this->add_action('wp_after_insert_post', [$this, 'after_insert_wrap'], 10, 4);
        if (method_exists($this, 'after_delete'))     $this->add_action('after_delete_post', [$this, 'after_delete_wrap'], 10, 2);

        // Front

        $this->add_filter('query_vars', [$this, 'register_query_vars_wrap'], 10, 1);
        $this->add_action('pre_get_posts', [$this, 'main_query_wrap'], 10, 1);

        if (method_exists($this, 'ajax_query')) {
            
            $action = "query_" . $this->slug;
            $this->add_action("wp_ajax_{$action}", [$this, 'ajax_query_wrap'], 10, 1);
            $this->add_action("wp_ajax_nopriv_{$action}", [$this, 'ajax_query_wrap'], 10, 1);

        }

        parent::switch_on();

    }

    public function register () : void {

        $args               = $this->get_args($this->get_default_args());
        $args['rewrite']    = $this->get_rewrite($this->get_default_rewrite());
        $args['supports']   = $this->get_supports($this->get_default_supports());
        $args['labels']     = $this->get_labels($this->get_default_labels());

        if ($this->removed_supports && is_array($args['supports'])) { // nothing to remove is the common case: skip the pass

            $supports = [];

            foreach ($args['supports'] as $key => $feature) { // a feature is a value ('title') or a key with arguments ('editor' => [...]), as WP_Post_Type::add_supports() reads it; array_diff() compared values alone, so a keyed feature survived its removal and stringified with a warning

                if (in_array(is_array($feature) ? $key : $feature, $this->removed_supports, true)) continue;
                if (is_array($feature)) $supports[$key] = $feature; else $supports[] = $feature;

            }

            $args['supports'] = $supports;

        }
        if ($args['supports'] === []) $args['supports'] = false; // [] would hand WordPress its defaults back (title, editor, autosave); false is "none"

        $this->filter_args($args);

        $args = Hook::filter(['lattice', 'post_type', static::class, 'args'], $args);

        $this->post_type = register_post_type(
            $this->slug,
            $args
        );
        
    }

    public function instantiate_model () : void {

        global $wp_query;

        if ($this->model_class && $wp_query && $wp_query->is_singular && $this->is_own_main_query($wp_query)) {

            $call = "{$this->model_class}::get_instance";

            if (is_callable($call) && ($instance = call_user_func($call))) {

                if ($var = $instance->get_global_var()) $GLOBALS[$var] = $instance;

            }

        }
        
    }

    //

    protected function remove_support (string $support) : void {

        $this->removed_supports[] = $support;

    }

    //

    protected function filter_args (array &$args) : void {}

    protected function get_args (array $args) : array {

        return $args;

    }

    protected function get_rewrite (array|false $rewrite) : array|bool {

        return $rewrite;

    }

    protected function get_supports (array|false $supports) : array|false {

        return $supports;

    }
   
    protected function get_labels (array $labels) : array {

        return $labels;

    }

    protected function plural () : string {
    
        return $this->plural ? $this->plural : $this->singular . 's';
    
    }

    protected function get_default_args () : array {

        return [
            'description'           => __($this->plural(), $this->text_domain),
            'public'                => true,
            'publicly_queryable'    => true,
            'menu_position'         => $this->position,
            'show_ui'               => true,
            'show_in_menu'          => true,
            'menu_icon'             => $this->icon,
            'can_export'            => true, 
            'delete_with_user'      => false,
            'hierarchical'          => false,
            'has_archive'           => $this->archive ?? $this->slug,
            'map_meta_cap'          => true,
            'show_in_rest'          => true
        ];

    }

    protected function get_default_rewrite () : array|false {

        return Hook::filter(['lattice', 'post_type', static::class, 'rewrite'],
        [
            'slug'          => $this->archive ?? $this->slug,
            'with_front'    => false,
            'pages'         => true,
            'feeds'         => true
        ]);

    }

    protected function get_default_supports () : array|false {

        return Hook::filter(['lattice', 'post_type', static::class, 'supports'],
        [
            'title',
            'editor',
            'thumbnail',
            'custom-fields',
            'excerpt',
            'comments'
        ]);

    }

    protected function get_default_labels () : array {

        // The noun is the consumer's ($text_domain); the scaffolding around it is the framework's ('lattice').
        $singular = __($this->singular, $this->text_domain);
        $plural   = __($this->plural(), $this->text_domain);

        return Hook::filter(['lattice', 'post_type', static::class, 'labels'],
        [
            'name'               => $plural,
            'singular_name'      => $singular,
            'menu_name'          => $plural,
            'name_admin_bar'     => $singular,
            'add_new'            => sprintf(__('Add New %s',            'lattice'), $singular),
            'add_new_item'       => sprintf(__('Add New %s',            'lattice'), $singular),
            'edit_item'          => sprintf(__('Edit %s',               'lattice'), $singular),
            'new_item'           => sprintf(__('New %s',                'lattice'), $singular),
            'view_item'          => sprintf(__('View %s',               'lattice'), $singular),
            'search_items'       => sprintf(__('Search %s',             'lattice'), $plural),
            'not_found'          => sprintf(__('No %s found',           'lattice'), $plural),
            'not_found_in_trash' => sprintf(__('No %s found in trash',  'lattice'), $plural),
            'all_items'          => $plural,
            'archive_title'      => $plural,
        ]);

    }

    //

    public function call_model (string $method, mixed $default = [], array $args = []) : mixed {

        $call = false;

        if ($this->model_class)     $call = $this->model_class . "::" . $method;
        if (!is_callable($call))    $call = static::class . "::" . $method;
        if (!is_callable($call))    $call = [$this, $method];

        return is_callable($call) ? call_user_func_array($call, $args) : $default;
        
    }

    public function query_vars () : array {

        return $this->call_model('get_query_vars', []);

    }

    public static function get_query_vars () : array {

        return [];

    }

    public function main_query_wrap (WP_Query $query) : void {

        if ($this->is_own_main_query($query) && Query_Vars::is_multiple($query)) {

            $this->main_query($query);

        }

    }

    public function main_query (WP_Query $wp_query) : void {

        $qv = new Query_Vars($wp_query->query_vars);
        $qv->merge($this->query_vars(), true);
        $wp_query->query_vars = $qv->to_array();

    }

    // Admin Query

    public function admin_query_vars () : array {

        return $this->call_model('get_admin_query_vars', []);

    }

    public static function get_admin_query_vars () : array {

        return [];

    }

    public function admin_query_wrap (WP_Query $query) : void {

        if (!$this->is_main_admin_query($query)) return;

        $this->admin_query($query);

    }

    public function admin_query (WP_Query $wp_query) : void {

        $qv = new Query_Vars($wp_query->query_vars);
        $qv->merge($this->admin_query_vars(), true);
        $wp_query->query_vars = $qv->to_array();

    }

    //

    public function ajax_query_wrap () : mixed {

        global $wp, $wp_query;
        $wp->parse_request();
        $wp_query->query_vars = $wp->query_vars;
        $wp_query->set('post_type', $this->slug);
        $wp_query->set(self::AJAX_FLAG, true);
        $this->main_query($wp_query);

        return $this->ajax_query();

    }

    //

    public function filter_post_data_wrap (array $data, array $postarr, array|object $unsanitized_postarr, bool $update) : array {
    
        if ($data['post_type'] !== $this->slug) return $data;

        $this->filter_post_data($data, $postarr, $unsanitized_postarr, $update);

        return $data;
    
    }

    public function after_insert_wrap (int $post_id, WP_Post $post, bool $update, ?WP_Post $post_before) : void {

        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) return;

        if ($post->post_type !== $this->slug) return;

        $callback = fn () => $this->after_insert($post_id, $post, $update, $post_before);

        if (Custom_Fields::available() && Custom_Fields::provider()->defer_until_saved($callback)) return;

        $callback();

    }

    public function after_delete_wrap (int $post_id, WP_Post $post) : void {
    
        if ($post->post_type !== $this->slug) return;

        $this->after_delete($post_id, $post);
    
    }

    //

    public function register_query_vars_wrap (array $vars) : array {

        return $this->call_model('register_query_vars', $vars, [$vars]);

    }

    public function register_query_vars (array $vars) : array {

        return $vars;

    }

    private function is_own_main_query (WP_Query $query) : bool {

        return (!is_admin() && $query->is_main_query() && Query_Vars::compare_post_type($query, $this->slug));

    }

    protected function is_main_admin_query (WP_Query $query) : bool {

        return ($this->is_admin_archive() && $query->is_main_query() && isset($query->query_vars['post_type']) && ($query->query_vars['post_type'] === $this->slug));

    }

    protected function is_admin_archive () : bool {

        global $pagenow, $post_type;

        return (is_admin() && ($post_type === $this->slug) && ($pagenow === 'edit.php'));

    }

}