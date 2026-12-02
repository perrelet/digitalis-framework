<?php
use PHPUnit\Framework\TestCase;
use Lattice\Strict;
use Lattice\Strict_Violation;
final class Strict_Walk_Test extends TestCase {
    private function caught (callable $run): ?Strict_Violation {
        try { $run(); } catch (Strict_Violation $violation) { return $violation; }
        return null;
    }
    public function test_a_walk_answers_its_callable_and_an_unbalanced_end_is_a_no_op (): void {
        Strict::end_walk(true);
        $this->assertSame(7, Strict::walk(fn () => 7));
    }
    public function test_a_violation_thrown_mid_walk_keeps_the_findings_queued_before_it (): void {
        if (!Strict::enabled()) { $this->assertNull($this->caught(fn () => Strict::walk(fn () => Strict::violation('Fx_First', 'queued first.', 'Fix.')))); return; }
        $violation = $this->caught(fn () => Strict::walk(function () {
            Strict::violation('Fx_First', 'queued first.', 'Fix one.');
            Strict::fail('Fx_Second', 'thrown second.', 'Fix two.');
        }));
        $this->assertStringContainsString('queued first', $violation?->getMessage() ?? '');
        $this->assertStringContainsString('thrown second', $violation->getMessage());
        $this->assertStringContainsString('thrown second', $violation->getPrevious()?->getMessage() ?? '');
    }
    public function test_a_completed_inner_walk_flushes_with_the_outer_once (): void {
        if (!Strict::enabled()) { $this->assertTrue(true); return; }
        $after_inner = false;
        $violation = $this->caught(function () use (&$after_inner) { Strict::walk(function () use (&$after_inner) {
            Strict::walk(fn () => Strict::violation('Fx_Inner', 'inner finding.', 'Fix.'));
            $after_inner = true;
            Strict::violation('Fx_Outer', 'outer finding.', 'Fix.');
        }); });
        $this->assertTrue($after_inner);
        $this->assertStringStartsWith('2 strict violation(s)', $violation?->getMessage() ?? '');
    }
    public function test_an_inner_walk_aborted_by_an_error_drops_its_own_findings_only (): void {
        if (!Strict::enabled()) { $this->assertTrue(true); return; }
        $violation = $this->caught(fn () => Strict::walk(function () {
            Strict::violation('Fx_Kept', 'outer finding.', 'Fix.');
            try { Strict::walk(function () { Strict::violation('Fx_Dropped', 'inner finding.', 'Fix.'); throw new RuntimeException('stop'); }); } catch (RuntimeException) {}
        }));
        $this->assertStringStartsWith('1 strict violation(s)', $violation?->getMessage() ?? '');
        $this->assertStringContainsString('outer finding', $violation->getMessage());
    }
    public function test_nested_aborted_walks_list_every_finding_once (): void {
        if (!Strict::enabled()) { $this->assertTrue(true); return; }
        $violation = $this->caught(fn () => Strict::walk(function () {
            Strict::violation('Fx_A', 'first.', 'Fix.');
            Strict::walk(function () { Strict::violation('Fx_B', 'second.', 'Fix.'); Strict::fail('Fx_C', 'third.', 'Fix.'); });
        }));
        $this->assertStringStartsWith('3 strict violation(s)', $violation?->getMessage() ?? '');
        $this->assertSame(1, substr_count($violation->getMessage(), 'strict violation(s)'));
    }
    public function test_a_frame_left_open_inside_a_walk_does_not_silence_later_violations (): void {
        if (!Strict::enabled()) { $this->assertTrue(true); return; }
        try { Strict::walk(function () { Strict::begin_walk(); throw new RuntimeException('leak'); }); } catch (RuntimeException) {}
        $this->assertNotNull($this->caught(fn () => Strict::violation('Fx_After', 'after.', 'Fix.')));
    }
    public function test_a_violation_outside_a_walk_surfaces_at_once (): void {
        if (!Strict::enabled()) { $this->assertTrue(true); return; }
        $this->assertNotNull($this->caught(fn () => Strict::violation('Fx_Alone', 'alone.', 'Fix.')));
        $this->assertSame(3, Strict::walk(fn () => 3));
    }
}
