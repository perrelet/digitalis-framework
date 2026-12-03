<?php

declare(strict_types=1);

namespace Lattice;

use Lattice\Component\Table;

abstract class Profile_Section extends Feature {

    protected static $cache_group = self::class;

    protected $id       = null;
    protected $title    = 'Lattice Profile Section';
    protected $text_domain = 'default'; // Domain for $title, which is the consumer's string.
    protected $priority = 10;
    protected $view     = null;
    protected $callback = null;

    public function get_hooks () : array {

        return [
            'show_user_profile' => ['render_section', $this->get_priority()],
            'edit_user_profile' => ['render_section', $this->get_priority()],
        ];

    }

    public function render_section ($wp_user) : void {

        if (!$this->condition($wp_user)) return;

        $this->render_wrap($wp_user);

    }

    public function condition ($wp_user) : bool {

        return true;

    }

    public function render ($wp_user) : void {

        if (!($rows = $this->get_rows($wp_user))) return;

        $this->render_heading();

        echo new Table([
            'rows'      => $rows,
            'classes'   => ['form-table'],
            'first_row' => false,
            'first_col' => true,
        ]);

    }

    public function get_rows ($wp_user) : array {

        return [];

    }

    protected function render_heading () : void {

        if ($title = $this->get_title()) {

            $id = esc_attr($this->get_id());
            echo "<h2 id='{$id}'>" . esc_html($title) . "</h2>";

        }

    }

    public function render_wrap (\WP_User $wp_user) : void {

        if ($this->view) {

            $view_class = is_string($this->view) ? Call::get_class_name($this->view) : $this->view;
            echo new $view_class(['wp_user' => $wp_user]);

        } else {

            if (is_null($this->callback))     $this->callback = [$this, 'render'];
            if (is_callable($this->callback)) static::inject($this->callback, [$wp_user]);

        }

    }

    //

    public function get_id () : ?string {

        return $this->id;

    }

    public function get_title () : string {

        return __($this->title, $this->text_domain);

    }

    public function get_priority () : int {

        return $this->priority;

    }

}
