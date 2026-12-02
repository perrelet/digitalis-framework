<?php

declare(strict_types=1);

namespace Lattice;

abstract class Term_Archive extends Archive {

    protected static $defaults = [
        'id'         => 'lattice-term-archive',
        'classes'    => ['lattice-term-archive'],
        'no_items'   => null,
        'pagination' => false,
        'query_vars' => [],
        'item_model' => Term::class,
    ];

    public function params (array &$p) {

        $p['no_items'] ??= __('No terms found.', 'lattice');

        parent::params($p);

    }

    public function get_page_links (mixed $query) {

        // TODO: WP_Term_Query doesn't appear to easily support pagination.
    
    }

}