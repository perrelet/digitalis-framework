<?php

declare(strict_types=1);

namespace Lattice;

class Field extends Component {

    protected static $template = 'input';
    protected static $template_path = LATTICE_PATH . "/templates/lattice/fields/";

    protected static $defaults = [
        'name'              => null,
        'id'                => null,
        'label'             => false,
        'default'           => '',
        'value'             => null,
        'value_callback'    => false,
        'condition'         => null,
        'classes'           => ['lattice-field', 'field'],
        'styles'            => [],
        'attributes'        => [],
        'row_classes'       => ['row', 'field-row'],
        'row_styles'        => [],
        'row_attributes'    => [],
        'options'           => [],
        'option_atts'       => [],
        'placeholder'       => false,
        'once_atts'         => [],
        'wrap'              => true,
        'after_row_open'    => '',
        'after_wrap_open'   => '',
        'before_wrap_close' => '',
        'before_row_close'  => '',
        'width'             => 1,
        'required'          => null,
        'disabled'          => null,
        'readonly'          => null,
        'form'              => null,
        'error'             => null,
    ];

    protected static $merge = [
        'once_atts'
    ];

    protected static $elements = ['row', 'label', 'wrapper'];

    public function params (array &$p) : void {

        $slug = $this->get_class_slug();

        if (array_key_exists('key', $p) && !array_key_exists('key', static::get_defaults())) {

            $problem = "was given 'key' => " . var_export($p['key'], true) . ", which Field no longer reads.";

            Strict::fail_or_log(static::class, $problem, "Field takes 'name': pass 'name' => " . var_export($p['key'], true) . '.');

        }

        if (!$p['id']) $p['id'] = ($p['name'] ?? "{$slug}-{$p['view_index']}") . '-field';
        $p['attributes']['data-field-id'] = $p['id'];

        if ($p['name']) $p['attributes']['name'] = $p['name'];

        $p['value'] = $this->get_value();
        if ($p['value_callback']) $p['value'] = $p['value_callback']($p['value'], $p);
        $p['attributes']['value'] = $p['value'];

        $p['classes'][] = "field-{$slug}";

        if ($p['wrap']) {

            $p['row_id']     = $p['id'] . '-row';
            $p['wrapper_id'] = $p['id'] . '-wrap';

            $p['row_classes'][] = "row-{$p['name']}";
            $p['row_classes'][] = "row-{$slug}";

            $p['wrapper_classes'][] = "field-wrap";

        }

        if ($p['label']) {

            $p['label_tag']               = 'label';
            $p['label_attributes']['for'] = $p['id'];
            $p['label_content']           = $p['label'];

        }

        if ($p['required'])    $p['attributes']['required']    = 'true';
        if ($p['disabled'])    $p['attributes']['disabled']    = 'true';
        if ($p['readonly'])    $p['attributes']['readonly']    = 'true';
        if ($p['form'])        $p['attributes']['form']        = $p['form'];
        if ($p['placeholder']) $p['attributes']['placeholder'] = $p['placeholder'];

        if ($p['error']) {

            $p['attributes']['aria-invalid']     = 'true';
            $p['attributes']['aria-describedby'] = "{$p['id']}-error";

        }

        if ($p['width'] != 1) $p['row_styles']['flex'] = $p['width'];

        $p['once_atts'] = $this->get_once_attributes();

        parent::params($p);

        $p['element']->add_attrs($p['once_atts']);

    }

    public function get_once_attributes () : Attributes {

        $attributes = new Attributes($this->once_atts);

        if ($this->condition) {

            $attributes['data-field-condition'] = json_encode($this->condition);

            wp_enqueue_script('lattice-fields', LATTICE_URI . "assets/js/fields.js", [], LATTICE_VERSION, [
                'in_footer' => true,
            ]);

        }

        return $attributes;

    }

    public function get_class_slug () : string {
    
        return strtolower(str_replace(['_', '\\'], '-', str_replace('Lattice\\Field\\', '', static::class)));
    
    }

    public function get_value () : mixed {
        
        return is_null($this['value']) ? $this->query_value((string) $this['name'], $this['default']) : $this['value'];

    }

    protected function query_value (?string $request_key, mixed $default = '', ?string $query_var = null) : string {

        if (is_null($query_var)) $query_var = $request_key;

        return $this->sanitize_value($_REQUEST[$request_key] ?? ($query_var ? get_query_var($query_var, $default) : $default));
    
    }

    protected function sanitize_value (mixed $value) : string {
    
        return sanitize_text_field($value);
    
    }

    protected function checked (mixed $value, mixed $current, bool $strict = false, string $attribute = 'checked') : array|string {

        if (is_array($current)) {

            return in_array($value, $current, $strict) ? [$attribute => $attribute] : '';

        } else {

            if ($strict) {

                return $value === $current ? [$attribute => $attribute] : '';

            } else {

                return $value == $current ? [$attribute => $attribute] : '';

            }

        }

    }

    protected function selected (mixed $value, mixed $current, bool $strict = false) : array|string {

        return $this->checked($value, $current, $strict, 'selected');

    }

    // The element's attributes as rendered, minus the once-only ones: what every input after the first prints. Read it after
    // params() has finished with the element (the option templates and Date_Range do), never from a clone taken earlier.
    public function get_pre_once_attributes () : Attributes {

        $attributes = clone $this['element']->get_attrs();

        foreach (array_keys($this['once_atts']->get_attrs()) as $name) $attributes->remove_attr($name);

        return $attributes;

    }

    public function before () : void {

        if ($this->wrap) {

            echo $this->row->open();
            $this->after_row_open();

        }

        if ($this->label->get_content()) echo $this->label;

        if ($this->wrap) {

            echo $this->wrapper->open();
            $this->after_wrap_open();

        }

    }

    public function after () : void {

        if (!$this->wrap) {

            $this->print_error();
            return;

        }

        $this->before_wrap_close();
        $this->print_error();
        echo $this->wrapper->close();

        $this->before_row_close();
        echo $this->row->close();

    }

    public function print_error () : void {

        if ($this->error) echo "<p class='field-error' id='" . esc_attr($this->id . '-error') . "'>" . esc_html($this->error) . '</p>';

    }

    public function after_row_open () : void {

        if ($this->after_row_open) echo $this->after_row_open;

    }

    public function after_wrap_open () : void {

        if ($this->after_wrap_open) echo $this->after_wrap_open;

    }

    public function before_wrap_close () : void {

        if ($this->before_wrap_close) echo $this->before_wrap_close;

    }

    public function before_row_close () : void {

        if ($this->before_row_close) echo $this->before_row_close;

    }

}