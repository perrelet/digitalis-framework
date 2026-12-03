<?php

declare(strict_types=1);

namespace Lattice;

use WP_REST_Request;
use WP_REST_Response;

class HTML_REST_API extends Feature {

    protected $rest_prefix = 'wp-html';

    protected $url_builder;

    public function run () : void {

        include 'html-rest-url.class.php';

        $this->url_builder = new HTML_REST_URL($this->rest_prefix);

        REST_URL_Builder::get_instance()->register_format('html', function (Route $route) {
            return $this->url_builder->get_url($route->get_rest_path());
        });
    
        $this->add_action('init', [$this, 'add_rewrite_rules'], 10, 1);
        $this->add_filter('rest_authentication_errors', [$this, 'rest_authentication_errors'], 5, 1);
        $this->add_filter('rest_pre_serve_request', [$this, 'rest_pre_serve_request'], 10, 4);

    }

    protected function get_rewrite_regex () : string {
    
        return '^' . preg_quote($this->rest_prefix, '#') . '/(.*)?';
    
    }

    public function add_rewrite_rules () : void {
    
        add_rewrite_rule(
            $this->get_rewrite_regex(),
            'index.php?rest_route=/$matches[1]',
            'top'
        );
    
    }

    public function rest_authentication_errors ($result) : mixed {

        if (!empty($result))             return $result;
        if (!$this->is_html_rest_path()) return $result;

        // Core cookie auth does reach wp-html/: the logged_in cookie (path /) validates on determine_current_user and
        // rest_cookie_check_errors then demands the nonce, downgrading to anonymous without it. This path exists to
        // accept the `Nonce` header, to pass when any candidate is valid where core fails on the first stale one,
        // and to keep the verdict ahead of core so error responses stay text/plain. It never authenticates without a valid nonce.

        $candidates = Route::collect_nonce_candidates();
        if (!$candidates) return $result;

        $user_id = wp_validate_logged_in_cookie(false);
        if (!$user_id) return $result;

        wp_set_current_user($user_id);

        if (!Route::find_valid_nonce($candidates)) {
            return new \WP_Error('rest_cookie_invalid_nonce', __('Cookie check failed', 'default'), ['status' => 403]);
        }

        return true;

    }

    protected function get_base_path () : string {

        // Mirrors add_rewrite_rules(): patterns are relative to the home path, so on a
        // subdirectory install the prefix does not sit at the root.

        $home = (string) (wp_parse_url(home_url('/'), PHP_URL_PATH) ?: '/');

        return rtrim($home, '/') . '/' . trim($this->rest_prefix, '/') . '/';

    }

    protected function is_html_rest_path (): bool {

        $path = (string) (wp_parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '');

        return str_starts_with('/' . ltrim($path, '/'), $this->get_base_path());

    }

    public function rest_pre_serve_request ($served, $result, $request, $wp_rest_server) : mixed {

        if ($served || !$this->is_html_rest_path()) return $served;

        if (is_wp_error($result)) {

            $data   = $result->get_error_data();
            $status = (int) (is_array($data) ? ($data['status'] ?? 0) : 0);

            if ($status < 400) $status = 500;

            status_header($status);
            header('Content-Type: text/plain; charset=UTF-8');

            echo $result->get_error_message();
            return true;

        }

        if ($result instanceof WP_REST_Response) {

            $status  = $result->get_status();
            $headers = $result->get_headers();
            $body    = $result->get_data();

            if ($result->is_error()) {

                $message = '';

                if (is_array($body) && isset($body['message']) && is_string($body['message'])) {
                    $message = $body['message'];
                } elseif (is_string($body)) {
                    $message = $body;
                } else {
                    $message = 'Request failed.';
                }

                status_header($status);
                header('Content-Type: text/plain; charset=UTF-8');
                echo $message;
                return true;

            }

        } else {

            $status  = 200;
            $headers = [];
            $body    = $result;
    
        }

        if ($body instanceof View) $body = (string) $body;

        status_header($status);

        if (!isset($headers['Content-Type'])) $headers['Content-Type'] = 'text/html; charset=UTF-8';

        foreach ($headers as $name => $value) header($name . ': ' . $value);

        if (is_string($body) || is_numeric($body) || is_null($body)) {

            echo (string) $body;
            return true;

        }

        header('Content-Type: text/plain; charset=UTF-8', true);
        echo 'HTML REST endpoints must return a string body.';
        return true;

    }

    public function get_path (string $path = '') : string {

        return $this->url_builder->get_path($path);

    }

    public function get_url (string $path = '', ?int $blog_id = null, string $scheme = 'rest') : string {

        return $this->url_builder->get_url($path, $blog_id, $scheme);

    }

}