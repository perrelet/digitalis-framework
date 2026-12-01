<?php
use PHPUnit\Framework\TestCase;
final class Autoloader_Test extends TestCase {
    private static array $objs = [];
    public static function setUpBeforeClass (): void {
        $GLOBALS['fx_order'] = [];
        add_filter('lattice.instantiate', fn ($i, $class) => $class === 'Fx_A' ? false : $i, 10, 2);
        $loader = new class { use Lattice\Autoloader; protected function plugin_is_active (string $dir) { return $dir === 'active'; } };
        $loader->autoload(__DIR__ . '/fixtures/autoload', true, 'php', self::$objs);
        remove_all_filters('lattice.instantiate');
    }
    public function test_walk_order_is_files_before_subdirectories_in_byte_order (): void {
        $this->assertSame(['Fx_Upper', 'make:Fx_Upper', 'Fx_A', 'hello:Fx_B', 'Fx_B', 'Fx_Parent', 'Fx_Named_Abstract', 'Fx_Active'], $GLOBALS['fx_order']);
    }
    public function test_underscore_and_inactive_tilde_directories_are_never_collected (): void {
        $this->assertFalse(class_exists('Fx_Never', false));
        $this->assertFalse(class_exists('Fx_Inactive', false));
        $this->assertTrue(class_exists('Fx_Active', false));
    }
    public function test_instantiation_follows_the_first_declaration_and_the_opt_outs (): void {
        $this->assertSame(['Fx_Upper', 'Fx_B', 'Fx_Active'], array_map(fn ($o) => $o::class, self::$objs));
        $this->assertTrue(class_exists('Fx_A_Second', false));
    }
    private static function lifecycle_loader (): object {
        $GLOBALS['lz_order'] = [];
        return new class { use Lattice\Autoloader; public function map (string $dir) { $this->map_files($this->collect_files(realpath($dir))); $this->register_autoloader(); } };
    }
    private static function walk (object $loader, string $dir): void {
        $objs = [];
        $loader->autoload(__DIR__ . "/fixtures/lifecycle/{$dir}", true, 'php', $objs, false);
    }
    public function test_a_mapped_class_named_outside_any_walk_fires_once_at_its_include (): void {
        $loader = self::lifecycle_loader();
        $loader->map(__DIR__ . '/fixtures/lifecycle/mapped');
        $this->assertTrue(class_exists('Lz_Mapped_Child'));
        $this->assertSame(['Lz_Mapped', 'Lz_Mapped_Child'], $GLOBALS['lz_order']);
        $loader->load_class(realpath(__DIR__ . '/fixtures/lifecycle/mapped/mapped.php'), false);
        $this->assertSame(['Lz_Mapped', 'Lz_Mapped_Child'], $GLOBALS['lz_order']);
    }
    public function test_a_nested_walk_leaves_the_outer_walks_pending_files_to_the_outer_walk (): void {
        $GLOBALS['lz_loader'] = self::lifecycle_loader();
        self::walk($GLOBALS['lz_loader'], 'outer');
        $this->assertSame(['Lz_Nest', 'Lz_Inner', 'Lz_Pending'], $GLOBALS['lz_order']);
    }
    public function test_after_an_aborted_walk_an_unreached_file_fires_at_its_include (): void {
        $loader = self::lifecycle_loader();
        try { self::walk($loader, 'aborted'); $this->fail('the walk did not abort'); } catch (RuntimeException $e) { $this->assertSame('lz abort', $e->getMessage()); }
        $this->assertSame([], $GLOBALS['lz_order']);
        $this->assertTrue(class_exists('Lz_Unreached'));
        $this->assertSame(['Lz_Unreached'], $GLOBALS['lz_order']);
        try { $loader->load_class(realpath(__DIR__ . '/fixtures/lifecycle/aborted/a-throws.php'), false); $this->fail('a lifecycle that threw did not fire again'); } catch (RuntimeException $e) { $this->assertSame('lz abort', $e->getMessage()); }
    }
    public function test_a_walked_file_fires_once_per_loader (): void {
        $loader = self::lifecycle_loader();
        self::walk($loader, 'twice');
        $loader->load_class(realpath(__DIR__ . '/fixtures/lifecycle/twice/twice.php'), false);
        $this->assertSame(['Lz_Twice'], $GLOBALS['lz_order']);
    }
    public function test_two_loaders_mapping_one_file_fire_it_once_each (): void {
        $first = self::lifecycle_loader();
        $second = self::lifecycle_loader();
        self::walk($first, 'shared');
        self::walk($second, 'shared');
        $this->assertSame(['Lz_Shared', 'Lz_Shared'], $GLOBALS['lz_order']);
    }
}
