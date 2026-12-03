<?php

declare(strict_types=1);

namespace Lattice;

class Admin_Page extends Registrant {

    protected static $cache_group    = self::class;
    protected static $cache_property = 'slug';    

    protected $slug       = null;
    protected $title      = 'Page Title';
    protected $menu_title = 'Menu Title';
    protected $capability = 'manage_options';
    protected $icon       = 'dashicons-marker';
    protected $position   = null;

    protected function switch_on () : void {
    
        $this->add_action('admin_menu', [$this, 'admin_menu'], 1000, 1);

        parent::switch_on();

    }

    public function admin_menu () : void {

        add_menu_page(
            $this->title,
            $this->menu_title,
            $this->capability,
            $this->slug,
            [$this, 'callback_wrap'],
            $this->icon,
            $this->position,
        );

    }

    public function callback_wrap () : void {
    
        echo "<div class='wrap'>";
            $this->callback();
        echo "</div>";
    
    }

    public function callback () : void {
    
        
    
    }

    public function get_url ($blog_id = null) : string {
    
        return get_admin_url($blog_id, "admin.php?page={$this->slug}");
    
    }

}