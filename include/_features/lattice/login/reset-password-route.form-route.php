<?php

declare(strict_types=1);

namespace Lattice;

use WP_Error;
use WP_REST_Request;

class Reset_Password_Route extends Login_Route {

    protected $route = 'reset-password';

    public function get_args () : array {

        $min = Lattice_Login::get_instance()->get_min_password_length();

        return [
            'pass1' => ['type' => 'string', 'required' => true, 'minLength' => $min, 'messages' => ['missing' => __('Please choose a new password.', 'lattice'), 'rest_too_short' => sprintf(_n('Please use at least %d character.', 'Please use at least %d characters.', $min, 'lattice'), $min)]],
        ];

    }

    public function callback (WP_REST_Request $request) : mixed {

        $login = Lattice_Login::get_instance();

        if (!$wp_user = $login->get_reset_user()) return $this->redirect(add_query_arg('reset-expired', '1', $login->get_reset_url()));

        $errors = new WP_Error();

        // Core's hook for password policies, fired by wp-login.php and WooCommerce before reset_password().
        do_action('validate_password_reset', $errors, $wp_user);

        if ($errors->has_errors()) return new WP_Error('lattice_reset_refused', $errors->get_error_message(), ['status' => 400, 'params' => ['pass1' => preg_replace('/^Error:\s*/i', '', wp_strip_all_tags($errors->get_error_message()))]]);

        reset_password($wp_user, (string) $request->get_param('pass1'));
        $login->clear_reset_cookie();

        return $this->redirect(add_query_arg('lattice-password-reset', '1', $login->get_login_url()));

    }

}
