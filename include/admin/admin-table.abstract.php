<?php

declare(strict_types=1);

namespace Lattice;

use Lattice\Field\Input;

abstract class Admin_Table extends Feature {

    protected $filters = []; // name => type (taxonomy | acf) || name => [type => $type, args => [ ... ], ...]
    protected $_filters;

    public function filters () : array {

        return []; // name => type (taxonomy | acf) || name => [type => $type, args => [ ... ], ...]

    }

    public function get_filters () : array {

        if (is_null($this->_filters)) {

            $this->_filters = [];

            $this->filters = wp_parse_args($this->filters(), $this->filters);
        
            if ($this->filters) foreach ($this->filters as $name => &$filter) {

                if (!is_array($filter)) $filter = [
                    'type' => $filter
                ];

                $filter = wp_parse_args($filter, [
                    'type'              => 'acf',
                    'name'              => $name,
                    'args'              => [],
                    'value_callback'    => false,
                    'query_callback'    => false,
                    'null_label'        => null,
                    'null_label_prefix' => '',
                    'null_value'        => null,
                    'select_nice'       => false,
                ]);

                switch ($filter['type']) {

                    case 'taxonomy':

                        $taxonomy = get_taxonomy($name);

                        if ($taxonomy) $filter['args'] = wp_parse_args($filter['args'], $this->default_tax_args($filter, $taxonomy));

                        $this->prepare_tax_field($filter);

                        $this->_filters[] = $filter;

                        break;

                    case 'acf':

                        $filter = wp_parse_args($filter, [
                            'hide_falsy'     => true, // --
                            'compare'        => '=',
                            'sub_fields'     => true,
                            'field'          => [],
                        ]);

                        if (!$field = $this->get_acf_field($name)) break;

                        $field = wp_parse_args($filter['field'], $field);

                        if (isset($field['sub_fields']) && $field['sub_fields']) {

                            if ($filter['sub_fields']) foreach ($field['sub_fields'] as $sub_field) {

                                if (
                                    ($filter['sub_fields'] === true) ||
                                    (is_array($filter['sub_fields']) && (in_array($sub_field['name'], $filter['sub_fields']) || isset($filter['sub_fields'][$sub_field['name']])))
                                ) {

                                    $sub_field = wp_parse_args(
                                        $filter['sub_fields'][$sub_field['name']]['field'] ?? [],
                                        $sub_field
                                    );

                                    $sub_filter = wp_parse_args(
                                        $filter['sub_fields'][$sub_field['name']] ?? [],
                                        $filter
                                    );

                                    $sub_filter['parent'] = $field;
                                    $sub_filter['field']  = $sub_field;
                                    
                                    $this->prepare_acf_field($sub_filter);
                                    $this->_filters[] = $sub_filter;

                                }

                            }

                        } else {

                            $filter['parent'] = false;
                            $filter['field']  = $field;
                            
                            $this->prepare_acf_field($filter);
                            $this->_filters[] = $filter;

                        }

                        break;

                    case 'meta':

                        $filter = wp_parse_args($filter, [
                            'compare' => '=',
                        ]);

                        if (!$filter['query_callback']) $filter['query_callback'] = [$this, 'query_callback_meta_compare'];

                        $filter['args'] = wp_parse_args($filter['args'] ?? [], [
                            'meta_key' => $name,
                        ]);

                        $filter['args']['field'] ??= new (Call::get_class_name(Input::class))();

                        $this->prepare_meta_field($filter);
                        $this->_filters[] = $filter;

                        break;

                    case 'field':

                        $filter['args']['field'] ??= new (Call::get_class_name(Input::class))();

                        $this->_filters[] = $filter;

                        break;


                }

            }

        }

        return $this->_filters;
        
    }

    public function default_tax_args ($filter, $taxonomy) : array {
    
        return [
            'taxonomy'          => $filter['name'],
            'name'              => $filter['name'],
            'value_field'       => 'slug',
            'hide_empty'        => true,
            'hide_if_empty'     => true,
            'show_option_none'  => $filter['null_label'] ? $filter['null_label'] : $taxonomy->labels->singular_name,
            'option_none_value' => $filter['null_value'],
        ];
    
    }

    public function prepare_tax_field (&$filter) : void {

        $filter['args']['selected'] = $this->get_filter_value($filter['name'], $filter);

        if ($filter['value_callback'] && is_callable($filter['value_callback'])) $filter['args']['selected'] = call_user_func($filter['value_callback'], $filter['args']['selected']);

        if ($filter['null_label_prefix']) $filter['args']['show_option_none'] = $filter['null_label_prefix'] . $filter['args']['show_option_none'];

    }

    // A field key resolves without a context; a name needs the screen, which each table's find_acf_field() call names.
    public function get_acf_field ($name) : array|false {

        return get_field_object($name);

    }

    // By the location rule naming the table's screen, whatever it is ANDed with: ACF's own group filter needs a record for the other rules.
    protected function find_acf_field (string $name, callable $names_screen) : array|false {

        if (str_starts_with($name, 'field_')) return acf_get_field($name);

        foreach (acf_get_field_groups() as $group) {

            if (!($group['active'] ?? true)) continue; // unfiltered, ACF answers disabled groups too

            if (!array_filter(array_merge(...array_values((array) ($group['location'] ?? []))), $names_screen)) continue;

            foreach (acf_get_fields($group) ?: [] as $field) if (($field['name'] ?? null) === $name) return $field;

        }

        return false;

    }

    public function prepare_acf_field (&$filter) : void {

        $field  = &$filter['field'];
        $parent = &$filter['parent'] ?? false;

        $field['prefix'] = null;
        $field['key']    = $parent ? $parent['name'] . '_' . $field['name'] : $field['name'];
        $field['value']  = $this->get_filter_value($field['key'], $filter);

        if ($filter['value_callback'] && is_callable($filter['value_callback'])) $field['value'] = call_user_func($filter['value_callback'], $field['value']);

        if ($field['label'] && ($filter['null_label'] !== false)) {

            $null_label = $filter['null_label_prefix'] . (is_null($filter['null_label']) ? $field['label'] : $filter['null_label']);

            if (isset($field['choices']) && $field['choices']) {
        
                // `+`, not array_merge(): that renumbers numeric keys, so choices keyed by ids would lose their values.
                $field['choices'] = [(string) $filter['null_value'] => $null_label] + $field['choices'];

            } else {

                $field['placeholder'] = $null_label;

            }

        }

    }

    public function prepare_meta_field (&$filter) : void {

        $filter['args']['value'] = $this->get_filter_value($filter['name'], $filter);

    }

    public function get_filter_value ($key, $filter) : string {

        $value = $_GET[$key] ?? null;
        $value = is_scalar($value) ? wp_unslash($value) : $filter['null_value'];
        return sanitize_text_field((string) $value);

    }

    public function null_filter_value ($value, $filter) : bool {

        return $value == $filter['null_value'];
    
    }

    protected $filters_rendered = false;

    public function render_filters () : void {

        if ($this->filters_rendered) return;
        $this->filters_rendered = true;
    
        $this->before_render_filters();

        if ($filters = $this->get_filters()) foreach ($filters as $filter) {

            switch ($filter['type']) {

                case 'taxonomy':

                    $this->render_tax_filter($filter);
                    break;

                case 'acf':

                    $this->render_acf_filter($filter);
                    break;

                case 'meta':

                    $this->render_meta_filter($filter);
                    break;

                case 'field':
                    
                    $this->render_field_filter($filter);
                    break;
            }

        }

        $this->after_render_filters();
        if ($filters) $this->render_filter_submit();

        echo "<style>.tablenav .acf-input-wrap { display: inline-block; }</style>";
    
    }

    public function render_tax_filter ($filter) : void {

        if (get_taxonomy($filter['name'])) {

            if ($filter['select_nice']) {

                $terms = get_terms([
                    'taxonomy'      => $filter['name'],
                    'hide_empty'    => true,
                    'orderby'       => 'count',
                    'order'         => 'DESC',
                ]);
    
                $options = [];
                if ($filter['args']['show_option_none']) $options[$filter['args']['option_none_value']] = $filter['args']['show_option_none'];

                if ($terms) foreach ($terms as $term) $options[$term->term_id] = $term->name;
    
                echo new \Lattice\Field\Select_Nice([
                    'name'    => $filter['name'],
                    'wrap'    => false,
                    'options' => $options,
                ]); 

            } else {

                wp_dropdown_categories($filter['args']);

            }

        }
    
    }

    public function render_acf_filter ($filter) : void {

        acf_render_field($filter['field']);
    
    }

    public function render_meta_filter ($filter) : void {

        $this->render_filter_field($filter, ['value' => $filter['args']['value']]);
    
    }

    public function render_field_filter ($filter) : void {

        $this->render_filter_field($filter);
    
    }

    protected function render_filter_field ($filter, array $params = []) : void {

        if (!(($field = $filter['args']['field'] ?? null) instanceof View)) {

            $class   = is_string($field) && $field !== '' ? ltrim($field, '\\') : 'Input';
            $problem = "filter " . var_export($filter['name'], true) . " args 'field' is " . get_debug_type($field) . ', not a View, so the filter is skipped.';

            Strict::fail_or_log(static::class, $problem, "Build the field with new: 'field' => new {$class}([...]).");

            return;

        }

        $field = clone $field;
        $field->merge_params(['name' => $filter['name'], 'wrap' => false] + $params);

        echo $field;

    }

    public function before_render_filters () : void {}

    public function after_render_filters () : void {}
    
    public function render_filter_submit () : void {}

    public function filter_query ($query) : void {

        $filters = $this->get_filters();

        $qv = new Query_Vars();
        $qv->merge($query->query_vars);

        if ($filters) foreach ($filters as $name => $filter) {

            switch ($filter['type']) {

                /* case 'taxonomy':

                    $value = $filter['args']['selected'];
                    if ($this->null_filter_value($value, $filter)) break;

                    $users = get_objects_in_term($value, $filter['name']);
                    $query->set('include', $users);

                    break; */

                case 'acf':

                    $value = $filter['field']['value'];

                    if ($this->null_filter_value($value, $filter)) break;
        
                    $meta_query = [
                        'key'     => $filter['field']['key'],
                        'value'   => $value,
                        'compare' => '='
                    ];
        
                    if ($filter['query_callback'] && is_callable($filter['query_callback'])) $meta_query = call_user_func($filter['query_callback'], $meta_query);
        
                    $qv->add_meta_query($meta_query);

                    break;

                case 'meta':

                    if ($filter['query_callback'] && is_callable($filter['query_callback'])) call_user_func($filter['query_callback'], $qv, $filter);

                    break;

                case 'field':

                    if ($filter['query_callback'] && is_callable($filter['query_callback'])) call_user_func($filter['query_callback'], $qv);

                    break;

            }

        }

        $query->query_vars = $qv->to_array();

    }

    //

    protected function query_callback_meta_compare ($qv, $filter) : Query_Vars {
    
        if ($filter['args']['value'] != $filter['null_value']) {

            $qv->add_meta_query([
                'key'     => $filter['args']['meta_key'] ?? $filter['name'],
                'value'   => $filter['args']['value'],
                'compare' => $filter['compare'],
            ]);

        }

        return $qv;
    
    }

    protected function query_callback_meta_equal ($qv, $filter) : Query_Vars {
    
        if ($filter['args']['value'] != $filter['null_value']) {

            $qv->add_meta_query([
                'key'     => $filter['args']['meta_key'] ?? $filter['name'],
                'value'   => $filter['args']['value'],
                'compare' => '=',
            ]);

        }

        return $qv;
    
    }

    /* public function filter_query ($query) {
    
        $filters = $this->get_filters();

        if ($filters) foreach ($filters as $name => $filter) {

            $value = false;

            switch ($filter['type']) {

                case 'taxonomy':

                    if ($value = $_REQUEST['tax'][$name] ?? false) {

                        //if (is_callable($filter['args']['value_callback'])) $value = call_user_func($filter['args']['value_callback'], $value);

                        if (!isset($query->query_vars['tax_query'])) $query->query_vars['tax_query'] = [];

                        $tax_query = [
                            'taxonomy' => $name,
                            'field'    => $filter['args']['value_field'] == 'term_id' ? 'id' : $filter['args']['value_field'],
                            'terms'    => $value,
                        ];

                        if (is_callable($filter['query_callback'])) $tax_query = call_user_func($filter['query_callback'], $tax_query);

                        $query->query_vars['tax_query'][] = $tax_query;

                    }

                    break;

                case 'acf':

                    if ($value = $_REQUEST['meta'][$name] ?? false) {
                        
                        //if (is_callable($filter['args']['value_callback'])) $value = call_user_func($filter['args']['value_callback'], $value);

                        if (!isset($query->query_vars['meta_query'])) $query->query_vars['meta_query'] = [];

                        $meta_query = [
                            'key'     => $name,
                            'value'   => $value,
                            'compare' => $filter['compare'],
                        ];

                        if (is_callable($filter['query_callback'])) $meta_query = call_user_func($filter['query_callback'], $meta_query);

                        $query->query_vars['meta_query'][] = $meta_query;

                    }

                    break;

            }

        }
    
    } */

}