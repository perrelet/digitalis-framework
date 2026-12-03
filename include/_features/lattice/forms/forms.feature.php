<?php

declare(strict_types=1);

namespace Lattice;

use Lattice\Component\Field_Group;
use Lattice\Field\Checkbox;
use Lattice\Field\Checkbox_Group;
use Lattice\Field\Hidden;
use Lattice\Field\Input;
use Lattice\Field\Number;
use Lattice\Field\Radio;
use Lattice\Field\Select;
use Lattice\Field\Textarea;
use WP_REST_Request;
use WP_REST_Response;

require_once __DIR__ . '/form-rules.utility.php';
require_once __DIR__ . '/form-route.route.php';
require_once __DIR__ . '/form-summary.view.php';

// docs/FORMS.md
class Lattice_Forms extends Feature {

    const FIELD = '_lattice_form';

    const REQUIRABLE = [Input::class, Textarea::class, Select::class, Checkbox::class, Radio::class];
    const NOT_REQUIRABLE = [Checkbox_Group::class, Hidden::class];

    protected $id = 'forms';

    protected $body;
    protected $kept;
    protected $results = [];

    public function get_hooks () : array {

        return [
            'do_parse_request'      => ['set_aside_post', 0],
            'parse_request'         => ['restore_rest_post', 0],
            'template_redirect'     => ['dispatch_post', 1],
            'lattice.form.params'   => 'bind_form',
        ];

    }

    // Before parse_request, so a field named `s` never becomes a query.
    public function set_aside_post ($parse) : mixed {

        if ((($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') || !isset($_POST[static::FIELD])) return $parse;

        $this->body = wp_unslash($_POST);
        $this->kept = [$_POST, $_REQUEST];

        $_POST    = [];
        $_REQUEST = $_GET;

        return $parse;

    }

    public function restore_rest_post ($wp) : void {

        if (!$this->body || empty($wp->query_vars['rest_route'])) return;

        [$_POST, $_REQUEST] = $this->kept;
        $this->body = $this->kept = null;

    }

    public function dispatch_post () : void {

        if (!$this->body) return;

        [$path, $id] = $this->parse_target((string) ($this->body[static::FIELD] ?? ''));

        if (!$path) return;

        $params = $this->match_form_route($path);

        if (is_null($params) && ($mapped = $this->map_old_target($path)) && !is_null($params = $this->match_form_route($mapped))) {

            error_log("Lattice: a form posted to the pre-1.0 target {$path} was handled at {$mapped}.");
            $path = $mapped;

        }

        if (is_null($params)) return;

        nocache_headers();

        $user     = get_current_user_id();
        $nonces   = array_filter([$this->body['_wpnonce'] ?? null, $_SERVER['HTTP_X_WP_NONCE'] ?? null], 'is_string');
        $switched = $user && !Route::find_valid_nonce($nonces);

        if ($switched) wp_set_current_user(0);

        try {

            $request = new WP_REST_Request('POST', $path);
            $request->set_body_params($this->body);
            $request->set_url_params($params);

            $response = rest_do_request($request);

        } finally {

            if ($switched) wp_set_current_user($user);

        }

        $this->keep_answer($id, $response);

    }

    protected function parse_target (string $target) : array {

        [$path, $id] = array_pad(explode('#', $target, 2), 2, '');

        $path = '/' . ltrim($path, '/');
        $id   = preg_replace('/[^A-Za-z0-9_-]/', '', $id);

        return ($id && ($path !== '/')) ? [$path, $id] : [null, null];

    }

    // A page rendered before 1.0, cached or left open over the deploy, still posts to Route's old default namespace.
    private function map_old_target (string $path) : ?string {

        return str_starts_with($path, '/digitalis/v1/') ? '/lattice-forms/v1/' . substr($path, strlen('/digitalis/v1/')) : null;

    }

    // Only form routes can be reached.
    protected function match_form_route (string $path) : ?array {

        foreach (rest_get_server()->get_routes() as $route => $handlers) {

            if (!preg_match('@^' . $route . '$@i', $path, $matches)) continue;

            foreach ($handlers as $handler) {

                $callback = $handler['callback'] ?? null;

                if (is_array($callback) && ($callback[0] instanceof Form_Route) && ($callback[1] === 'callback_wrap') && !empty($handler['methods']['POST'])) return array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);

            }

            return null;

        }

        return null;

    }

    protected function keep_answer (string $id, WP_REST_Response $response) : void {

        $data = $response->get_data();

        if ($url = $response->get_headers()[Form_Route::REDIRECT_HEADER] ?? null) {

            if (!empty($_SERVER['HTTP_HX_REQUEST'])) {

                status_header(200);
                header('HX-Redirect: ' . esc_url_raw($url));

            } else {

                wp_redirect($url, 303);

            }

            $this->end_request();

        }

        if ($response->is_error()) {

            $error = $response->as_error();
            $about = (array) $error->get_error_data();

            // Its message alone: a form to send again would only be refused again.
            if ($error->get_error_code() === Form_Route::UNAVAILABLE) {

                $this->results[$id] = ['markup' => "<p class='form-unavailable' role='status'>" . esc_html($error->get_error_message()) . '</p>'];
                return;

            }

            $this->results[$id] = [
                'message'  => $error->get_error_message(),
                'problems' => (array) ($about['params'] ?? []),
                'values'   => empty($about['permission']) ? $this->body : [],
            ];

            return;

        }

        if (is_string($data)) {

            $this->results[$id] = ['markup' => $data];
            return;

        }

        _doing_it_wrong(__METHOD__, 'A Form_Route answers redirect(), markup or a View.', '');

        $this->results[$id] = [];

    }

    protected function end_request () : void {

        exit;

    }

    public function get_result (string $id) : ?array {

        return $this->results[$id] ?? null;

    }

    public function bind_form ($p, $form) : mixed {

        if (empty($p['route'])) return $p;

        $route = is_object($p['route']) ? $p['route'] : (class_exists($p['route']) ? $p['route']::get_instance() : null);

        if (!($route instanceof Form_Route)) {

            _doing_it_wrong(get_class($form), 'A form\'s route must be a Form_Route.', '');
            return $p;

        }

        if (empty($p['id'])) {

            _doing_it_wrong(get_class($form), 'A form with a route needs a stable id.', '');
            return $p;

        }

        $id      = (string) $p['id'];
        $path    = $route->get_path((array) ($p['route_params'] ?? []));
        $request = $route->make_request($path);
        $rules   = $route->get_rules($request);
        $result  = $this->get_result($id);
        $page    = add_query_arg([]);

        $fields = (array) $p['fields'];

        $p['field_params'] = $this->merge_params($this->get_field_params($id, $rules, $fields, $result), (array) ($p['field_params'] ?? []));

        // A held answer is always drawn, so a refusal is never swallowed.
        if (!$result && ($p['unavailable'] = $route->find_unavailable_reason($request))) return $p;

        $p['method']                         = 'post';
        $p['action']                         = $page;
        $p['attributes']['data-lattice-form'] = $id;

        if (apply_filters('lattice.forms.htmx', wp_script_is('htmx', 'enqueued') || wp_script_is('htmx', 'done'), $form)) $p['attributes'] += [
            'hx-post'   => $page,
            'hx-select' => "#{$id}",
            'hx-target' => 'this',
            'hx-swap'   => 'outerHTML',
        ];

        $before = [new Hidden(['name' => static::FIELD, 'value' => ltrim($path, '/') . "#{$id}", 'id' => "{$id}-target", 'wrap' => false])];

        if (is_user_logged_in()) $before[] = new Hidden(['name' => '_wpnonce', 'value' => wp_create_nonce('wp_rest'), 'id' => "{$id}-nonce", 'wrap' => false]);

        if ($result) {

            if (isset($result['markup'])) $fields = [new Component(['tag' => 'div', 'classes' => ['form-answer'], 'content' => $result['markup']])];
            elseif ($summary = $this->make_summary($id, $result, $rules)) array_unshift($before, $summary);

        }

        $p['fields'] = array_merge($before, $fields);

        return $p;

    }

    protected function get_field_params (string $id, array $rules, array $fields, ?array $result) : array {

        $params = [];
        $first  = true;

        foreach ($rules as $name => $rule) {

            $class = $this->find_field_class($name, $fields);
            $param = ['id' => "{$id}-{$name}"];

            if (!empty($rule['when'])) $param['condition'] = array_values($rule['when']);

            if (!empty($rule['field_params'])) $param = array_merge($param, (array) $rule['field_params']);

            if ($class) $param = array_merge($param, $this->get_browser_params($class, $rule));

            if ($class && (is_a($class, Checkbox::class, true) || is_a($class, Checkbox_Group::class, true))) $param['null_value'] = null;

            if ($result && !isset($result['markup'])) {

                if (array_key_exists('values', $result)) $param['value'] = $result['values'][$name] ?? ((($rule['type'] ?? '') === 'array') ? [] : '');

                if (isset($result['problems'][$name])) {

                    $param['error'] = $result['problems'][$name];

                    if ($first) $param['attributes']['autofocus'] = 'autofocus';
                    $first = false;

                }

            }

            $params[$name] = $param;

        }

        return $params;

    }

    // No pattern: PCRE and JavaScript differ.
    protected function get_browser_params (string $class, array $rule) : array {

        $params = [];

        if (!empty($rule['required']) && empty($rule['when']) && $this->is_requirable($class)) $params['required'] = true;

        if (($rule['format'] ?? '') === 'email' && (is_a($class, Input::class, true)) && $this->get_default_type($class) === 'text') $params['type'] = 'email';

        if (isset($rule['maxLength'])) $params['attributes']['maxlength'] = (int) $rule['maxLength'];
        if (isset($rule['minLength'])) $params['attributes']['minlength'] = (int) $rule['minLength'];

        if (is_a($class, Number::class, true)) {

            if (isset($rule['minimum'])) $params['min'] = $rule['minimum'];
            if (isset($rule['maximum'])) $params['max'] = $rule['maximum'];

        }

        return $params;

    }

    protected function is_requirable (string $class) : bool {

        if ($this->is_unfocusable($class)) return false;

        foreach (static::NOT_REQUIRABLE as $not) if (is_a($class, $not, true)) return false;
        foreach (static::REQUIRABLE as $can)     if (is_a($class, $can, true)) return true;

        return false;

    }

    // Hides its native control, which the browser can't focus.
    protected function is_unfocusable (string $class) : bool {

        return in_array($class, apply_filters('lattice.forms.unfocusable', ['Lattice\\Field\\Select_Nice', 'Lattice\\Field\\Date_Picker', 'Lattice\\Field\\Date_Range']), true);

    }

    protected function get_default_type (string $class) : string {

        return (string) ($class::get_defaults()['type'] ?? 'text');

    }

    protected function find_field_class (string $name, array $fields) : ?string {

        foreach ($fields as $field) {

            if (!($field instanceof View)) continue;

            $class = get_class($field);

            if (is_a($class, Field_Group::class, true)) {

                if ($found = $this->find_field_class($name, (array) ($field['fields'] ?? []))) return $found;
                continue;

            }

            if (rtrim((string) ($field['name'] ?? ''), '[]') === $name) return $class;

        }

        return null;

    }

    protected function make_summary (string $id, array $result, array $rules) : ?View {

        $problems = (array) ($result['problems'] ?? []);

        if (!$problems && empty($result['message'])) return null;

        $links = [];
        foreach (array_keys($problems) as $name) if (isset($rules[$name])) $links[$name] = "{$id}-{$name}";

        return new Form_Summary([
            'message'  => $problems ? __('Please check the answers marked below.', 'lattice') : $result['message'],
            'problems' => $problems,
            'links'    => $links,
        ]);

    }

    protected function merge_params (array $ours, array $theirs) : array {

        foreach ($theirs as $name => $param) $ours[$name] = array_merge($ours[$name] ?? [], (array) $param);

        return $ours;

    }

}
