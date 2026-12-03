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

    public function params (array &$p) : void {

        $p['no_items'] ??= __('No terms found.', 'lattice');

        parent::params($p);

    }

    public function get_page_links (mixed $query) : ?array {

        // TODO: WP_Term_Query doesn't appear to easily support pagination.

        return null;

    }

}