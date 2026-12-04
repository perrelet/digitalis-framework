<?php

declare(strict_types=1);

namespace Lattice;

use WP_REST_Request;
use WP_Error;

/**
 * They found themselves standing on the very edge of the Wild Wood. 
 * Rocks and brambles and tree-roots behind them, confusedly heaped and tangled; in front, a great space of quiet fields, hemmed by lines of hedges black on the snow, and, far ahead, a glint of the familiar old river, while the wintry sun hung red and low on the horizon.
 * @api
 * @author Digitalis Web Corp <jamie@digitalis.ca>
 * @copyright 2023 Digitalis Web Corp
 */

class Route extends Registrant {

    use Dependency_Injection;

    protected static $cache_group    = self::class;
    protected static $cache_property = null;

    private static array $unnamed = [];

    /**
     * @link /{$format}/{$namespace}/{$route}       JSON Response.
     * @var ?string      $namespace               The namespace and version, 'my-plugin/v1'. No default: a concrete route declares it.
     * @var ?string      $route                   The endpoint for this route. Null registers nothing, for base classes.
     * @var bool         $wp_query                Whether to emulate a normal WordPress query. Note: $wp isn't reset so repeat `rest_do_request` calls may result in unexpected behaviour. 
     * @var string       $handler                 The handler method name responsible for executing the route's primary application logic.
     * @var bool|string  $view                    The view class to render at the endpoint (view args are inherited from `WP_REST_Request`). Set `false` to turn off and use the `$handler`.
     * @var bool         $require_nonce           Verify the `wp_rest` nonce before the handler runs. CSRF hygiene, not authentication: every logged-out visitor shares one anonymous nonce, so a nonced anonymous route is still an anonymous route; gate with `permission()`.
     * @var array        $definition              Args passed to `register_rest_route`.
     * @var array        $args                    $args['args'] passed to `register_rest_route`.
     */

    protected $namespace     = null;
    protected $route         = null;
    protected $format        = null;
    protected $wp_query      = false;
    protected $handler       = 'handle';
    protected $view          = false; /* View::class */
    protected $require_nonce = false;
    protected $definition    = [];
    protected $args          = [];

    // A path names nothing: plugins share paths and a GET and a POST route share one. Every route stays in the group; a bare one is found by its class, a declared one by its name.
    protected function get_cache_key () : int|string|null {

        return static::class . '#' . $this->instance_index;

    }

    protected function switch_on () : void {

        $this->add_action('rest_api_init', [$this, 'register_route'], 10, 1);

        if ($this->wp_query) $this->add_filter('rest_request_before_callbacks', [$this, 'maybe_set_wp_query_vars'], 10, 3);

        parent::switch_on();

    }

    public function register_route () : void {

        if (is_null($this->get_route())) return;

        if (!$this->has_namespace()) {

            $this->report_namespace();
            return;

        }

        register_rest_route($this->get_namespace(), $this->get_route(), $this->get_definition());

    }

    public function maybe_set_wp_query_vars (mixed $response, array $handler, WP_REST_Request $request) : mixed {

        if (!$this->is_this_route($request)) return $response;

        global $wp;

        $wp->query_posts();
        $wp->handle_404();
        $wp->register_globals();

        return $response;
        
    }

    public function get_namespace () : ?string {

        return $this->namespace;

    }

    private function has_namespace () : bool {

        // WordPress refuses an empty() namespace, so '0' counts as none.
        return !empty(trim((string) $this->get_namespace(), "/ \t\n\r\0\x0B"));

    }

    private function report_namespace () : void {

        self::$unnamed[static::class] = true;

        Strict::report(static::class, 'declares no $namespace, so it is never registered and its URL leads nowhere.', "Declare protected \$namespace = 'my-plugin/v1'.");

    }

    public function get_route () : ?string {

        return $this->route;

    }

    public function get_rest_path () : string {

        // register_route() runs on REST requests only, so a page view building this route's URL reports here.
        if (!is_null($this->get_route()) && !$this->has_namespace() && !isset(self::$unnamed[static::class])) $this->report_namespace();

        return '/' . trim((string) $this->get_namespace(), '/') . '/' . trim((string) $this->get_route(), '/'); // register_rest_route() trims both ends: the server knows no trailing slash

    }

    public function get_view () : mixed {

        return $this->view;

    }

    public function get_handler () : string {

        return $this->handler;

    }

    public function get_require_nonce () : bool|int {

        return $this->require_nonce;

    }

    protected $definition_cache;

    public function get_definition () : array {

        if (is_null($this->definition_cache)) {

            $definition = wp_parse_args($this->definition, [
                'args'                  => $this->get_args(),
                'methods'               => ['GET'],
                'callback'              => [$this, 'callback_wrap'],
                'permission_callback'   => [$this, 'permission_wrap'],
            ]);

            // Core sanitises a typed arg from its schema; an untyped one would otherwise reach the handler raw. Strings only, so a
            // declared default keeps its type (core runs the sanitizer over defaults too).
            foreach ((array) $definition['args'] as $key => $arg) if (is_array($arg) && !isset($arg['type']) && !isset($arg['sanitize_callback'])) $definition['args'][$key]['sanitize_callback'] = [$this, 'sanitize_untyped_arg'];

            $this->definition_cache = $definition;

        }

        return $this->definition_cache;        

    }

    public function get_args () : array {

        return $this->args;

        /* [
            'arg' => [
                'default'           => 1,
                'required'          => true,
                'type'              => 'integer',
                'validate_callback' => [$this, 'validate_arg'],
                'sanitize_callback' => [$this, 'sanitize_arg'],
            ],
            ...
        ]; */

    }

    public function sanitize_untyped_arg (mixed $value) : mixed {

        if (is_array($value)) return array_map([$this, 'sanitize_untyped_arg'], $value);

        return is_string($value) ? sanitize_text_field($value) : $value;

    }

    public function permission (WP_REST_Request $request) : bool|WP_Error {

        return true;

    }

    public function render_view (string $view, array $params) : string {

        $class = Call::get_class_name($view);

        return (string) new $class($params);

    }

    public function handle (WP_REST_Request $request) : mixed {

        return $this->request_inject($request, 'callback');

    }

    public function callback (WP_REST_Request $request) : mixed {

        return $this->respond('Hello ' . static::class);

    }

    public function get_format () : string {

        if ($this->format) return $this->format;
        return $this->get_view() ? 'html' : 'json';

    }

    public function get_url (array $query_params = [], ?bool $nonce = null, ?string $format = null) : string {

        if (is_null($nonce))  $nonce  = (bool) $this->get_require_nonce();
        if (is_null($format)) $format = $this->get_format();

        return REST_URL_Builder::get_instance()->for_route($this, $query_params, $nonce, $format);

    }

    public function add_query_params (string $url, array $query_params = []) : string {

        return add_query_arg($query_params, $url);

    }

    public function nonce_url (string $url) : string {
    
        $url = add_query_arg('_wpnonce', $this->get_nonce(), $url);
        $url = str_replace("%25post_id%25", "%post_id%", $url);

        return $url;
    
    }

    protected $nonce_cache;

    public function get_nonce () : string {

        if (is_null($this->nonce_cache)) $this->nonce_cache = wp_create_nonce('wp_rest');

        return $this->nonce_cache;

    }

    // `$_REQUEST` and `WP_REST_Request::get_param()` both prefer the body, so a `wp_nonce_field()`
    // in a surrounding form shadows the nonce `nonce_url()` puts in the query string.
    public static function collect_nonce_candidates (?WP_REST_Request $request = null) : array {

        $candidates = [
            $_SERVER['HTTP_X_WP_NONCE'] ?? null,
            $_SERVER['HTTP_NONCE']      ?? null,
            $_GET['_wpnonce']           ?? null,
            $_POST['_wpnonce']          ?? null,
        ];

        if ($request) $candidates[] = $request->get_param('_wpnonce');

        $candidates = array_filter($candidates, fn ($nonce) => is_string($nonce) && ($nonce !== ''));

        return array_values(array_unique($candidates));

    }

    // Separate from collection: verification depends on the current user, so callers that
    // authenticate manually must verify after `wp_set_current_user()`.
    public static function find_valid_nonce (array $candidates, string|int $action = 'wp_rest') : ?string {

        foreach ($candidates as $nonce) if (wp_verify_nonce($nonce, $action)) return $nonce;

        return null;

    }

    public function check_nonce (WP_REST_Request $request) : WP_Error|bool {

        $candidates = static::collect_nonce_candidates($request);

        if (!$candidates) return new WP_Error(
            __NAMESPACE__ . '_rest_missing_nonce',
            'Missing the `X-WP-Nonce` or `Nonce` header or the `_wpnonce` parameter. This endpoint requires a valid nonce.',
            ['status' => 401],
        );

        if (!static::find_valid_nonce($candidates)) return new WP_Error(
            __NAMESPACE__ . '_rest_invalid_nonce',
            'Nonce is invalid.',
            ['status' => 403],
        );

        return true;

    }

    public function is_this_route (WP_REST_Request $request) : bool {

        if (is_null($this->get_route())) return false;

        // The server matched the request path against the registered pattern this way (WP_REST_Server::match_request_to_handler); an exact compare never let a regex route match its own request.
        return (bool) preg_match('@^' . $this->get_rest_path() . '$@i', $request->get_route());

    }

    //

    public function permission_wrap (WP_REST_Request $request) : bool|WP_Error {

        return $this->request_inject($request, 'permission');

    }

    // The discovery instrument for the base permission(): a non-GET request a route serves without ever gating it. Nothing throws.
    protected function notice_defaults (WP_REST_Request $request) : void {

        $method = $request->get_method();

        if (in_array($method, ['GET', 'HEAD'], true)) return;

        $clauses = [];

        if ((new \ReflectionMethod($this, 'permission'))->getDeclaringClass()->getName() === self::class) $clauses[] = "handles {$method} with the base permission(), which allows everyone";

        if (!$clauses) return;

        $message = implode('. ', $clauses) . '.';

        _doing_it_wrong(static::class, $message, 'Lattice 1.0');

        // A served REST request suppresses the trigger and only sets an X-WP-DoingItWrong header, so the log line is written here.
        if (defined('REST_REQUEST') && REST_REQUEST && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) error_log('Lattice: ' . static::class . ': ' . $message);

    }

    public function callback_wrap (WP_REST_Request $request) : \WP_REST_Response|WP_Error {

        if (WP_DEBUG) $this->notice_defaults($request);

        if ($this->get_require_nonce()) {

            $nonce_check = $this->check_nonce($request);
            if ($nonce_check instanceof WP_Error) return $nonce_check;

        }

        $handler = $this->get_handler();

        $result = $this->request_inject($request, $handler);
        if ($result instanceof WP_Error) return $this->respond($result);

        if ($view = $this->get_view()) {

            if ($error = View::class_error($view, static::class)) return $this->respond(new WP_Error('view-error', $error));

            $params     = [];
            $definition = $this->get_definition();

            if ($definition['args'] ?? []) foreach ($definition['args'] as $key => $arg) $params[$key] = $request->get_param($key);

            return $this->respond($this->render_view($view, $params));

        }

        return $this->respond($result);

    }
    
    //

    protected function respond (mixed $response) : WP_Error|\WP_REST_Response {

        return rest_ensure_response($response);

    }

    protected function request_inject (WP_REST_Request $request, string $method) : mixed {

        if (!method_exists($this, $method)) return new WP_Error('route-handler-missing', "Handler method '{$method}' does not exist on " . static::class, ['status' => 500]);

        $params = $request->get_params();
        $values = [];

        if ($args = $this->get_args()) foreach ($args as $key => $arg) {
        
            if ((!$class = ($arg['class'] ?? false))) continue;
            if (!isset($params[$key]))                continue;

            if ($value = static::value_inject($class, $params[$key])) {

                $values[$class] = $value;

            } else {

                return new \WP_Error(
                    "missing_resource",
                    "Unable to locate a '{$class}' with '$key' = " . print_r($request->get_params()[$key], true) . ".",
                    [
                        'status' => 404,
                    ]
                );

            }
        
        }

        return static::inject([$this, $method], [$request], $values);
    
    }

    // Strict

    // Falls through to PHP's own errors so a typo is never hidden; strict only adds the get_param() hint. Note is_callable([$route, x]) is now true for any x.
    public function __call (string $name, array $args) : void {

        if ($name === 'get_param') Strict::fail(static::class, 'has no get_param(); the request does.', 'Read $request->get_param() from the WP_REST_Request handed to permission() and the handler.');

        Strict::undefined_method($this, $name);

    }

    public static function strict_audit (string $class) : void {

        $reflection = new \ReflectionClass($class);
        $class      = $reflection->getName();

        foreach (['method', 'methods'] as $prop) {

            if (self::declares_prop($reflection, $class, $prop)) Strict::violation($class, "declares \${$prop}, which Route never reads.", "Move it to \$definition = ['methods' => ...].");

        }

        if (self::declares_prop($reflection, $class, 'version'))               Strict::violation($class, "declares \$version, which Route never reads.", "Put the version in \$namespace: 'my-plugin/v1'.");
        if (self::declares_method($reflection, $class, 'permission_callback')) Strict::violation($class, "defines permission_callback(), which Route never calls; permission_wrap() calls permission().", "Rename it permission(WP_REST_Request \$request).");
        if (self::declares_prop($reflection, $class, 'rest_args'))             Strict::violation($class, "declares \$rest_args, which Route never reads.", "\$definition carries register_rest_route's arguments and \$args its 'args' map.");
        if (self::declares_prop($reflection, $class, 'html_prefix'))           Strict::violation($class, "declares \$html_prefix, which Route never reads.", "HTML is served at wp-html/ once the app loads the 'lattice/html-rest-api' feature; \$format = 'html' then points get_url() there.");

        foreach (['get_params', 'get_rest_args', 'register_api_routes'] as $method) {

            if (self::declares_method($reflection, $class, $method)) Strict::violation($class, "defines {$method}(), which Route never calls, so nothing it returns reaches register_rest_route().", "Route registers itself from protected \$args (register_rest_route's 'args' map; override public get_args() when computed) and \$definition.");

        }

    }

    protected static function declares_prop (\ReflectionClass $reflection, string $class, string $name) : bool {

        return $reflection->hasProperty($name) && ($reflection->getProperty($name)->getDeclaringClass()->name === $class);

    }

    protected static function declares_method (\ReflectionClass $reflection, string $class, string $name) : bool {

        return $reflection->hasMethod($name) && ($reflection->getMethod($name)->getDeclaringClass()->name === $class);

    }

}
