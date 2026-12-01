<?php
class Lz_Mapped { public static function static_init () { $GLOBALS['lz_order'][] = static::class; } public static function get_auto_instantiation () { return 'make'; } public static function make () { $GLOBALS['lz_order'][] = 'make'; return new static(); } }
