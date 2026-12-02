<?php
use PHPUnit\Framework\TestCase;
use Lattice\Call;
use Lattice\Replacements;
use Lattice\Strict;
use Lattice\Strict_Violation;
class Rp_Base {}
class Rp_Child extends Rp_Base { protected static $replaces = true; }
class Rp_Grand extends Rp_Child {}
class Rc_Base {}
class Rc_Child extends Rc_Base { protected static $replaces = true; }
class Rc_Grand extends Rc_Child { protected static $replaces = true; }
class Ru_Base {}
class Ru_Mid extends Ru_Base {}
class Ru_Leaf extends Ru_Mid { protected static $replaces = true; }
class Rs_Base {}
class Rs_Instance extends Rs_Base { protected $replaces = true; }
class Rs_False extends Rs_Base { protected static $replaces = false; }
class Rn_Alone { protected static $replaces = true; }
class Ra_Base {}
abstract class Ra_Child extends Ra_Base { protected static $replaces = true; }
class Rk_Base {}
class Rk_Child extends Rk_Base { protected static $replaces = true; private function __construct () {} }
abstract class Raa_Base {}
abstract class Raa_Child extends Raa_Base { protected static $replaces = true; }
class Rt_Base {}
class Rt_A extends Rt_Base { protected static $replaces = true; }
class Rt_B extends Rt_Base { protected static $replaces = true; }
class Rq_Base {}
class Rq_A extends Rq_Base { protected static $replaces = true; }
class Rq_B extends Rq_Base { protected static $replaces = true; }
class Rx_Base extends Lattice\View {}
class Rz_Foreign_Base {}
class Rz_Foreign extends Rz_Foreign_Base { protected static $replaces = true; }
class Ry_Typed extends Rp_Base { protected static bool $replaces; }
class Rx_Unseen extends Rx_Base { protected static $replaces = true; }
class Rf_Base {}
class Rf_Child extends Rf_Base { protected static $replaces = true; }
final class Replacements_Test extends TestCase {
    private function caught (callable $run): ?Strict_Violation {
        try { $run(); } catch (Strict_Violation $violation) { return $violation; }
        return null;
    }
    private function logged (callable $run): string {
        $log = tempnam(sys_get_temp_dir(), 'rp');
        $old = ini_set('error_log', $log);
        try { $run(); } finally { ini_set('error_log', (string) $old); }
        $text = (string) file_get_contents($log);
        unlink($log);
        return $text;
    }
    public function test_an_own_declaration_answers_for_its_parent (): void {
        Replacements::record(Rp_Child::class);
        $this->assertSame(Rp_Child::class, Replacements::resolve(Rp_Base::class));
        $this->assertSame(Rp_Child::class, Replacements::resolve(Rp_Child::class));
    }
    public function test_an_inherited_declaration_replaces_nothing (): void {
        Replacements::record(Rp_Child::class);
        Replacements::record(Rp_Grand::class);
        $this->assertFalse(Replacements::declares(Rp_Grand::class));
        $this->assertSame(Rp_Child::class, Replacements::resolve(Rp_Base::class));
    }
    public function test_a_declaring_grandchild_extends_the_chain (): void {
        Replacements::record(Rc_Grand::class);
        Replacements::record(Rc_Child::class);
        $this->assertSame(Rc_Grand::class, Replacements::resolve(Rc_Base::class));
    }
    public function test_an_undeclared_class_in_between_ends_the_chain (): void {
        Replacements::record(Ru_Leaf::class);
        $this->assertSame(Ru_Base::class, Replacements::resolve(Ru_Base::class));
        $this->assertSame(Ru_Leaf::class, Replacements::resolve(Ru_Mid::class));
    }
    public function test_only_a_static_true_is_a_declaration (): void {
        $this->assertFalse(Replacements::declares(Rs_Instance::class));
        $this->assertFalse(Replacements::declares(Rs_False::class));
        $this->assertFalse(Replacements::declares(Ry_Typed::class));
        Replacements::record(Rs_Instance::class);
        Replacements::record(Rs_False::class);
        $this->assertSame(Rs_Base::class, Replacements::resolve(Rs_Base::class));
    }
    public function test_a_name_is_asked_in_any_case_with_or_without_a_leading_backslash (): void {
        Replacements::record(Rp_Child::class);
        $this->assertSame(Rp_Child::class, Replacements::resolve('\\RP_BASE'));
        $this->assertSame('\\Unknown_Class', Replacements::resolve('\\Unknown_Class'));
    }
    public function test_a_declaration_without_a_parent_is_reported_and_not_recorded (): void {
        $violation = $this->caught(fn () => Replacements::record(Rn_Alone::class));
        $this->assertSame(Strict::enabled(), (bool) $violation);
        if ($violation) $this->assertStringContainsString('has no parent', $violation->getMessage());
    }
    public function test_a_replacement_that_cannot_be_built_where_its_parent_can_is_refused (): void {
        $this->assertSame(Strict::enabled(), (bool) $this->caught(fn () => Replacements::record(Ra_Child::class)));
        $this->assertSame(Strict::enabled(), (bool) $this->caught(fn () => Replacements::record(Rk_Child::class)));
        $this->assertSame(Ra_Base::class, Replacements::resolve(Ra_Base::class));
        $this->assertSame(Rk_Base::class, Replacements::resolve(Rk_Base::class));
        Replacements::record(Raa_Child::class);
        $this->assertSame(Raa_Child::class, Replacements::resolve(Raa_Base::class));
    }
    public function test_a_tie_throws_under_strict_keeping_the_first_and_otherwise_the_last_answers_with_one_log_line (): void {
        Replacements::record(Rt_A::class);
        $violation = null;
        $log = $this->logged(function () use (&$violation) { $violation = $this->caught(fn () => Replacements::record(Rt_B::class)); });
        if (Strict::enabled()) {
            $this->assertStringContainsString('replaced by both Rt_A and Rt_B', $violation?->getMessage() ?? '');
            $this->assertSame(Rt_A::class, Replacements::resolve(Rt_Base::class));
            $this->assertSame('', $log);
            return;
        }
        $this->assertNull($violation);
        $this->assertSame(Rt_B::class, Replacements::resolve(Rt_Base::class));
        $this->assertSame(1, substr_count($log, 'Rt_Base: is replaced by both Rt_A and Rt_B'));
        $again = $this->logged(fn () => Replacements::record(Rt_A::class));
        $this->assertSame(Rt_B::class, Replacements::resolve(Rt_Base::class));
        $this->assertSame('', $again);
    }
    public function test_a_tie_inside_a_walk_is_listed_when_the_walk_ends (): void {
        $after = false;
        $violation = $this->caught(function () use (&$after) { Strict::walk(function () use (&$after) {
            Replacements::record(Rq_A::class);
            Replacements::record(Rq_B::class);
            $after = true;
        }); });
        $this->assertTrue($after);
        $this->assertSame(Strict::enabled(), (bool) $violation);
    }
    public function test_the_same_pair_recorded_twice_is_no_tie (): void {
        Replacements::record(Rp_Child::class);
        $this->assertNull($this->caught(fn () => Replacements::record(Rp_Child::class)));
    }
    public function test_the_strict_audit_reports_a_declaration_no_lifecycle_recorded (): void {
        Replacements::record(Rp_Child::class);
        $violation = $this->caught(fn () => Replacements::audit());
        if (!Strict::enabled()) { $this->assertNull($violation); return; }
        $this->assertStringContainsString('Rx_Unseen', $violation?->getMessage() ?? '');
        $this->assertStringNotContainsString('Rp_Child:', $violation->getMessage());
        $this->assertStringNotContainsString('Rn_Alone:', $violation->getMessage());
        $this->assertStringNotContainsString('Rz_Foreign', $violation->getMessage());
    }
    public function test_a_walked_declaration_records_once_however_many_loaders_walk_it (): void {
        $first  = new class { use Lattice\Autoloader; };
        $second = new class { use Lattice\Autoloader; };
        foreach ([$first, $second] as $loader) $this->assertNull($this->caught(fn () => $loader->autoload(__DIR__ . '/fixtures/replacements/walked', true, 'php', $objs, false)));
        $this->assertSame('Rw_Child', Replacements::resolve('Rw_Base'));
    }
    // A record() that throws outside a walk un-marks the lifecycle, so the next reach runs static_init() again (lazy-D's throw clause).
    public function test_a_refused_declaration_named_outside_any_walk_reports_at_its_include (): void {
        $GLOBALS['rw_order'] = [];
        $loader = new class { use Lattice\Autoloader; public function map (string $dir) { $this->map_files($this->collect_files(realpath($dir))); $this->register_autoloader(); } };
        $loader->map(__DIR__ . '/fixtures/replacements/alone');
        $this->assertSame(Strict::enabled(), (bool) $this->caught(fn () => class_exists('Rw_Alone')));
        $this->assertSame(Strict::enabled(), (bool) $this->caught(fn () => $loader->load_class(realpath(__DIR__ . '/fixtures/replacements/alone/alone.php'), false)));
        $this->assertSame(Strict::enabled() ? ['Rw_Alone', 'Rw_Alone'] : ['Rw_Alone'], $GLOBALS['rw_order']);
    }
    public function test_call_answers_the_declared_replacement (): void {
        Replacements::record(Rf_Child::class);
        $this->assertSame(Rf_Child::class, Call::get_class_name(Rf_Base::class));
    }
    public function test_the_framework_eager_rule_counts_a_declaration_on_an_abstract_class (): void {
        require_once __DIR__ . '/fixtures/replacements/framework/stand-in.abstract.php';
        require_once __DIR__ . '/fixtures/replacements/framework/declaring.abstract.php';
        $rule = new ReflectionMethod(Lattice\Framework_Loader::class, 'has_effect_at_include');
        $loader = new Lattice\Framework_Loader();
        $this->assertTrue($rule->invoke($loader, 'Rw_Abstract_Declaring', __DIR__ . '/fixtures/replacements/framework/declaring.abstract.php'));
        $this->assertFalse($rule->invoke($loader, 'Rw_Abstract_Stand_In', __DIR__ . '/fixtures/replacements/framework/stand-in.abstract.php'));
    }
    public function test_a_class_swap_subscription_is_reported_with_the_declaration_fix (): void {
        foreach (['lattice.class.rl_base', 'Digitalis/Class/Rl/Base'] as $hook) add_filter($hook, fn () => 'Rl_Child');
        $violation = null;
        $log = $this->logged(function () use (&$violation) { $violation = $this->caught(fn () => Lattice\Hook::audit_legacy_names()); });
        foreach (['lattice.class.rl_base', 'Digitalis/Class/Rl/Base'] as $hook) remove_all_filters($hook);
        $text = Strict::enabled() ? ($violation?->getMessage() ?? '') : $log;
        $this->assertSame(2, substr_count($text, 'the class swap filter is gone in 1.0'));
        if (Strict::enabled()) $this->assertStringContainsString('Declare protected static $replaces = true', $text);
        $this->assertStringNotContainsString("its name is 'lattice.class", $text);
    }
}
