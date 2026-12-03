<?php
use PHPUnit\Framework\TestCase;
class Fx_Service { public $id; public static function get_instance (mixed $id = null) { if ($id === 'missing') return null; $s = new static(); $s->id = $id; return $s; } }
class Fx_Base_View extends Lattice\View {
    protected static $defaults = ['wrapper' => true, 'classes' => ['base'], 'attr' => ['role' => 'none', 'id' => 'b']];
    protected static $merge    = ['classes', 'attr'];
    public function view () : void { echo implode(' ', $this['classes']); }
}
class Fx_Card_View extends Fx_Base_View { protected static $defaults = ['title' => '', 'classes' => ['card'], 'attr' => ['id' => 'c']]; protected static $injections = ['source' => Fx_Service::class]; }
class Fx_Product_Card extends Fx_Card_View { protected static $defaults = ['classes' => ['product-card']]; protected static $merge = ['styles']; protected static $injections = ['owner' => Fx_Service::class]; }
class Fx_Service_View extends Lattice\View {
    protected static $defaults    = ['kind' => Fx_Service::class, 'label' => ''];
    protected static $injections  = ['service' => Fx_Service::class];
    protected static $required    = ['service'];
    public function params (array &$p) : void { parent::params($p); $p['label'] = $p['service']->id; }
    public function view () : void { echo get_class($this['service']), '#', var_export($this['service']->id, true), '|', $this['kind']; }
}
class Fx_Bare_View extends Lattice\View { public function view () : void { echo is_string($this['x']) ? 'string' : 'object'; } }
class Fx_Deriving_View extends Lattice\View {
    protected static $defaults = ['n' => 1];
    public function params (array &$p) : void { parent::params($p); $p['n']++; }
    public function view () : void { echo $this['n']; }
}
final class View_Params_Test extends TestCase {
    public function test_defaults_accumulate_up_the_chain_and_merge_keys_combine (): void {
        $this->assertSame(['wrapper' => true, 'classes' => ['base', 'card', 'product-card'], 'attr' => ['role' => 'none', 'id' => 'c'], 'title' => '', 'source' => null, 'owner' => null], Fx_Product_Card::get_defaults());
    }
    public function test_merge_lists_and_inject_maps_accumulate (): void {
        $this->assertSame(['classes', 'attr', 'styles'], Fx_Product_Card::get_merge_keys());
        $this->assertSame(['source' => Fx_Service::class, 'owner' => Fx_Service::class], Fx_Product_Card::get_injections());
    }
    public function test_construction_merges_merge_keys_and_replaces_the_rest (): void {
        $view = new Fx_Product_Card(['classes' => ['extra', 'card'], 'attr' => ['id' => 'x'], 'title' => 'T']);
        $this->assertSame(['base', 'card', 'product-card', 'extra'], $view['classes']);
        $this->assertSame(['role' => 'none', 'id' => 'x'], $view['attr']);
        $this->assertSame('T', $view['title']);
        $this->assertSame('base card product-card extra', (string) $view);
    }
    public function test_an_inject_entry_is_resolved_and_a_class_string_default_stays_a_string (): void {
        $this->assertSame('Fx_Service#7|Fx_Service', (string) new Fx_Service_View(['service' => 7]));
        $this->assertSame('Fx_Service#NULL|Fx_Service', (string) new Fx_Service_View());
    }
    public function test_an_instance_given_is_kept (): void {
        $service = Fx_Service::get_instance('given');
        $this->assertSame("Fx_Service#'given'|Fx_Service", (string) new Fx_Service_View(['service' => $service]));
    }
    public function test_a_required_injected_key_that_does_not_resolve_renders_nothing (): void {
        $this->assertSame('', (string) new Fx_Service_View(['service' => 'missing']));
    }
    public function test_no_defaults_injects_nothing (): void {
        $this->assertSame('string', (string) new Fx_Bare_View(['x' => Fx_Service::class]));
    }
    public function test_a_print_leaves_the_view_as_configured (): void {
        $view = new Fx_Deriving_View();
        $this->assertSame('2', (string) $view);
        $this->assertSame('2', (string) $view);
        $this->assertSame(1, $view['n']);
    }
}
