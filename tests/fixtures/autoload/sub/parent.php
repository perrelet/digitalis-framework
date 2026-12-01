<?php
abstract class Fx_Parent {
    public static function static_init () { $GLOBALS['fx_order'][] = static::class; }
    public static function get_auto_instantiation () { return true; }
}
