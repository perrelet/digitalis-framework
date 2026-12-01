<?php
class Fx_Upper extends Fx_Parent { public static function get_auto_instantiation () { return 'make'; } public static function make () { $GLOBALS['fx_order'][] = 'make:' . static::class; return new static(); } }
