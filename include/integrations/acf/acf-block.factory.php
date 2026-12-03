<?php

declare(strict_types=1);

namespace Lattice;

class ACF_Block extends Registrant {

    protected static $cache_group    = self::class;
    protected static $cache_property = 'slug';

    protected $slug       = null;
    protected $view       = false;
    protected $key_prefix = 'lattice_';

    protected $block    = [
        'title'           => 'Custom Block',
        'description'     => '',
        'category'        => 'common',
        'icon'            => '',
        'mode'            => 'preview',
        'keywords'        => [],
        'supports'        => [],
        'post_types'      => [],
        'enqueue_style'   => false,
        'enqueue_script'  => false,
        'enqueue_assets'  => false,
    ];

    protected $defaults = [];
    protected $fields   = [];

    protected $field_key_map = [];

    protected function switch_on () : void {
        
        $this->add_action('acf/init', [$this, 'register'], 10, 1);
        $this->add_action('acf/include_fields', [$this, 'include_fields'], 10, 1);

        parent::switch_on();

    }

    public function register () : void {

        $block = wp_parse_args($this->block, [
            'name'              => $this->slug,
            'render_callback'   => [$this, 'render'],
            //'enqueue_style'   => get_template_directory_uri() . '/template-parts/blocks/testimonial/testimonial.css',
        ]);
        
        acf_register_block_type($block);
        
    }

    public function get_fields () : array {
    
        return $this->fields;
    
    }

    public function include_fields () : void {

        $this->field_key_map = [];

        $field_group = [
            'key'                   => $this->key_prefix . $this->slug,
            'title'                 => '',
            'menu_order'            => 0,
            'position'              => 'normal',
            'style'                 => 'default',
            'label_placement'       => 'top',
            'instruction_placement' => 'label',
            'hide_on_screen'        => '',
            'active'                => true,
            'description'           => '',
            'show_in_rest'          => 0,
            'fields'                => $this->get_fields(),
            'location'  => [
                [
                    [
                        'param'     => 'block',
                        'operator'  => '==',
                        'value'     => "acf/{$this->slug}",
                    ],
                ],
            ],
        ];

        foreach ($field_group['fields'] as $key => &$field) $this->prepare_field($key, $field);
        foreach ($field_group['fields'] as &$field)         $this->rewrite_conditional_logic($field);

        if ($field_group['fields']) acf_add_local_field_group($field_group);

    }

    protected function prepare_field ($key, &$field, $path = '') : void {

        if (!is_array($field)) $field = [
            'label' => $field,
        ];

        $name          = $this->resolve_field_name($key, $field);
        $full_path     = $path ? "{$path}__{$name}" : $name;
        $generated_key = $this->key_prefix . $this->slug . '_' . sanitize_key($full_path);

        $this->field_key_map[$name]      = $this->field_key_map[$name] ?? $generated_key;
        $this->field_key_map[$full_path] = $generated_key;

        // A caller-supplied key that isn't a real ACF key is a local alias, not a field key.
        // Keep it addressable in conditional logic, but never let it reach ACF's global store.
        if (isset($field['key']) && !acf_is_field_key($field['key'])) {

            $this->field_key_map[$field['key']] = $this->field_key_map[$field['key']] ?? $generated_key;
            unset($field['key']);

        }

        $field = wp_parse_args($field, [
            'key'               => $generated_key,
            'name'              => $name,
            'label'             => '',
            'aria-label'        => '',
            'type'              => 'text',
            'instructions'      => '',
            'required'          => 0,
            'conditional_logic' => 0,
            'default_value'     => '',
            'maxlength'         => '',
            'placeholder'       => '',
            'prepend'           => '',
            'append'            => '',
            'wrapper' => [
                'width' => '',
                'class' => '',
                'id'    => '',
            ],
        ]);

        if (isset($field['sub_fields']) && is_array($field['sub_fields'])) {
            foreach ($field['sub_fields'] as $sub_key => &$sub_field) {
                $this->prepare_field($sub_key, $sub_field, $full_path);
            }
        }

        if (isset($field['layouts']) && is_array($field['layouts'])) {
            foreach ($field['layouts'] as $layout_key => &$layout) {
                $layout_name = is_array($layout) ? ($layout['name'] ?? $layout_key) : $layout_key;
                if (isset($layout['sub_fields']) && is_array($layout['sub_fields'])) {
                    foreach ($layout['sub_fields'] as $sub_key => &$sub_field) {
                        $this->prepare_field($sub_key, $sub_field, "{$full_path}__layout_{$layout_name}");
                    }
                }
            }
        }

    }

    protected function resolve_field_name ($key, $field) : int|string {

        if (isset($field['name']))                                    return $field['name'];
        if (is_string($key))                                          return $key;
        if (isset($field['key']) && !acf_is_field_key($field['key'])) return $field['key'];

        return $key;

    }

    protected function rewrite_conditional_logic (&$field) : void {

        if (isset($field['conditional_logic']) && is_array($field['conditional_logic'])) {

            foreach ($field['conditional_logic'] as &$group) {

                foreach ($group as &$rule) {

                    if (!isset($rule['field']) || !is_string($rule['field'])) continue;

                    $ref = $rule['field'];

                    if (str_starts_with($ref, $this->key_prefix)) continue;

                    if (isset($this->field_key_map[$ref])) $rule['field'] = $this->field_key_map[$ref];

                }

            }

        }

        if (isset($field['sub_fields']) && is_array($field['sub_fields'])) {
            foreach ($field['sub_fields'] as &$sub_field) {
                $this->rewrite_conditional_logic($sub_field);
            }
        }

        if (isset($field['layouts']) && is_array($field['layouts'])) {
            foreach ($field['layouts'] as &$layout) {
                if (isset($layout['sub_fields']) && is_array($layout['sub_fields'])) {
                    foreach ($layout['sub_fields'] as &$sub_field) {
                        $this->rewrite_conditional_logic($sub_field);
                    }
                }
            }
        }

    }

    public function render ($block, $content = '', $is_preview = false, $post_id = 0, $wp_block = false, $context = false) : void {

        $params = wp_parse_args([
            'block'      => $block,
            'content'    => $content,
            'is_preview' => $is_preview,
            'wp_block'   => $wp_block,
            'context'    => $context,
        ], $this->defaults);

        foreach ($this->get_fields() as $key => $field) {

            $value = get_field($key);
            $params[$key] = (($field['null_on_false'] ?? false) && $value === false) ? null : $value;

        }

        $this->params($params);

        $view = $this->view;

        if ($view && ($error = View::class_error($view))) {

            Strict::fail_or_log(static::class, $error, 'Set $view to the View class name, or leave it unset and override view().');
            $view = false;

        }

        if ($view) $view = Call::get_class_name($view);

        $html = $view ? (string) new $view($params) : $this->view($params);

        if ($is_preview) {

            $html = trim($html) === ''
                ? $this->preview_empty_placeholder()
                : $this->preview_neutralize_links($html);

        }

        echo $html;

    }

    public function params (&$params) : void {}

    public function view ($params = []) : string {

        return '';

    }

    // Make <a> inert in the editor preview by swapping href → data-href, which
    // kills every navigation channel (onclick only stops plain left-click).
    // Idempotent via the (?<!data-) lookbehind; safe to call on subclass $html.
    protected function preview_neutralize_links ($html) : ?string {

        return preg_replace('/(<a\b[^>]*?)(?<!data-)href=/i', '$1data-href=', $html);

    }

    // Editor-only placeholder so a View that renders nothing isn't a zero-height,
    // unselectable void in the canvas. Frontend stays empty. Styled via
    // .acf-block-empty-preview (+ -title / -hint children); slug on data-block.
    protected function preview_empty_placeholder () : string {

        $title = $this->block['title'] ?? $this->slug;

        return sprintf(
            '<div class="acf-block-empty-preview" data-block="%s" aria-label="%s">'
            . '<span class="acf-block-empty-preview-title">%s</span>'
            . '<span class="acf-block-empty-preview-hint">%s</span>'
            . '</div>',
            esc_attr($this->slug),
            esc_attr(sprintf(__('%s — configure to preview', 'lattice'), $title)),
            esc_html($title),
            esc_html__('Configure to preview', 'lattice')
        );

    }

}