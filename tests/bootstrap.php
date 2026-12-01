<?php
// The WordPress the four cores touch, with core's semantics: filters run in priority order, wp_parse_args merges over defaults.
$GLOBALS['wp_filter'] = [];
function add_filter (string $name, callable $callback, int $priority = 10, int $accepted_args = 1) { $GLOBALS['wp_filter'][$name][$priority][] = [$callback, $accepted_args]; return true; }
function remove_all_filters (string $name) { unset($GLOBALS['wp_filter'][$name]); return true; }
function apply_filters (string $name, mixed $value, mixed ...$args) {
    $hooks = $GLOBALS['wp_filter'][$name] ?? [];
    ksort($hooks);
    foreach ($hooks as $callbacks) foreach ($callbacks as [$callback, $accepted]) $value = $callback(...array_slice([$value, ...$args], 0, $accepted));
    return $value;
}
function add_action (string $name, callable $callback, int $priority = 10, int $accepted_args = 1) { return add_filter($name, $callback, $priority, $accepted_args); }
function do_action (string $name, mixed ...$args) { apply_filters($name, null, ...$args); }
function wp_parse_args (mixed $args, mixed $defaults = []) {
    if (is_object($args)) $args = get_object_vars($args);
    return is_array($defaults) && $defaults ? array_merge($defaults, (array) $args) : (array) $args;
}
define('LATTICE_STRICT', getenv('LATTICE_STRICT') === '1');
require __DIR__ . '/../vendor/autoload.php';
