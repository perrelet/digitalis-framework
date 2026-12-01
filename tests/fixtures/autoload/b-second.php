<?php
class Fx_B extends Fx_Parent { public static function hello () { $GLOBALS['fx_order'][] = 'hello:' . static::class; } }
