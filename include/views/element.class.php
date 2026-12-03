<?php

declare(strict_types=1);

namespace Lattice;

/** @mixin Attributes   (every call __call forwards reaches the Attributes object, typed from its source) */
class Element implements \ArrayAccess {

    protected $void_tags = [
        'area',
        'base',
        'br',
        'col',
        'embed',
        'hr',
        'img',
        'input',
        'link',
        'meta',
        'source',
        'track',
        'wbr',
    ];

    protected $tag = 'div';
    protected $content;
    protected $attributes;

    public function __construct ($tag = 'div', Attributes|array $attributes = [], mixed $content = '') {

        $this->set_tag($tag);
        $this->content    = $content;
        $this->attributes = ($attributes instanceof Attributes) ? $attributes : new Attributes($attributes);
    
    }

    public function __call (string $name, array $args) : mixed {

        return call_user_func_array([$this->get_attributes(), $name], $args);
    
    }

    public function __toString () : string {

        if (in_array($this->tag, $this->void_tags)) {

            return $this->open();

        } else {

            return "{$this->open()}{$this->get_content()}{$this->close()}";

        }

    }

    public function open () : string {
    
        if ($attributes = $this->attributes->__toString()) $attributes = ' '. $attributes;

        return "<{$this->tag}{$attributes}>";
    
    }

    public function close () : string {

        return in_array($this->tag, $this->void_tags) ? "" : "</{$this->tag}>";

    }

    //

    public function get_attrs () : Attributes {

        return $this->attributes;

    }

    public function get_attributes () : Attributes {

        return call_user_func_array([$this, 'get_attrs'], func_get_args());

    }

    public function get_tag () : string {

        return $this->tag;

    }

    public function set_tag ($tag) : static {

        $tag = (string) $tag;

        if (!preg_match('/^[A-Za-z][A-Za-z0-9:-]*$/', $tag)) {

            Strict::fail(static::class, "tag '{$tag}' is not an element name.", 'Pass a bare element name such as div or my-element.');

            $tag = preg_replace('/[^A-Za-z0-9:-]/', '', $tag);

            if (!preg_match('/^[A-Za-z][A-Za-z0-9:-]*$/', $tag)) return $this; // Nothing usable: keep the current tag.

        }

        $this->tag = $tag;
        return $this;

    }

    public function get_content () : mixed {

        return $this->content;

    }

    public function set_content (mixed $content) : static {

        $this->content = $content;
        return $this;

    }

    // Property Overloading

    public function __get ($attr) : mixed {

        return $this->get_attrs()->get_attr($attr);

    }

    public function __set ($attr, $value) : void {

        if ($attr == 'content')                    { $this->set_content($value); return; }
        if (in_array($attr, ['class', 'classes'])) { $this->get_attrs()->add_class($value); return; }

        if (is_null($attr)) {

            $this->get_attrs()->set_attr($value);

        } else {

            $this->get_attrs()->set_attr($attr, $value);

        }

    }

    public function __unset ($attr) : void {

        $this->get_attrs()->remove_attr($attr);

    }

    public function __isset ($attr) : bool {

        return $this->get_attrs()->has_attr($attr);

    }

    // ArrayAccess

    public function offsetGet (mixed $attr): mixed {

        return $this->__get($attr);

    }

    public function offsetSet (mixed $attr, mixed $value): void {

        $this->__set($attr, $value);

    }

    public function offsetUnset (mixed $attr): void {

        $this->__unset($attr);

    }

    public function offsetExists (mixed $attr): bool {

        return $this->__isset($attr);

    }

}