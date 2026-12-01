<?php

declare(strict_types=1);

namespace Lattice;

use WP_Error;
use WP_REST_Request;

class Form_Rules extends Utility {

    // WordPress's precedence, lowest first; defaults excluded.
    public static function get_submitted (WP_REST_Request $request) : array {

        return array_merge((array) $request->get_url_params(), (array) $request->get_query_params(), (array) $request->get_body_params(), (array) $request->get_json_params());

    }

    public static function is_empty ($value) : bool {

        if (is_null($value) || ($value === '')) return true;
        if (is_array($value)) return !array_filter($value, fn ($item) => !static::is_empty($item));

        return false;

    }

    public static function is_applicable (array $rule, array $values) : bool {

        if (empty($rule['when']) || !is_array($rule['when'])) return true;

        [$name, $operator, $expected] = array_pad(array_values($rule['when']), 3, null);

        return static::compare($values[$name] ?? '', (string) $operator, $expected);

    }

    // Same operators as fields.js.
    public static function compare ($current, string $operator, $expected) : bool {

        $values = array_map('strval', is_array($current) ? array_values($current) : [$current]);

        switch ($operator) {

            case '=':
            case '==':  return in_array((string) $expected, $values, true);
            case '!=':
            case '!==': return !in_array((string) $expected, $values, true);
            case '<':   return static::any_numeric($values, fn ($v) => $v <  (float) $expected);
            case '<=':  return static::any_numeric($values, fn ($v) => $v <= (float) $expected);
            case '>':   return static::any_numeric($values, fn ($v) => $v >  (float) $expected);
            case '>=':  return static::any_numeric($values, fn ($v) => $v >= (float) $expected);

        }

        return false;

    }

    protected static function any_numeric (array $values, callable $test) : bool {

        foreach ($values as $value) if (($value !== '') && is_numeric($value) && $test((float) $value)) return true;

        return false;

    }

    public static function get_message (string $code, string $name, array $rule, string $fallback = '') : string {

        $message = $rule['messages'][$code] ?? ($code === 'missing' ? static::get_missing_message($rule) : (self::get_default_message($code) ?? ($fallback ?: self::get_default_message('invalid'))));

        return (string) apply_filters('lattice.form.message', $message, $code, $name, $rule);

    }

    protected static function get_missing_message (array $rule) : string {

        switch ($rule['type'] ?? '') {

            case 'array':   return __('Please choose at least one.', 'lattice');
            case 'boolean': return __('Please tick this box.', 'lattice');

        }

        return __('Please fill this in.', 'lattice');

    }

    private static function get_default_message (string $code) : ?string {

        return match ($code) {
            'invalid', 'rest_invalid_type', 'rest_invalid_uuid', 'rest_no_matching_schema', 'rest_one_of_multiple_matches' => __('Please check this answer.', 'lattice'),
            'rest_invalid_email'     => __('Please enter a valid email address.', 'lattice'),
            'rest_invalid_date'      => __('Please enter a valid date.', 'lattice'),
            'rest_invalid_ip'        => __('Please enter a valid IP address.', 'lattice'),
            'rest_invalid_hex_color' => __('Please enter a valid colour.', 'lattice'),
            'rest_not_in_enum'       => __('Please choose one of the options.', 'lattice'),
            'rest_too_short'         => __('This is too short.', 'lattice'),
            'rest_too_long'          => __('This is too long.', 'lattice'),
            'rest_out_of_bounds'     => __('Please enter a number in the allowed range.', 'lattice'),
            'rest_too_few_items'     => __('Please choose more.', 'lattice'),
            'rest_too_many_items'    => __('Please choose fewer.', 'lattice'),
            'rest_duplicate_items'   => __('Please choose each option only once.', 'lattice'),
            'rest_invalid_multiple'  => __('Please enter a number in the allowed steps.', 'lattice'),
            'rest_invalid_pattern'   => __('Please check the format of this answer.', 'lattice'),
            'rest_property_required' => __('Please complete this answer.', 'lattice'),
            default                  => null,
        };

    }

    public static function refuse (array $problems) : WP_Error {

        return new WP_Error('rest_invalid_param', sprintf(__('Invalid parameter(s): %s', 'default'), implode(', ', array_keys($problems))), ['status' => 400, 'params' => $problems]);

    }

}
