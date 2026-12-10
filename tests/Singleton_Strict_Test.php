<?php
use PHPUnit\Framework\TestCase;
use Lattice\Strict;
use Lattice\Strict_Violation;
final class Singleton_Strict_Test extends TestCase {
    private function audit (string $class): string {
        try { Strict::audit($class); } catch (Strict_Violation $violation) { return $violation->getMessage(); }
        return '';
    }
    public function test_an_init_left_on_a_singleton_is_reported_once_on_the_class_that_declares_it (): void {
        if (!Strict::enabled()) { $this->assertSame('', $this->audit(Fx_Init_Singleton::class)); return; }
        $message = $this->audit(Fx_Init_Singleton::class);
        $this->assertStringContainsString('Fx_Init_Base (', $message);
        $this->assertStringContainsString('declares init(), which a singleton never calls in 1.0', $message);
        $this->assertSame('', $this->audit(Fx_Init_Base::class));
    }
    public function test_a_singleton_without_init_or_with_a_static_or_private_one_passes (): void {
        $this->assertSame('', $this->audit(Fx_Run_Singleton::class));
        $this->assertSame('', $this->audit(Fx_Static_Init_Singleton::class));
        $this->assertSame('', $this->audit(Fx_Private_Init_Singleton::class));
    }
}
abstract class Fx_Init_Base extends Lattice\Singleton { protected function init () {} }
final class Fx_Init_Singleton extends Fx_Init_Base {}
final class Fx_Run_Singleton extends Lattice\Singleton { public function run () : void {} }
final class Fx_Static_Init_Singleton extends Lattice\Singleton { public static function init () : void {} }
final class Fx_Private_Init_Singleton extends Lattice\Singleton { private function init () : void {} }
