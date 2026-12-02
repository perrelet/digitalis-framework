<?php
namespace Lattice\Fixture;
class Fx_Framework_Even extends \Fx_Model { public static function get_specificity () : int { return 1; } public static function validate_id (mixed $id) : bool { return $id % 2 === 0; } }
