<?php
use PHPUnit\Framework\TestCase;
class Fx_Fired { public static function get_instance ($id = null) { return new self; } }
class Fx_Firer { use Lattice\Has_WP_Hooks; }
final class Hook_Fire_Test extends TestCase {
    public function test_each_callback_receives_the_value_as_fired (): void {
        $firer = new Fx_Firer();
        $seen  = [];
        $firer->add_filter('fx_fired', function (Fx_Fired $value) use (&$seen) { $seen[] = 'typed'; return 7; });
        $firer->add_filter('fx_fired', function ($value) use (&$seen) { $seen[] = get_debug_type($value); return $value; }, 11);
        try { $result = $firer->apply_filters('fx_fired', 7); } catch (TypeError) { $result = 'TypeError'; }
        $this->assertSame('TypeError', $result);
        remove_all_filters('fx_fired');
        $firer->add_filter('fx_fired', function ($value) use (&$seen) { $seen[] = get_debug_type($value); return $value + 1; });
        $firer->add_filter('fx_fired', function ($value) use (&$seen) { $seen[] = get_debug_type($value); return $value; }, 11);
        $this->assertSame(8, $firer->apply_filters('fx_fired', 7));
        $this->assertSame(['int', 'int'], $seen);
    }
    public function test_a_filter_with_nothing_hooked_answers_its_value (): void {
        $this->assertSame(3, (new Fx_Firer())->apply_filters('fx_unhooked', 3));
    }
}
