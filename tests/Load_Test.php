<?php
use PHPUnit\Framework\TestCase;
final class Load_Test extends TestCase {
    public function test_the_second_copy_report_names_the_version_the_define_sets (): void {
        $load = (string) file_get_contents(__DIR__ . '/../load.php');
        $this->assertSame(1, preg_match("/define\('LATTICE_VERSION', *'([^']+)'\)/", $load, $define));
        $this->assertSame(1, preg_match("/'the copy of Lattice ([^ ]+) in '/", $load, $report));
        $this->assertSame($define[1], $report[1]);
    }
}
