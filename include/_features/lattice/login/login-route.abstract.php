<?php

declare(strict_types=1);

namespace Lattice;

use WP_REST_Request;

abstract class Login_Route extends Form_Route {

    // Not lattice/v1: lattice/resources' /(?P<resource>…) route would match these first.
    protected $namespace  = 'lattice-login/v1';
    protected $definition = ['methods' => 'POST'];

    // Plain REST is served and exits at parse_request; only the forms handler's dispatch gets this far.
    public function permission (WP_REST_Request $request) : bool|\WP_Error {

        return (bool) did_action('template_redirect');

    }

    // In get_args(), not get_rules(): the human rule must pass through lattice.forms.rule to be checkable.
    protected function add_human_check (array $args) : array {

        if ($action = Lattice_Login::get_instance()->get_human_check()) $args['human'] = ['human_check' => $action];

        return $args;

    }

}
