<?php

namespace PrestaFlow\Tests\Unit\Support;

use PHPUnit\Framework\TestCase;
use PrestaFlow\Library\Support\LaunchedBrowsers;
use PrestaFlow\Library\Tests\TestsSuite;

/**
 * Sans Chrome : un faux navigateur est un `php -r sleep()` qui porte, comme
 * Chrome, `--user-data-dir=<profil>` sur sa ligne de commande.
 */
final class LaunchedBrowsersTest extends TestCase
{
    /** @var list<resource> */
    private array $procs = [];

    protected function setUp(): void
    {
        if (!function_exists('posix_kill') || PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('posix requis');
        }
        TestsSuite::scopeBrowserFilesTo('lbtest-' . getmypid() . '-' . bin2hex(random_bytes(3)));
    }

    protected function tearDown(): void
    {
        LaunchedBrowsers::killAll();
        foreach ($this->procs as $p) {
            @proc_terminate($p, 9);
            @proc_close($p);
        }
        @unlink(LaunchedBrowsers::registryPath());
        TestsSuite::scopeBrowserFilesTo(null);
    }

    private function fakeBrowser(string $dir): int
    {
        $p = proc_open(
            [PHP_BINARY, '-r', 'sleep(60);', '--', '--headless', '--user-data-dir=' . $dir],
            [],
            $pipes
        );
        $this->procs[] = $p;
        $pid = proc_get_status($p)['pid'];
        usleep(200000);

        return $pid;
    }

    private function alive(int $pid): bool
    {
        // proc_open : l'enfant reste zombie tant qu'on ne l'a pas attendu.
        foreach ($this->procs as $p) {
            $s = proc_get_status($p);
            if ($s['pid'] === $pid) {
                return $s['running'];
            }
        }

        return @posix_kill($pid, 0);
    }

    public function test_new_profile_dir_is_recorded_and_created(): void
    {
        $dir = LaunchedBrowsers::newProfileDir();

        $this->assertDirectoryExists($dir);
        $this->assertContains($dir, LaunchedBrowsers::recorded());
    }

    public function test_kill_all_stops_every_browser_launched_in_this_scope(): void
    {
        $a = $this->fakeBrowser(LaunchedBrowsers::newProfileDir());
        $b = $this->fakeBrowser(LaunchedBrowsers::newProfileDir());

        $killed = LaunchedBrowsers::killAll();

        $this->assertSame(2, $killed);
        $this->assertFalse($this->alive($a));
        $this->assertFalse($this->alive($b));
        $this->assertSame([], LaunchedBrowsers::recorded());
    }

    public function test_kill_all_removes_profile_dirs(): void
    {
        $dir = LaunchedBrowsers::newProfileDir();
        $this->fakeBrowser($dir);

        LaunchedBrowsers::killAll();

        $this->assertDirectoryDoesNotExist($dir);
    }

    public function test_kill_one_profile_leaves_the_others(): void
    {
        $dirA = LaunchedBrowsers::newProfileDir();
        $dirB = LaunchedBrowsers::newProfileDir();
        $a = $this->fakeBrowser($dirA);
        $b = $this->fakeBrowser($dirB);

        LaunchedBrowsers::kill($dirA);

        $this->assertFalse($this->alive($a));
        $this->assertTrue($this->alive($b));
        $this->assertSame([$dirB], LaunchedBrowsers::recorded());
    }

    public function test_never_kills_a_process_of_another_profile(): void
    {
        $mine = LaunchedBrowsers::newProfileDir();
        $other = sys_get_temp_dir() . '/not-prestaflow-' . bin2hex(random_bytes(3));
        // Le profil d'un autre est un préfixe du nôtre : pas de correspondance partielle.
        $prefix = $this->fakeBrowser(substr($mine, 0, -2));
        $foreign = $this->fakeBrowser($other);

        LaunchedBrowsers::killAll();

        $this->assertTrue($this->alive($prefix));
        $this->assertTrue($this->alive($foreign));
    }

    public function test_reap_stale_kills_browsers_of_a_dead_run_only(): void
    {
        $dir = LaunchedBrowsers::newProfileDir();
        $pid = $this->fakeBrowser($dir);
        $registry = LaunchedBrowsers::registryPath();

        // Un run tué (kill -9) : son registre reste, avec le PID d'un processus mort.
        $deadPid = 999999;
        file_put_contents($registry, $deadPid . "\t" . $dir . "\n");

        // Le run suivant, sous un autre scope, nettoie ce que le mort a laissé.
        TestsSuite::scopeBrowserFilesTo('lbtest-next-' . getmypid());
        $live = LaunchedBrowsers::newProfileDir();
        $livePid = $this->fakeBrowser($live);

        $reaped = LaunchedBrowsers::reapStale();

        // D'autres registres morts du dossier temporaire partagé peuvent s'y ajouter.
        $this->assertGreaterThanOrEqual(1, $reaped);
        $this->assertFalse($this->alive($pid));
        $this->assertTrue($this->alive($livePid));
        $this->assertFileDoesNotExist($registry);
    }

    public function test_kill_owned_by_this_process_covers_every_scope(): void
    {
        $a = $this->fakeBrowser(LaunchedBrowsers::newProfileDir());
        $firstRegistry = LaunchedBrowsers::registryPath();

        TestsSuite::scopeBrowserFilesTo('lbtest-other-' . getmypid());
        $b = $this->fakeBrowser(LaunchedBrowsers::newProfileDir());

        $this->assertGreaterThanOrEqual(2, LaunchedBrowsers::killOwnedByThisProcess());
        $this->assertFalse($this->alive($a));
        $this->assertFalse($this->alive($b));
        $this->assertFileDoesNotExist($firstRegistry);
    }
}
