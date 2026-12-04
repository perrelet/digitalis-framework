<?php

declare(strict_types=1);

namespace Lattice;

use Lattice\Component\Field_Group;

abstract class Query_Filters extends Field_Group {

    protected static $defaults = [
        'archive_id'        => 'lattice-archive',
        'selectors'         => [
            'archive'  => null,
            'items'    => null,
            'controls' => null,
            'form'     => null,
        ],
        'module_version'    => LATTICE_VERSION,
        'module_url'        => LATTICE_URI . 'modules/query.js',
        'action'            => 'query_[post_type]',
        'classes'           => ['lattice-filters'],
        'fields'            => [],
        'tag'               => 'form',
        'attributes'        => [],
        'js_params'         => [],
    ];

    protected static $merge = [
        'selectors',
    ];

    public function params (array &$p) : void {

        parent::params($p);

        if (is_null($p['selectors']['archive']))    $p['selectors']['archive']  = "#{$p['archive_id']}";
        if (is_null($p['selectors']['items']))      $p['selectors']['items']    = "#{$p['archive_id']} .items";
        if (is_null($p['selectors']['controls']))   $p['selectors']['controls'] = "#{$p['archive_id']} .archive-controls";
        if (is_null($p['selectors']['form']))       $p['selectors']['form']     = "#" . $p['id'];
        
    }

    public function get_js_params () : array {
    
        return wp_parse_args($this->js_params, [
            'ajax_url'   => admin_url('admin-ajax.php'),
            'action'     => $this->action,
            'archive_id' => $this->archive_id,
            'selectors'  => $this->selectors,
        ]);
    
    }

    public function get_script_attributes () : Attributes {
    
        return new Attributes([
            'type'         => 'module',
            'data-version' => $this->module_version,
        ]);
    
    }

    public function get_module_url () : ?string {
    
        if (!$url = $this->module_url) return null;

        if ($version = $this->module_version) {
            $url = remove_query_arg('ver', $url);
            $url = add_query_arg('ver', rawurlencode((string) $version), $url);
        }

        return $url;
    
    }

    public function get_script_js () : ?string {

        if (!$url = $this->get_module_url()) return null;

        $js  = "import boot from " . json_encode($url) . ";";
        $js .= "import * as lattice from " . json_encode($this->get_framework_module_url($url)) . ";";
        $js .= "try { boot(" . json_encode($this->get_js_params()) . ", lattice); } catch (e) { console.error(e); }";

        return $js;

    }

    // The loaded copy at its own version: a consumer's relative import reaches its own copy, which may have stood down.
    private function get_framework_module_url (string $url) : string {

        $file = LATTICE_URI . 'modules/query.js';

        return str_starts_with($url, $file . '?') || $url === $file ? $url : add_query_arg('ver', rawurlencode(LATTICE_VERSION), $file);

    }

    public function get_script () : ?Element {

        if (!$js = $this->get_script_js()) return null;

        return new Element('script', $this->get_script_attributes(), $js);

    }

    public function before () : void {

        parent::before();

        if ($script = $this->get_script()) echo $script;

    }

}