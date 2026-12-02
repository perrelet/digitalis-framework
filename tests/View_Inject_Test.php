<?php
use PHPUnit\Framework\TestCase;
class Fi_Service { public $id; public static function get_instance (mixed $id = null) { if ($id === 'missing') return null; $s = new static(); $s->id = $id; return $s; } }
class Fi_Sub_Service extends Fi_Service {}
class Fi_Plain {}
class Fi_Show_View extends Lattice\View {
    protected static $injections = ['service' => Fi_Service::class];
    public function view () { $s = $this['service']; echo is_object($s) ? get_class($s) . '#' . var_export($s->id, true) : 'raw:' . var_export($s, true); }
}
class Fi_Narrow_View extends Fi_Show_View { protected static $injections = ['service' => Fi_Sub_Service::class]; }
class Fi_Valued_View extends Fi_Show_View { protected static $defaults = ['service' => 'kept']; }
class Fi_Required_View extends Fi_Show_View { protected static $required = ['service']; }
class Fi_String_View extends Lattice\View {
    protected static $defaults = ['kind' => Fi_Service::class];
    public function view () { echo is_string($this['kind']) ? 'string' : 'object'; }
}
class Fi_Shell_View extends Lattice\View {
    protected static $defaults = ['header' => Fi_String_View::class];
    protected static $required = ['header'];
    public function view () { echo 'rendered'; }
}
class Fi_Tag_View extends Lattice\View {
    protected static $defaults = ['tag' => 'Fi_Not_A_Class_Anywhere'];
    public function view () { echo $this['tag']; }
}
class Fi_Skip_Declarer extends Lattice\View { protected static $skip_inject = ['x']; }
class Fi_Required_String extends Lattice\View { protected static $defaults = ['order' => Fi_Service::class]; protected static $required = ['order']; }
class Fi_Bad_Target extends Lattice\View { protected static $injections = ['thing' => Fi_Plain::class]; }

final class View_Inject_Test extends TestCase {
    public function test_an_inject_entry_resolves_an_id (): void {
        $this->assertSame('Fi_Service#7', (string) new Fi_Show_View(['service' => 7]));
    }
    public function test_an_absent_inject_key_resolves_from_context (): void {
        $this->assertSame('Fi_Service#NULL', (string) new Fi_Show_View());
    }
    public function test_an_instance_given_is_kept (): void {
        $this->assertSame("Fi_Service#'given'", (string) new Fi_Show_View(['service' => Fi_Service::get_instance('given')]));
    }
    public function test_an_inject_key_is_a_declared_param (): void {
        $this->assertArrayHasKey('service', Fi_Show_View::get_defaults());
        $this->assertSame(['service' => Fi_Service::class], Fi_Show_View::get_injections());
    }
    public function test_a_class_string_default_stays_a_string (): void {
        $this->assertSame('string', (string) new Fi_String_View());
    }
    public function test_a_child_narrows_an_inherited_entry (): void {
        $this->assertSame('Fi_Sub_Service#3', (string) new Fi_Narrow_View(['service' => 3]));
    }
    public function test_a_child_default_does_not_cancel_an_inherited_entry (): void {
        $this->assertSame("Fi_Service#'kept'", (string) new Fi_Valued_View());
    }
    public function test_a_required_injected_key_that_does_not_resolve_renders_nothing (): void {
        $this->assertSame('', (string) new Fi_Required_View(['service' => 'missing']));
        $this->assertSame('Fi_Service#5', (string) new Fi_Required_View(['service' => 5]));
    }
    public function test_a_required_key_defaulting_to_a_view_class_renders (): void {
        $this->assertSame('rendered', (string) new Fi_Shell_View());
    }
    public function test_a_plain_string_default_reaches_no_autoloader (): void {
        $asked = [];
        $spy   = function (string $name) use (&$asked) { $asked[] = $name; };
        spl_autoload_register($spy);
        try { $out = (string) new Fi_Tag_View(); } finally { spl_autoload_unregister($spy); }
        $this->assertSame('Fi_Not_A_Class_Anywhere', $out);
        $this->assertSame([], $asked);
    }
    /** @return array<string, array{class-string, string}> */
    public static function audits (): array {
        return [
            'skip_inject declared' => [Fi_Skip_Declarer::class, '$skip_inject'],
            'required class string' => [Fi_Required_String::class, 'never injected'],
            'required view class' => [Fi_Shell_View::class, 'test emptiness in condition()'],
            'inject target without get_instance' => [Fi_Bad_Target::class, 'not a class with get_instance()'],
        ];
    }
    #[\PHPUnit\Framework\Attributes\DataProvider('audits')]
    public function test_strict_reports_at_boot (string $class, string $needle): void {
        $class::static_init();
        if (!Lattice\Strict::enabled()) { Lattice\Strict::audit($class); $this->assertTrue(true); return; }
        try { Lattice\Strict::audit($class); $this->fail("no violation for {$class}"); }
        catch (Lattice\Strict_Violation $e) { $this->assertStringContainsString($needle, $e->getMessage()); }
    }
}
