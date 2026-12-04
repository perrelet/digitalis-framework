<?php

declare(strict_types=1);

namespace Lattice;

use \WC_Product_Query;

abstract class Product_Iterator extends Iterator {

    protected $labels = [
        'single'    => 'product',
        'plural'    => 'products',
    ];

    public function process_product ($product) : ?bool { return null; }

    //

    public function get_query_vars ($vars) : array {

        return $vars;

    }

    public function get_default_query_vars () : array {

        return [
            'limit'   => $this->batch_size,
            'offset'  => $this->index,
            'orderby' => 'ID',
            'order'   => 'ASC',
        ];

    }

    public function get_items () : array {

        $query = new WC_Product_Query($this->get_query_vars($this->get_default_query_vars()));

        return $query->get_products();

    }

    public function get_total_items () : ?int {

        $args = wp_parse_args([
            'limit'    => 1, // the paginated result's total; one row is fetched instead of every id
            'offset'   => false,
            'paginate' => true,
            'return'   => 'ids',
        ], $this->get_query_vars($this->get_default_query_vars()));

        $result = (new WC_Product_Query($args))->get_products();

        return is_object($result) ? (int) $result->total : null; // a data store that ignores paginate answers the one row, not a total: unknown

    }

    public function get_item_id ($item) : mixed {

        return $item->get_id();

    }

    public function process_item ($item) : ?bool {

        return $this->process_product($item);

    }

}