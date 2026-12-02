<?php
class Sk_First {
    public static function hello () { $GLOBALS['sk_hello'][] = 'Sk_First'; }
}
class Sk_Second {
    public static function hello () { $GLOBALS['sk_hello'][] = 'Sk_Second'; }
}
