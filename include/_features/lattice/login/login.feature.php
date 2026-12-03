<?php

declare(strict_types=1);

namespace Lattice;

use WP_User;

// docs/FORMS.md, "Signing in"
class Lattice_Login extends Feature {

    protected static $requires = ['lattice/human-check'];

    protected $id = 'login';

    protected $human_check         = 'login';
    protected $redirect            = null;
    protected $login_url           = null;
    protected $lost_password_url   = null;
    protected $reset_url           = null;
    protected $min_password_length = 10;

    protected $sending = false;

    // Here, not at the top: load_feature() includes this file before its requirements.
    public function run () : void {

        foreach (['login-route.abstract', 'sign-in-route.form-route', 'lost-password-route.form-route', 'reset-password-route.form-route', 'login-form.form', 'lost-password-form.form', 'reset-password-form.form'] as $file) require_once __DIR__ . "/{$file}.php";

        Sign_In_Route::get_instance();
        Lost_Password_Route::get_instance();
        Reset_Password_Route::get_instance();

    }

    public function get_hooks () : array {

        return [
            'lattice.forms.htmx'        => 'refuse_htmx',
            'template_redirect'         => ['land_reset', 0],
            'retrieve_password_message' => ['swap_reset_message', PHP_INT_MAX],
        ];

    }

    // Config

    public function get_human_check () : ?string {

        return $this->human_check ? (string) $this->human_check : null;

    }

    public function get_min_password_length () : int {

        return max(1, (int) $this->min_password_length);

    }

    // load() runs before $wp_rewrite exists, so URL options may be callables, resolved here.
    protected function resolve_url ($value, string $fallback) : string {

        if (is_callable($value)) $value = call_user_func($value);

        return (is_string($value) && ($value !== '')) ? $value : $fallback;

    }

    public function get_redirect_url () : string {

        return $this->resolve_url($this->redirect, home_url('/'));

    }

    public function get_login_url () : string {

        return $this->resolve_url($this->login_url, wp_login_url());

    }

    public function get_lost_password_url () : ?string {

        if ($this->lost_password_url === false) return null;

        return $this->resolve_url($this->lost_password_url, wp_lostpassword_url());

    }

    public function get_reset_url () : string {

        return $this->resolve_url($this->reset_url, $this->get_lost_password_url() ?? wp_lostpassword_url());

    }

    public function resolve_redirect (string $target) : string {

        return wp_validate_redirect($target, $this->get_redirect_url()) ?: $this->get_redirect_url();

    }

    // Forms

    public function refuse_htmx ($enabled, $form) : mixed {

        return ($form instanceof Login_Form || $form instanceof Lost_Password_Form || $form instanceof Reset_Password_Form) ? false : $enabled;

    }

    // Reset

    public function get_reset_link (string $key, string $user_login) : string {

        return add_query_arg(['reset-login' => rawurlencode($user_login), 'reset-key' => rawurlencode($key)], $this->get_reset_url());

    }

    // Asks core, so its checks and hooks run; swap_reset_message() points its link here.
    public function send_reset_link (WP_User $wp_user) : bool|\WP_Error {

        $this->sending = true;

        try {

            return retrieve_password($wp_user->user_login);

        } finally {

            $this->sending = false;

        }

    }

    // The first point with a key: core's send_retrieve_password_email runs before it exists. An empty message sends nothing.
    public function swap_reset_message ($message, $key, $user_login, $wp_user) : mixed {

        if (!$this->sending) return $message;

        $core = network_site_url('wp-login.php?login=' . rawurlencode($user_login) . "&key={$key}&action=rp", 'login');

        // wp-login.php fires no template_redirect, so land_reset() could never take our link there.
        $link = $this->has_reset_page() ? $this->get_reset_link((string) $key, (string) $user_login) : $core;

        if (apply_filters('lattice.login.send_reset', false, $wp_user, $link, $key)) return '';

        return str_replace($core, $link, $message);

    }

    public function has_reset_page () : bool {

        return !str_ends_with((string) wp_parse_url($this->get_reset_url(), PHP_URL_PATH), 'wp-login.php');

    }

    public function get_reset_cookie_name () : string {

        return 'wp-resetpass-' . COOKIEHASH;

    }

    // Woo's shape, id:key, so a link Woo's own handler landed works too.
    public function get_reset_user () : ?WP_User {

        $cookie = (string) wp_unslash($_COOKIE[$this->get_reset_cookie_name()] ?? '');

        if (!preg_match('/^(\d+):(.+)$/', $cookie, $parts)) return null;

        if (!$wp_user = get_user_by('id', (int) $parts[1])) return null;

        $checked = check_password_reset_key($parts[2], $wp_user->user_login);

        return ($checked instanceof WP_User) ? $checked : null;

    }

    public function set_reset_cookie (string $value) : void {

        $path = (string) (wp_parse_url($this->get_reset_url(), PHP_URL_PATH) ?: '/');

        setcookie($this->get_reset_cookie_name(), $value, 0, $path, COOKIE_DOMAIN, is_ssl(), true);
        $_COOKIE[$this->get_reset_cookie_name()] = $value;

    }

    public function clear_reset_cookie () : void {

        $path = (string) (wp_parse_url($this->get_reset_url(), PHP_URL_PATH) ?: '/');

        setcookie($this->get_reset_cookie_name(), ' ', time() - YEAR_IN_SECONDS, $path, COOKIE_DOMAIN, is_ssl(), true);
        unset($_COOKIE[$this->get_reset_cookie_name()]);

    }

    // The key leaves the address before anything draws, so no history or Referer keeps it.
    public function land_reset () : void {

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') return;

        if ($link = $this->find_reset_link()) {

            [$user_login, $key] = $link;

            if (is_user_logged_in()) {

                wp_safe_redirect(remove_query_arg(['reset-login', 'reset-key', 'reset-expired', 'wp_lang', 'key', 'id', 'login']));
                $this->end_request();

            }

            $wp_user = check_password_reset_key($key, $user_login);
            $url     = remove_query_arg(['reset-login', 'reset-key', 'reset-expired', 'wp_lang', 'key', 'id', 'login']);

            if ($wp_user instanceof WP_User) {

                $this->set_reset_cookie("{$wp_user->ID}:{$key}");

            } else {

                $this->clear_reset_cookie();
                $url = add_query_arg('reset-expired', '1', $url);

            }

            nocache_headers();
            wp_safe_redirect($url);
            $this->end_request();

        }

        if (!isset($_COOKIE[$this->get_reset_cookie_name()]) || isset($_GET['reset-expired']) || $this->get_reset_user()) return;

        $this->clear_reset_cookie();
        wp_safe_redirect(add_query_arg('reset-expired', '1'));
        $this->end_request();

    }

    // Woo's shape (key with id or login) only on the reset page, as `key` is a common name; Woo's own handler runs later, at 10.
    protected function find_reset_link () : ?array {

        $get = wp_unslash($_GET);

        if (is_string($get['reset-login'] ?? null) && is_string($get['reset-key'] ?? null)) return [sanitize_user($get['reset-login']), $get['reset-key']];

        if (!is_string($get['key'] ?? null) || !$this->is_reset_page()) return null;

        if (is_string($get['login'] ?? null)) return [sanitize_user($get['login']), $get['key']];

        if (is_numeric($get['id'] ?? null) && ($wp_user = get_user_by('id', (int) $get['id']))) return [$wp_user->user_login, $get['key']];

        return null;

    }

    protected function is_reset_page () : bool {

        $here = (string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);

        return untrailingslashit($here) === untrailingslashit((string) wp_parse_url($this->get_reset_url(), PHP_URL_PATH));

    }

    protected function end_request () : void {

        exit;

    }

}
