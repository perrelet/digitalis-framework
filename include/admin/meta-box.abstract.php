<?php

declare(strict_types=1);

namespace Lattice;

abstract class Meta_Box extends Feature {

    protected static $cache_group = self::class;

    protected $id       = null;
    protected $title    = 'Lattice Metabox';
    protected $text_domain = 'default'; // Domain for $title, which is the consumer's string.
    protected $screen   = null;
    protected $context  = 'advanced';
    protected $priority = 'default';
    protected $view     = null;
    protected $callback = null;
    protected $args     = [];

    public function get_hooks () : array {

        return [
            'add_meta_boxes' => 'register_meta_box',
        ];

    }

    public function register_meta_box () : void {

        if (!$this->condition()) return;

        add_meta_box(
            $this->get_id(),
            $this->get_title(),
            [$this, 'render_wrap'],
            $this->get_screen(),
            $this->get_context(),
            $this->get_priority(),
            $this->get_args()
        );

    }

    public function condition () : bool {
    
        return true;
    
    }

    //public function render ($wp_post, $callback_args) {}

    public function render_wrap (\WP_Post $wp_post, $callback_args) : void {

        if ($this->view) {

            $view_class = is_string($this->view) ? Call::get_class_name($this->view) : $this->view;
            echo new $view_class(['wp_post' => $wp_post] + (array) ($callback_args['args'] ?? []));

        } else {

            if (is_null($this->callback))     $this->callback = [$this, 'render'];
            if (is_callable($this->callback)) static::inject($this->callback, [$wp_post, $callback_args]);

        }

    }

    //

    public function get_id () : ?string {
    
        return $this->id;
    
    }

    public function get_title () : string {
    
        return __($this->title, $this->text_domain);
    
    }

    public function get_screen () : string|array|\WP_Screen|null {
    
        return $this->screen;
    
    }

    public function get_context () : string {
    
        return $this->context;
    
    }

    public function get_priority () : string {
    
        return $this->priority;
    
    }

    public function get_args () : array {
    
        return $this->args;
    
    }

}