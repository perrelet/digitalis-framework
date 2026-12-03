<?php

declare(strict_types=1);

namespace Lattice;

use WP_REST_Request;

class Resources_Undo_Route extends Resource_Route {

    protected $route      = 'journal/(?P<row>\d+)/undo';
    protected $definition = ['methods' => 'POST'];

    public function callback (WP_REST_Request $request) : mixed {

        return Resources::get_instance()->undo((int) $request['row'], $this->get_input($request), 'rest');

    }

}
