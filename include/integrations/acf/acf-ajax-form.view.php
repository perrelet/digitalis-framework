<?php

declare(strict_types=1);

namespace Lattice;

class ACF_AJAX_Form extends View {

    protected static $defaults = [
        'id'                  => 'acf_form',
        'acf_form'            => [],
        'acf_ajax_options'    => [],
        'featured_image'      => false,        // Requires \Lattice\ACF\Featured_Image_Group::load();
        'dynamically_load'    => true,
        'extra_fields_before' => [],           // Validation must be handled by `acf/validate_save_post`. Use `acf_add_validation_error` to throw errors.
        'extra_fields_after'  => [],
    ];

    public function params (&$p) : void {

        $p['acf_form'] = wp_parse_args($p['acf_form'], [
            'id'                 => $p['id'],
            'html_before_fields' => '',
            'html_after_fields'  => '',
        ]);

        if ($p['featured_image'] && acf_get_field_group('post-featured-image')) {

            if (!isset($p['acf_form']['field_groups'])) $p['acf_form']['field_groups'] = [];
            $p['acf_form']['field_groups'] = array_merge(['post-featured-image'], $p['acf_form']['field_groups']);

        }

        if ($p['extra_fields_before']) $p['acf_form']['html_before_fields'] .= $this->get_fields_html($p['extra_fields_before']);
        if ($p['extra_fields_after'])  $p['acf_form']['html_after_fields']  .= $this->get_fields_html($p['extra_fields_after']);

        $p['acf_ajax_options'] = wp_parse_args($p['acf_ajax_options'], [
            'form_selector'   => '#' . $p['id'],
            'invalid_message' => __('Please fix invalid entries and resubmit the form', 'lattice'),
            'success_message' => __('Submission Successful!', 'lattice'),
        ]);
    
    }

    protected function get_fields_html ($fields) : string|false {
    
        ob_start(); 
        acf_render_fields($fields);
        $content = ob_get_contents();
        ob_end_clean();

        return $content;
    
    }

    public function condition () : bool {

        return function_exists('acf_form');

    }

    public function before_first () : void {

        echo "<script src='" . LATTICE_URI . "assets/js/acf-ajax.class.js?" . LATTICE_VERSION . "'></script>";

    }

    public function view () : void {

        acf_form($this['acf_form']);

        if ($this['dynamically_load']) echo "<script>acf.do_action('append', jQuery('#" . esc_js($this['id']) . "'));</script>";

        echo "<script>new ACF_AJAX(" . wp_json_encode($this['acf_ajax_options']) . ");</script>";

    }

}