<?php

declare(strict_types=1);

namespace Lattice;

use \WP_User_Query;

abstract class User_Iterator extends Iterator {

    protected $labels = [
        'single'    => 'user',
        'plural'    => 'users',
    ];

    public function get_default_query_vars () : array {

        return [
            'number'    => $this->batch_size,
            'offset'    => $this->index,
            'orderby'   => 'ID',
            'order'     => 'ASC',
        ];

    }

    public function get_query_vars ($vars) : array {

        return $vars;

    }

    public function get_items () : array {

        $query = new WP_User_Query($this->get_query_vars($this->get_default_query_vars()));

        return $query->get_results();

    }

    public function get_total_items () : ?int {

        $args = wp_parse_args([
            'number'      => 1,
            'offset'      => 0,
            'fields'      => 'ID',
            'count_total' => true, // a subclass's count_total => false answered 0 and the iterator never completed
        ], $this->get_query_vars($this->get_default_query_vars()));

        return (new WP_User_Query($args))->get_total();

    }

    public function get_items_by_id (array $ids) : array {

        if (!$ids) return [];

        $vars = ['include' => $ids, 'number' => count($ids), 'offset' => 0] + $this->get_query_vars($this->get_default_query_vars());

        return (new WP_User_Query($vars))->get_results();

    }

    public function get_item_url ($id) : ?string {

        $url = get_edit_user_link((int) $id);

        return $url !== '' ? $url : null;

    }

    public function get_item_id ($item) : mixed {

        return $item->ID;

    }

    public function process_item ($item) : ?bool {

        return static::inject([$this, 'process_user'], [$item, $item]);

    }

    public function process_user ($wp_user) : ?bool { return null; }

}