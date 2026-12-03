<?php

declare(strict_types=1);

namespace Lattice;

abstract class Posts_Table extends Screen_Table {

    use Dependency_Injection;

    protected $post_type = 'post';

    public function get_acf_field ($name) : array|false {

        return $this->find_acf_field($name, fn ($rule) => ($rule['param'] ?? null) === 'post_type' && ($rule['operator'] ?? null) === '==' && in_array($rule['value'] ?? null, (array) $this->post_type, true));

    }

    public function run () : void {

        $this->slug = $this->post_type;

        parent::run();

        foreach ((array) $this->post_type as $post_type) add_action("manage_{$post_type}_posts_custom_column", [$this, 'post_column'], $this->priority, 2);

        add_action('restrict_manage_posts', [$this, 'render_filters_wrap']);
        add_action('pre_get_posts',         [$this, 'admin_controller']);
    
    }

    protected function get_columns_hook ($slug) : string {
    
        return "manage_edit-{$slug}_columns";
    
    }

    protected function get_column_hook ($slug) : string {
    
        // "manage_edit-{$post_type}_custom_column" doesn't exist. Use "manage_{$post_type}_posts_custom_column" instead.
        return ''; 
    
    }

    protected function get_sortable_hook ($slug) : string {
    
        return "manage_edit-{$slug}_sortable_columns";
    
    }

    protected function get_row_actions_hook ($slug) : string {
    
        return ($slug == 'page') ? 'page_row_actions' : 'post_row_actions';
    
    }

    public function row_actions_wrap ($actions, $wp_post) : array {
    
        if (!in_array($wp_post->post_type, $this->slug)) return $actions;

        static::inject([$this, 'row_actions'], [&$actions, $wp_post]);

        return $actions;
    
    }

    public function post_column ($column, $post_id) : void {

        $call = [$this, "column_" . str_replace('-', '_', $column)];

        static::inject($call, [$post_id]);

    }

    public function disable_months_dropdown ($disable, $post_type) : mixed {

        return in_array($post_type, (array) $this->post_type, true) ? true : $disable;

    }

    public function render_filters_wrap () : void {
    
        if (!$this->is_admin_archive()) return;

        $this->render_filters();
    
    }

    public function admin_controller ($query) : void {

        if (!$this->is_main_admin_query($query)) return;

        $this->sort_columns($query);
        $this->filter_query($query);

    }

    //

    protected function is_main_admin_query ($query) : bool {

        return ($this->is_admin_archive() && $query->is_main_query() && isset($query->query_vars['post_type']) && in_array($query->query_vars['post_type'], (array) $this->post_type, true));

    }

    protected function is_admin_archive () : bool {

        global $pagenow, $post_type;

        return (is_admin() && in_array($post_type, (array) $this->post_type, true) && ($pagenow == 'edit.php'));

    }

}