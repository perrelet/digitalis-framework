<?php
namespace Lattice\Fixture;
class Fx_Framework_Even extends \Fx_Model { public static function get_specificity () { return 1; } public static function validate_id (mixed $id) { return $id % 2 === 0; } }
