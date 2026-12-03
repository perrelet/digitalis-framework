<?php

declare(strict_types=1);

namespace Lattice;

abstract class User_Role extends Singleton {

    protected static $cache_group = self::class;

    protected $slug     = 'user-role';
    protected $singular = 'Role';
    protected $caps     = [];

    protected $_caps;

    protected function filter_caps (array &$caps) : void {
    
        // ...
    
    }

    protected function &get_caps () : array {

        if (is_null($this->_caps)) {

            $this->_caps = wp_parse_args($this->caps, []);
            $this->caps  = &$this->_caps;
            $this->filter_caps($this->caps);

        }

        return $this->caps;

    }

    protected function switch_on () : void {

        Task_Handler::get_instance()->add_task(
            "add_role_{$this->slug}",
            [$this, 'register'],
            crc32(serialize($this->get_caps()))
        );

        parent::switch_on();

    }

    public function register () : void {

        remove_role($this->slug);
        add_role($this->slug, $this->singular, $this->get_caps());

    }

}