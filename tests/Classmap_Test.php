<?php
use Lattice\Classmap;
use PHPUnit\Framework\TestCase;
final class Classmap_Test extends TestCase {
    private string $dir;
    protected function setUp (): void {
        defined('LATTICE_VERSION') || define('LATTICE_VERSION', '0.0.0-test');
        $this->dir = sys_get_temp_dir() . '/lattice-classmap-' . bin2hex(random_bytes(4));
        mkdir("{$this->dir}/a", 0777, true);
        mkdir("{$this->dir}/b");
        $this->edit('a/one.php', 'Cm_One', time() - 100);
        $this->edit('b/two.php', 'Cm_Two', time() - 100);
    }
    protected function tearDown (): void {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $each) $each->isDir() ? rmdir($each->getPathname()) : unlink($each->getPathname());
        rmdir($this->dir);
    }
    private function edit (string $file, string $class, int $mtime): void {
        file_put_contents("{$this->dir}/{$file}", "<?php\nclass {$class} {}\n");
        touch("{$this->dir}/{$file}", $mtime);
        clearstatcache();
    }
    private function boot (string ...$dirs): array {
        $loader = new class { use Lattice\Autoloader; public function map (string $dir) { $path = realpath($dir); $this->map_files($this->collect_files($path), $this->classmap->key($path, true, 'php')); return $this->autoload_declarations; } };
        $loader->use_classmap("{$this->dir}/.classmap.php");
        $names = [];
        foreach ($dirs as $dir) $names += $loader->map("{$this->dir}/{$dir}");
        return array_merge(...array_values($names));
    }
    private function write (): void {
        $all = Classmap::all();
        end($all)->write();
    }
    private function read (string $dir): ?array {
        $path = realpath("{$this->dir}/{$dir}");
        $classmap = new Classmap("{$this->dir}/.classmap.php");
        return $classmap->read($classmap->key($path, true, 'php'), glob("{$path}/*.php"));
    }
    public function test_a_map_written_by_a_boot_answers_its_declarations (): void {
        $this->boot('a');
        $this->write();
        $this->assertSame([realpath("{$this->dir}/a/one.php") => ['Cm_One']], $this->read('a'));
    }
    public function test_a_file_edited_in_place_makes_the_map_stale (): void {
        $this->boot('a');
        $this->write();
        $this->edit('a/one.php', 'Cm_One_Edited', time());
        $this->assertNull($this->read('a'));
    }
    public function test_a_boot_after_an_edit_writes_the_new_declarations (): void {
        $this->boot('a');
        $this->write();
        $this->edit('a/one.php', 'Cm_One_Edited', time());
        $this->assertSame(['Cm_One_Edited'], $this->boot('a'));
        $this->write();
        $this->assertSame([realpath("{$this->dir}/a/one.php") => ['Cm_One_Edited']], $this->read('a'));
    }
    public function test_a_deleted_file_makes_the_map_stale (): void {
        $this->boot('a');
        $this->write();
        unlink("{$this->dir}/a/one.php");
        $this->assertNull($this->read('a'));
    }
    public function test_a_malformed_map_reads_as_stale_and_a_write_replaces_it (): void {
        $key = (new Classmap("{$this->dir}/.classmap.php"))->key(realpath("{$this->dir}/a"), true, 'php');
        foreach ([[$key => 'garbage'], [$key => ['a/one.php' => 'garbage']], [$key => ['a/one.php' => ['mtime' => '1', 'names' => []]]], 'garbage'] as $calls) {
            file_put_contents("{$this->dir}/.classmap.php", "<?php\nreturn " . var_export(['version' => LATTICE_VERSION, 'calls' => $calls], true) . ";\n");
            $this->assertNull($this->read('a'));
            $this->boot('a');
            $this->write();
            $this->assertSame([realpath("{$this->dir}/a/one.php") => ['Cm_One']], $this->read('a'));
        }
    }
    public function test_a_map_of_another_version_is_stale (): void {
        file_put_contents("{$this->dir}/.classmap.php", "<?php\nreturn " . var_export(['version' => '0.0.0-other', 'calls' => []], true) . ";\n");
        $this->assertNull($this->read('a'));
    }
    public function test_a_same_version_map_without_mtimes_is_stale (): void {
        $key = (new Classmap("{$this->dir}/.classmap.php"))->key(realpath("{$this->dir}/a"), true, 'php');
        file_put_contents("{$this->dir}/.classmap.php", "<?php\nreturn " . var_export(['version' => LATTICE_VERSION, 'calls' => [$key => ['a/one.php' => ['Cm_One']]]], true) . ";\n");
        $this->assertNull($this->read('a'));
    }
    public function test_a_write_drops_a_carried_call_whose_file_changed (): void {
        $this->boot('a', 'b');
        $this->write();
        $this->edit('b/two.php', 'Cm_Two_Edited', time());
        $this->boot('a');
        $this->write();
        $this->assertNotNull($this->read('a'));
        $calls = (include "{$this->dir}/.classmap.php")['calls'];
        $this->assertCount(1, $calls);
    }
}
