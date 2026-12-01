<?php
use PHPUnit\Framework\TestCase;
use Lattice\Hook;
use Lattice\Strict_Violation;
class Fx_Model extends Lattice\Model {}
class Fx_Even extends Fx_Model { public static function get_specificity () { return 1; } public static function validate_id (mixed $id) { return $id % 2 === 0; } }
class Fx_Even_Child extends Fx_Even {}
class Fx_Four extends Fx_Model { public static function get_specificity () { return 2; } public static function validate_id (mixed $id) { return $id === 4; } }
class Fx_Tie_Root extends Lattice\Model {}
class Fx_Tie_A extends Fx_Tie_Root { public static function get_specificity () { return 1; } }
class Fx_Tie_B extends Fx_Tie_Root { public static function get_specificity () { return 1; } }
class Fx_Pinned extends Lattice\Model { public static function get_specificity () { return 1; } }
class Fx_Pinned_Same extends Fx_Pinned {}
require_once __DIR__ . '/fixtures/framework/fx-framework-model.php';
final class Resolution_Test extends TestCase {
    public static function setUpBeforeClass (): void {
        // Registration order is load-bearing: a lower-specificity, an ancestor and a framework candidate come after the right answer, so end() alone would pick wrongly.
        foreach ([Fx_Model::class, Fx_Four::class, Fx_Even_Child::class, Fx_Even::class, Lattice\Fixture\Fx_Framework_Even::class, Fx_Tie_A::class, Fx_Tie_B::class, Fx_Pinned_Same::class] as $class) $class::static_init();
    }
    public function test_static_init_registers_in_every_ancestor_map (): void {
        $map = Fx_Model::get_class_map();
        $this->assertSame([Fx_Four::class => 2, Fx_Even_Child::class => 1, Fx_Even::class => 1, Lattice\Fixture\Fx_Framework_Even::class => 1], $map[Fx_Model::class]);
        $this->assertSame([Fx_Even_Child::class => 1], $map[Fx_Even::class]);
    }
    public function test_an_id_no_subclass_validates_stays_on_the_asked_class (): void {
        $this->assertSame(Fx_Model::class, Fx_Model::get_class_name(3));
    }
    public function test_the_highest_specificity_wins (): void {
        $this->assertSame(Fx_Four::class, Fx_Model::get_class_name(4));
    }
    public function test_a_subclass_beats_its_ancestor_and_a_consumer_beats_the_framework (): void {
        $this->assertSame(Fx_Even_Child::class, Fx_Model::get_class_name(6));
    }
    public function test_auto_resolve_false_keeps_the_asked_class (): void {
        $this->assertSame(Fx_Model::class, Fx_Model::get_class_name(6, false));
    }
    public function test_a_class_resolves_only_when_a_subclass_is_more_specific (): void {
        $this->assertFalse(Fx_Pinned::get_auto_resolve());
        $this->assertSame(Fx_Pinned::class, Fx_Pinned::get_class_name(1));
    }
    public function test_an_unrelated_tie_throws_under_strict_and_goes_to_the_last_registered_otherwise (): void {
        if (Lattice\Strict::enabled()) $this->expectException(Strict_Violation::class);
        $this->assertSame(Fx_Tie_B::class, Fx_Tie_Root::get_class_name(1));
    }
    // Declared resolution (board row) retires lattice.class and rewrites this case.
    public function test_the_class_filter_answers_last_with_the_winner_and_the_id (): void {
        $hook = Hook::name('lattice', 'class', Fx_Even_Child::class);
        $this->assertSame('lattice.class.fx_even_child', $hook);
        add_filter($hook, fn ($class, $data) => $data['id'] === 8 ? Fx_Model::class : $class, 10, 2);
        $this->assertSame(Fx_Model::class, Fx_Model::get_class_name(8));
        $this->assertSame(Fx_Even_Child::class, Fx_Model::get_class_name(10));
        remove_all_filters($hook);
    }
}
