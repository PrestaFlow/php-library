<?php

namespace PrestaFlow\Tests\Browser;

use PHPUnit\Framework\TestCase;

/**
 * Un run qui ne se termine pas normalement ne doit laisser aucun Chrome
 * keepAlive derrière lui : exit(), exception, signal, ou kill -9 (rattrapé
 * par le run suivant).
 */
final class OrphanChromeBrowserTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        if (PHP_OS_FAMILY === 'Windows' || !function_exists('posix_kill')) {
            $this->markTestSkipped('ps et posix requis');
        }
        $this->tmpDir = sys_get_temp_dir() . '/prestaflow-orphan-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir, 0777, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->tmpDir));
    }

    public function test_a_suite_that_calls_exit_closes_its_chrome(): void
    {
        $before = $this->prestaflowChromes();

        [$code, $out] = $this->runPrestaflow('exit');

        $this->assertNotSame(0, $code, $out);
        $this->assertSame([], array_diff($this->prestaflowChromes(), $before), $out);
    }

    public function test_a_suite_that_throws_closes_its_chrome(): void
    {
        $before = $this->prestaflowChromes();

        [, $out] = $this->runPrestaflow('throw');

        $this->assertSame([], array_diff($this->prestaflowChromes(), $before), $out);
    }

    public function test_sigterm_closes_the_chrome_of_the_run(): void
    {
        $before = $this->prestaflowChromes();
        [$proc, $ready] = $this->start('hang');
        $this->waitFor($ready);
        $this->assertNotSame([], array_diff($this->prestaflowChromes(), $before), 'Chrome lancé');

        proc_terminate($proc, 15);
        $this->waitExit($proc);

        $this->assertSame([], array_diff($this->prestaflowChromes(), $before));
    }

    public function test_the_next_run_reaps_the_chrome_of_a_killed_run(): void
    {
        $before = $this->prestaflowChromes();
        [$proc, $ready] = $this->start('hang');
        $this->waitFor($ready);
        $leaked = array_diff($this->prestaflowChromes(), $before);
        $this->assertNotSame([], $leaked);

        // kill -9 : aucun code PHP ne s'exécute, le Chrome reste.
        proc_terminate($proc, 9);
        $this->waitExit($proc);
        $this->assertNotSame([], array_intersect($this->prestaflowChromes(), $leaked));

        $this->runPrestaflow('exit');

        $this->assertSame([], array_intersect($this->prestaflowChromes(), $leaked));
    }

    /** @return list<int> PID des Chrome principaux lancés avec un profil PrestaFlow */
    private function prestaflowChromes(): array
    {
        $pids = [];
        foreach (explode("\n", (string) shell_exec('ps -axww -o pid= -o args=')) as $line) {
            if (preg_match('/^\s*(\d+)\s+(.*)$/', $line, $m)
                && str_contains($m[2], '--user-data-dir=')
                && str_contains($m[2], 'prestaflow-chrome-')
                && !str_contains($m[2], '--type=')) {
                $pids[] = (int) $m[1];
            }
        }

        return $pids;
    }

    /** @return array{0: resource, 1: string} */
    private function start(string $mode): array
    {
        $ready = $this->tmpDir . '/ready';
        $proc = proc_open(
            [PHP_BINARY, dirname(__DIR__, 2) . '/bin/prestaflow', 'run', '--output=JSON', '--file', dirname(__DIR__) . '/Fixtures/Suites/OrphanChrome'],
            [1 => ['file', $this->tmpDir . '/out', 'w'], 2 => ['file', $this->tmpDir . '/err', 'w']],
            $pipes,
            $this->tmpDir,
            ['PRESTAFLOW_FIXTURE_MODE' => $mode, 'PRESTAFLOW_FIXTURE_READY' => $ready] + getenv()
        );

        return [$proc, $ready];
    }

    /** @return array{int, string} */
    private function runPrestaflow(string $mode): array
    {
        [$proc] = $this->start($mode);
        $code = $this->waitExit($proc);

        return [$code, @file_get_contents($this->tmpDir . '/out') . "\n" . @file_get_contents($this->tmpDir . '/err')];
    }

    /** @param resource $proc */
    private function waitExit($proc): int
    {
        $deadline = microtime(true) + 60;
        do {
            $s = proc_get_status($proc);
            if (!$s['running']) {
                proc_close($proc);

                return $s['exitcode'];
            }
            usleep(100000);
        } while (microtime(true) < $deadline);

        proc_terminate($proc, 9);
        $this->fail('le run ne s\'est pas terminé');
    }

    private function waitFor(string $file): void
    {
        $deadline = microtime(true) + 30;
        while (!file_exists($file)) {
            if (microtime(true) > $deadline) {
                $this->fail('Chrome pas lancé : ' . @file_get_contents($this->tmpDir . '/err'));
            }
            usleep(100000);
        }
    }
}
