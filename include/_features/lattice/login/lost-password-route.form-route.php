<?php

declare(strict_types=1);

namespace Lattice;

use WP_REST_Request;

class Lost_Password_Route extends Login_Route {

    protected $route = 'lost-password';

    public function get_args () : array {

        return $this->add_human_check([
            'user_login' => ['type' => 'string', 'required' => true, 'messages' => ['missing' => __('Please enter your email.', 'lattice')]],
        ]);

    }

    // One answer whether or not the account exists.
    public function callback (WP_REST_Request $request) : mixed {

        $user_login = trim((string) $request->get_param('user_login'));
        $wp_user    = get_user_by('email', $user_login) ?: get_user_by('login', $user_login);

        if ($wp_user && is_wp_error($sent = Lattice_Login::get_instance()->send_reset_link($wp_user))) error_log("Lattice login: reset link for user {$wp_user->ID} not sent: " . $sent->get_error_code());

        return "<p class='form-status' role='status'>" . esc_html__('If that email has an account, a link to reset its password is on its way. It works for 24 hours.', 'lattice') . '</p>';

    }

}
