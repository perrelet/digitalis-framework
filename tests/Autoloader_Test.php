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
}
