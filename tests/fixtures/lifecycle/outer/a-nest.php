<?php
class Lz_Nest { public static function static_init () { $GLOBALS['lz_order'][] = static::class; $objs = []; $GLOBALS['lz_loader']->autoload(__DIR__ . '/../inner', true, 'php', $objs, false); } }
