<?php

declare(strict_types=1);

namespace Lattice;

class Visitor extends Service {

    protected $user;
    protected $ip = []; // one answer per get_ip() mode: the forwarded headers are read only when asked

    protected $cookie_prefix       = 'lattice_';
    protected $default_cookie_ttl  = MONTH_IN_SECONDS;

    public function __construct () {
    
        $this->user = User::get_instance();
    
    }

    // Identity

    public function get_user () : ?User {
    
        return $this->user;
    
    }

    public function is_logged_in () : bool {
    
        return $this->user !== null;
    
    }

    public function get_user_id () : ?int {
    
        return $this->is_logged_in() ? $this->user->get_id() : null;
    
    }

    public function get_session_id () : string {

        $name = $this->get_cookie_prefix() . 'sid';

        if (is_string($_COOKIE[$name] ?? null) && preg_match('/^[0-9a-f]{32}$/', $_COOKIE[$name])) return $_COOKIE[$name];

        $id = bin2hex(random_bytes(16));
        $this->set_cookie('sid', $id, 'day', ['path' => COOKIEPATH, 'domain' => (string) COOKIE_DOMAIN, 'httponly' => true]);
        return $id;
    
    }

    public function get_id () : int|string {

        return $this->is_logged_in() ? $this->get_user_id() : $this->get_session_id();

    }

    public function get_identity_hash ($salt = 'visitor_identity') : string {

        $entropy = [
            $this->get_session_id(),
            $this->get_ip(false), 
            $_SERVER['HTTP_USER_AGENT'] ?? '',
            $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '',
        ];

        if ($salt) $entropy[] = wp_salt($salt);

        return substr(hash('sha256', implode('|', $entropy)), 0, 32);

    }

    // Cookie

    public function get_cookie_prefix () : string {
    
        return $this->cookie_prefix;
    
    }

    public function set_cookie_prefix ($cookie_prefix) : static {
    
        $this->cookie_prefix = $cookie_prefix;
        return $this;
    
    }

    public function get_default_cookie_ttl () : int|string|null {
    
        return $this->default_cookie_ttl;
    
    }

    public function set_default_cookie_ttl ($ttl) : static {
    
        $this->default_cookie_ttl = $ttl;
        return $this;
    
    }

    protected function get_cookie_args ($ttl = null, $args = []) : array {

        if (is_null($ttl)) $ttl = $this->get_default_cookie_ttl();

        $ttl = match ($ttl) {
            null    => MONTH_IN_SECONDS,
            'hour'  => HOUR_IN_SECONDS,
            'day'   => DAY_IN_SECONDS,
            'week'  => WEEK_IN_SECONDS,
            'month' => MONTH_IN_SECONDS,
            'year'  => YEAR_IN_SECONDS,
            default => (int) $ttl,
        };
    
        $args = wp_parse_args($args, [
            'expires'  => time() + $ttl,
            'path'     => '/',
            'domain'   => null,
            'secure'   => is_ssl(),
            'httponly' => false,
            'samesite' => 'Lax',
        ]);

        $args['samesite'] = ucfirst(strtolower((string) $args['samesite']));
        if (!in_array($args['samesite'], ['Lax', 'Strict', 'None'], true)) $args['samesite'] = 'Lax';
        if ($args['samesite'] === 'None') $args['secure'] = true;

        return $args;
    
    }

    // Cookies are UI state: unsigned, and the browser may rewrite them. Nothing that authorises may trust one.
    public function set_cookie ($key, $value, $ttl = null, $args = []) : static {

        $name  = $this->get_cookie_prefix() . $key;
        $value = !is_scalar($value) ? (wp_json_encode($value) ?: '') : (string) $value;
        $args  = $this->get_cookie_args($ttl, $args);

        setcookie($name, $value, $args);
        $_COOKIE[$name] = $value;

        return $this;

    }

    public function set_cookie_js ($key, $value, $ttl = null, $args = [], $defer = true) : void {

        $name  = $this->get_cookie_prefix() . $key;
        $value = (string) (!is_scalar($value) ? wp_json_encode($value) : $value);
        $args  = $this->get_cookie_args($ttl, $args);

        $args['expires'] = gmdate('D, d M Y H:i:s T', (int) $args['expires']);

        $cookie_parts = [];
        $cookie_parts[] = "{$name}=" . rawurlencode($value);
        if ($args['secure']) $cookie_parts[] = 'Secure';
        unset($args['secure']);
        foreach ($args as $key => $value) if (!empty($value)) $cookie_parts[] = "{$key}={$value}";

        $cookie_js = json_encode(implode('; ', $cookie_parts));

        $script = "<script>(function(){ try { document.cookie = {$cookie_js}; } catch(e) {} })();</script>";

        if ($defer && function_exists('add_action')) {

            add_action('wp_footer', fn() => print $script, 99);

        } else {
    
            echo $script;

        }

    }

    public function ensure_cookie ($key, $value, $ttl = null, $args = [], $defer = false) : ?static {

        if (headers_sent() || $defer) {

            $this->set_cookie_js($key, $value, $ttl, $args, $defer || (did_action('wp_head') && !did_action('wp_footer')));
            return null;

        } else {

            return $this->set_cookie($key, $value, $ttl, $args);

        }

    }

    public function get_cookie ($key, $default = null, $decode_json = true) : mixed {

        $name = $this->get_cookie_prefix() . $key;

        if (!isset($_COOKIE[$name])) return $default;

        $raw = stripslashes($_COOKIE[$name]);

        if ($decode_json) {

            $decoded = json_decode($raw, true);
            if (json_last_error() === JSON_ERROR_NONE) return $decoded;

        }

        return $raw;

    }

    public function forget_cookie ($key, $args = []) : static {

        $name = $this->get_cookie_prefix() . $key;

        $args = wp_parse_args($args, [
            'expires'  => time() - 3600,
            'path'     => '/',
            'secure'   => is_ssl(),
            'httponly' => false,
            'samesite' => 'Lax',
        ]);

        setcookie($name, '', $args);
        unset($_COOKIE[$name]);

        // A cookie a 0.x copy set under the old default prefix is withdrawn with its 1.0 name.
        if ($this->get_cookie_prefix() === 'lattice_') setcookie('digitalis_' . $key, '', $args);

        return $this;

    }

    // Network

    public function get_ip ($deep_detect = true) : string {

        $mode = $deep_detect ? 1 : 0;

        if (!isset($this->ip[$mode])) {

            $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

            // A forwarded header is only the proxy's word, so it counts only when REMOTE_ADDR is a proxy we trust.
            if ($deep_detect && $this->is_trusted_proxy($ip) && ($forwarded = $this->get_forwarded_ip())) $ip = $forwarded;

            $this->ip[$mode] = $ip ?: '0.0.0.0';

        }

        return $this->ip[$mode];

    }

    // The rightmost X-Forwarded-For hop that is not itself a trusted proxy: the leftmost is whatever the client sent, and
    // every proxy (Cloudflare included) appends the address it saw. A chain of trusted hops only is a LAN client behind a
    // local proxy, so its leftmost hop answers. CF-Connecting-IP is not read: a plain proxy passes a forged one through.
    protected function get_forwarded_ip (): ?string {

        $hops = array_values(array_filter(array_map('trim', explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))), fn($hop) => filter_var($hop, FILTER_VALIDATE_IP) !== false));

        foreach (array_reverse($hops) as $hop) if (!$this->is_trusted_proxy($hop)) return $hop;

        if ($hops) return $hops[0];

        $client = trim((string) ($_SERVER['HTTP_CLIENT_IP'] ?? ''));
        return filter_var($client, FILTER_VALIDATE_IP) ? $client : null;

    }

    public function is_trusted_proxy (string $ip): bool {

        if (!filter_var($ip, FILTER_VALIDATE_IP)) return false;

        foreach ($this->get_trusted_proxies() as $range) if (self::ip_in_range($ip, (string) $range)) return true;

        return false;

    }

    // Cloudflare's published ranges (cloudflare.com/ips) plus loopback and the private networks a reverse proxy on the box or
    // the LAN answers from. Filter `lattice.visitor.trusted_proxies` to add a host's own proxies.
    public function get_trusted_proxies (): array {

        return (array) apply_filters('lattice.visitor.trusted_proxies', [
            '127.0.0.0/8', '::1/128', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', 'fc00::/7',
            '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
            '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
            '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
            '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
        ]);

    }

    public static function ip_in_range (string $ip, string $range): bool {

        $parts  = explode('/', $range, 2);
        $ip_bin = self::ip_bytes($ip);
        $net    = self::ip_bytes($parts[0]);

        if ($ip_bin === false || $net === false || strlen($ip_bin) !== strlen($net)) return false;
        if (isset($parts[1]) && !ctype_digit($parts[1])) return false; // a malformed prefix must not read as /0

        $bits  = min(isset($parts[1]) ? (int) $parts[1] : strlen($net) * 8, strlen($net) * 8);
        $bytes = intdiv($bits, 8);
        $rest  = $bits % 8;

        if (substr($ip_bin, 0, $bytes) !== substr($net, 0, $bytes)) return false;
        if (!$rest) return true;

        $mask = 0xFF & (0xFF << (8 - $rest));

        return (ord($ip_bin[$bytes]) & $mask) === (ord($net[$bytes]) & $mask);

    }

    // Packed bytes, with an IPv4-mapped IPv6 address (::ffff:a.b.c.d) reduced to its four IPv4 bytes.
    protected static function ip_bytes (string $ip): string|false {

        $bin = inet_pton($ip);

        if ($bin !== false && strlen($bin) === 16 && substr($bin, 0, 12) === "\0\0\0\0\0\0\0\0\0\0\xff\xff") return substr($bin, 12);

        return $bin;

    }

    public function get_protocol () : string {

        if (
            (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') ||
            (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443) ||
            (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') ||
            (!empty($_SERVER['HTTP_CF_VISITOR']) && str_contains($_SERVER['HTTP_CF_VISITOR'], '"scheme":"https"'))
        ) {
            return 'https';
        }

        return 'http';

    }

    public function get_host () : ?string {

        if (!isset($_SERVER['HTTP_HOST'])) return null;

        $host = strtolower(trim($_SERVER['HTTP_HOST']));
        return preg_replace('/:\d+$/', '', $host);

    }

    public function get_request_uri () : mixed {

        return $_SERVER['REQUEST_URI'] ?? '/';

    }

    public function get_request_path () : mixed {

        return parse_url($this->get_request_uri(), PHP_URL_PATH) ?: '/';

    }

    public function get_user_agent () : mixed {

        return $_SERVER['HTTP_USER_AGENT'] ?? null;

    }

    public function get_referer ($validated = true) : ?string {

        if (!$ref = $_SERVER['HTTP_REFERER'] ?? null) return null;

        $ref = esc_url_raw($ref);

        if ($validated) {

            $host     = $this->get_host();
            $ref_host = parse_url($ref, PHP_URL_HOST);

            if ($host && $ref_host && ($ref_host === $host)) return null;

        }

        return $ref;

    }

    public function get_request_time () : float {

        return (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? $_SERVER['REQUEST_TIME'] ?? microtime(true));

    }

    public function get_headers (bool $normalize = true) : array {

        if (function_exists('getallheaders')) {
    
            $headers = getallheaders();

        } else {

            $headers = [];

            foreach ($_SERVER as $key => $value) if (str_starts_with($key, 'HTTP_')) {

                $name = str_replace('_', '-', substr($key, 5));
                $headers[$name] = $value;

            } elseif (in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH', 'CONTENT_MD5'], true)) {

                $name = str_replace('_', '-', $key);
                $headers[$name] = $value;

            }

        }

        if (!$normalize) return $headers;

        $normalized = [];

        foreach ($headers as $name => $value) {

            $pretty = implode('-', array_map('ucfirst', array_map('strtolower', explode('-', (string) $name))));
            $normalized[$pretty] = $value;

        }

        return $normalized;

    }

    public function get_request_context() : array {

        return [
            'protocol' => $this->get_protocol(),
            'host'     => $this->get_host(),
            'uri'      => $this->get_request_uri(),
            'time'     => $this->get_request_time(),
            'headers'  => $this->get_headers(),
        ];

    }

    // Geo

    public function get_country () : ?string {

        if (!empty($_SERVER['HTTP_CF_IPCOUNTRY'])) {

            $code = strtoupper(trim($_SERVER['HTTP_CF_IPCOUNTRY']));
            return ($code !== 'XX') ? $code : null;
    
        }
    
        if (function_exists('geoip_country_code_by_name')) {

            $ip   = $this->get_ip(false);
            $code = @geoip_country_code_by_name($ip);

            if ($code && strlen($code) === 2) return strtoupper($code);

        }

        return null;

    }

    public function get_language () : string {
    
        if (!$header = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '') return get_locale();
    
        $languages = explode(',', $header);
    
        return str_replace('_', '-', strtolower(substr(trim($languages[0]), 0, 5)));

    }

    // Tracking

    public function get_utm_params () : array {

        $params = [
            'utm_source'   => null,
            'utm_medium'   => null,
            'utm_campaign' => null,
            'utm_term'     => null,
            'utm_content'  => null,
        ];

        parse_str($_SERVER['QUERY_STRING'] ?? '', $query_vars);
        foreach ($params as $key => $value) if (!empty($query_vars[$key])) $params[$key] = sanitize_text_field($query_vars[$key]);

        if (!array_filter($params) && ($referer = $this->get_referer(false)) && ($url_parts = parse_url($referer)) && !empty($url_parts['query'])) {

            parse_str($url_parts['query'], $ref_query);
            foreach ($params as $key => $value) if (!empty($ref_query[$key])) $params[$key] = sanitize_text_field($ref_query[$key]);
        
        }

        return $params;

    }

    protected function normalize_path ($path) : string {

        $path = parse_url($path, PHP_URL_PATH) ?: '/';
        $path = '/' . ltrim($path, '/');
        return strtolower(rtrim($path, '/')) ?: '/';

    }

}