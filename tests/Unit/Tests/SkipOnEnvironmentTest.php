<?php

namespace PrestaFlow\Tests\Unit\Tests;

use PHPUnit\Framework\TestCase;
use PrestaFlow\Library\Expects\Expect;
use PrestaFlow\Library\Tests\TestsSuite;

/** skipOn(): a test skipped on some environments of the project (PRESTAFLOW_ENVIRONMENT). */
final class SkipOnEnvironmentTest extends TestCase
{
    private ?string $saved = null;

    protected function setUp(): void
    {
        $this->saved = $_ENV['PRESTAFLOW_ENVIRONMENT'] ?? null;
    }

    protected function tearDown(): void
    {
        $this->environment($this->saved);
    }

    private function environment(?string $name): void
    {
        if ($name === null) {
            unset($_ENV['PRESTAFLOW_ENVIRONMENT']);
            putenv('PRESTAFLOW_ENVIRONMENT');

            return;
        }
        $_ENV['PRESTAFLOW_ENVIRONMENT'] = $name;
        putenv('PRESTAFLOW_ENVIRONMENT=' . $name);
    }

    /** @return array{0: list<string>, 1: TestsSuite} */
    private function runOn(?string $environment, array $datasets = []): array
    {
        $this->environment($environment);
        $suite = new class (loadGlobals: false, getBrowser: false) extends TestsSuite {};
        $suite
            ->it('everywhere', fn () => Expect::that(true)->equals(true))
            ->it('not on production yet', fn () => Expect::that(false)->equals(true))
            ->skipOn(['Production', 'principal'], 'module not deployed')
            ->it('after it', fn () => Expect::that(true)->equals(true));
        if ($datasets !== []) {
            $suite->with($datasets);
        }

        $suite->run(cli: true, mode: TestsSuite::OUTPUT_JSON);

        return [array_map(fn (array $test) => $test['state'], $suite->tests), $suite];
    }

    public function test_the_test_is_skipped_on_a_listed_environment_whatever_the_case(): void
    {
        [$states] = $this->runOn('  production ');

        $this->assertSame(['pass', 'skip', 'pass'], $states);
    }

    public function test_the_skip_says_where_and_why(): void
    {
        [, $suite] = $this->runOn('Principal');

        $this->assertSame('skip', $suite->tests[1]['state']);
        $this->assertStringContainsString('Skipped on Principal: module not deployed', json_encode($suite->tests[1], JSON_UNESCAPED_UNICODE));
    }

    public function test_the_test_runs_on_another_environment_and_without_any(): void
    {
        $this->assertSame(['pass', 'fail', 'skipped'], $this->runOn('Preprod')[0]);
        $this->assertSame(['pass', 'fail', 'skipped'], $this->runOn(null)[0]);
    }

    public function test_each_dataset_keeps_the_skip(): void
    {
        [$states] = $this->runOn('Production', [['n' => 1], ['n' => 2]]);

        $this->assertSame(['pass', 'skip', 'pass', 'pass', 'skip', 'pass'], $states);
    }

    public function test_skip_on_needs_a_test_before_it_and_a_name(): void
    {
        $suite = new class (loadGlobals: false, getBrowser: false) extends TestsSuite {};
        try {
            $suite->skipOn('Production');
            $this->fail('skipOn() before it() must throw');
        } catch (\LogicException) {
        }

        $this->expectException(\InvalidArgumentException::class);
        $suite->it('a', fn () => null)->skipOn(['Production', ' ']);
    }
}
