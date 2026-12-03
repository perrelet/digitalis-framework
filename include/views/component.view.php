<?php

declare(strict_types=1);

namespace Lattice;

class Component extends View {

    protected static $template = 'component';

    protected static $template_path = LATTICE_PATH . "templates/lattice/components/";

    protected static $defaults = [
        'tag'     => 'div',
        'id'      => null,
        'class'   => [],
        'style'   => [],
        'attr'    => [],
        'href'    => null,
        'content' => '',
    ];

    protected static $elements = [];

    protected static $merge = ['attr', 'attributes', 'class', 'classes', 'style', 'styles', 'data'];

    protected static $inherited_props = [
        'defaults',
        'required',
        'merge',
        'injections',
        'elements',
    ];

    public static function get_elements () : array {
    
        return static::get_inherited_prop('elements');
    
    }

    public static function get_merge_keys () : array {

        if (!isset(self::$prop_storage[static::class]['merge'])) {

            parent::get_merge_keys();

            foreach (static::get_elements() as $element) foreach (self::$merge as $key) {

                self::$prop_storage[static::class]['merge'][] = "{$element}_{$key}";

            }

        }

        return self::$prop_storage[static::class]['merge'];

    }

    //

    public function params (array &$p) : void {

        if ($content = $this->get_content()) $p['content'] = $content;

        $this->create_element();

        foreach (static::get_elements() as $element) $this->create_element($element);

    }

    public function get_content () : ?string {

        return null;

    }

    public function create_element (?string $element = null) : void {

        $key    = $element ? $element : 'element';
        $prefix = $element ? $element . '_' : '';

        if (($this[$key] ?? 0) instanceof Element) return;

        $element = new Element();

        if (!is_null($tag = ($this["{$prefix}tag"] ?? null)))     $element->set_tag($tag);
        if ($content    = ($this["{$prefix}content"]    ?? null)) $element->set_content($content);
        if ($attributes = ($this["{$prefix}attr"]       ?? null)) $element->set_attribute($attributes);
        if ($attributes = ($this["{$prefix}attributes"] ?? null)) $element->set_attribute($attributes);
        if ($id         = ($this["{$prefix}id"]         ?? null)) $element->set_id($id);
        if ($class      = ($this["{$prefix}class"]      ?? null)) $element->add_class($class);
        if ($class      = ($this["{$prefix}classes"]    ?? null)) $element->add_class($class);
        if ($style      = ($this["{$prefix}style"]      ?? null)) $element->add_style($style);
        if ($style      = ($this["{$prefix}styles"]     ?? null)) $element->add_style($style);

        if (($href = ($this["{$prefix}href"] ?? null)) && ($element->get_tag() == 'a')) $element['href'] = $href;

        $this["{$prefix}attributes"] = $element->get_attributes();
        $this["{$prefix}tag"]        = $element->get_tag(); // Templates print the checked tag, not the raw param.

        $this[$key] = $element;
    
    }

}