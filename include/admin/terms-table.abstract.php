<?php

declare(strict_types=1);

namespace Lattice;

abstract class Terms_Table extends Screen_Table {

    protected $taxonomy = 'taxonomy';

    public function run () : void {

        $this->slug = $this->taxonomy;

        parent::run();

    }

    public function get_acf_field ($name) : array|false {

        return $this->find_acf_field($name, fn ($rule) => ($rule['param'] ?? null) === 'taxonomy' && ($rule['operator'] ?? null) === '==' && ($rule['value'] ?? null) === $this->taxonomy);

    }

    protected function get_columns_hook ($slug) : string {
    
        return "manage_edit-{$slug}_columns";
    
    }

    protected function get_sortable_hook ($slug) : string {
    
        return "manage_edit-{$slug}_sortable_columns";
    
    }

}