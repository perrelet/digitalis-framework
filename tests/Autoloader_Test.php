<?php
use PHPUnit\Framework\TestCase;
use Lattice\Strict;
use Lattice\Strict_Violation;
// Named: an anonymous class's name carries a NUL byte, which cuts an error_log() line at the name.
final class Sk_Loader { use Lattice\Autoloader; }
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
    private static function skip (string $file): string {
        return __DIR__ . "/fixtures/skips/{$file}";
    }
    private function heard (callable $run, mixed &$result = null): string {
        $log = tempnam(sys_get_temp_dir(), 'sk');
        $old = ini_set('error_log', $log);
        try { $result = $run(); } catch (Strict_Violation $violation) { $heard = $violation->getMessage(); } finally { ini_set('error_log', (string) $old); }
        $text = $heard ?? (string) file_get_contents($log);
        unlink($log);
        return $text;
    }
    public function test_an_explicit_path_that_is_not_a_directory_reports_and_loads_nothing (): void {
        $objs = [];
        $heard = $this->heard(fn () => (new Sk_Loader)->autoload(self::skip('missing-dir'), true, 'php', $objs), $result);
        $this->assertStringContainsString('Sk_Loader', $heard);
        $this->assertStringContainsString('autoload() was given ' . self::skip('missing-dir') . ', which is not a directory', $heard);
        if (!Strict::enabled()) $this->assertSame([], $result);
    }
    public function test_a_file_given_to_autoload_is_not_a_directory (): void {
        $heard = $this->heard(fn () => (new Sk_Loader)->autoload(self::skip('nothing.php')), $result);
        $this->assertStringContainsString('nothing.php, which is not a directory', $heard);
        if (!Strict::enabled()) $this->assertSame([], $result);
    }
    public function test_a_missing_file_given_to_load_class_reports (): void {
        $heard = $this->heard(fn () => (new Sk_Loader)->load_class(self::skip('missing.php')), $result);
        $this->assertStringContainsString('load_class() was given ' . self::skip('missing.php') . ', which is not a file.', $heard);
        if (!Strict::enabled()) $this->assertFalse($result);
    }
    public function test_a_class_a_file_scope_condition_stopped_reports (): void {
        $heard = $this->heard(fn () => (new Sk_Loader)->load_class(self::skip('stopped.php')), $result);
        $this->assertStringContainsString('stopped.php declares Sk_Stopped, but including it declared nothing', $heard);
        if (!Strict::enabled()) $this->assertFalse($result);
    }
    public function test_a_class_another_autoloader_supplies_is_never_pulled_and_reports (): void {
        $asked = false;
        $supplier = function ($name) use (&$asked) { if ($name === 'Sk_Supplied') { $asked = true; eval('class Sk_Supplied {}'); } };
        spl_autoload_register($supplier);
        try {
            $heard = $this->heard(fn () => (new Sk_Loader)->load_class(self::skip('supplied.php')), $result);
        } finally {
            spl_autoload_unregister($supplier);
        }
        $this->assertFalse($asked);
        $this->assertFalse(class_exists('Sk_Supplied', false));
        $this->assertStringContainsString('supplied.php declares Sk_Supplied, but including it declared nothing', $heard);
        if (!Strict::enabled()) $this->assertFalse($result);
    }
    public function test_a_trait_file_and_a_file_declaring_nothing_stay_silent (): void {
        $this->assertSame('', $this->heard(fn () => (new Sk_Loader)->load_class(self::skip('trait.php')), $trait));
        $this->assertSame('', $this->heard(fn () => (new Sk_Loader)->load_class(self::skip('nothing.php')), $nothing));
        $this->assertFalse($trait);
        $this->assertFalse($nothing);
        $this->assertTrue(trait_exists('Sk_Trait', false));
    }
    public function test_an_instantiation_the_class_cannot_call_reports (): void {
        $heard = $this->heard(fn () => (new Sk_Loader)->load_class(self::skip('uncallable.php')), $result);
        $this->assertStringContainsString("get_auto_instantiation() or the lattice.instantiate filter answered 'nope', which Sk_Uncallable cannot call", $heard);
        $this->assertStringContainsString(Strict::enabled() ? "Sk_Uncallable (skips/uncallable.php): " : "Lattice: Sk_Uncallable: ", $heard);
        if (!Strict::enabled()) $this->assertFalse($result);
    }
    public function test_an_array_for_a_class_without_declare_reports (): void {
        $heard = $this->heard(fn () => (new Sk_Loader)->load_class(self::skip('no-declare.php'), ['x' => 1]), $result);
        $this->assertStringContainsString('answered an array, which Sk_No_Declare cannot call', $heard);
        if (!Strict::enabled()) $this->assertFalse($result);
    }
    public function test_a_second_class_in_a_file_gets_no_lifecycle_and_nothing_reports (): void {
        $GLOBALS['sk_hello'] = [];
        $objs = [];
        $this->assertSame('', $this->heard(fn () => (new Sk_Loader)->autoload(self::skip('two'), true, 'php', $objs, false)));
        $this->assertSame(['Sk_First'], $GLOBALS['sk_hello']);
    }
}
