<?php

namespace PrestaFlow\Tests\Unit\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use PrestaFlow\Library\Expects\Expect;
use PrestaFlow\Library\Tests\TestsSuite;

/**
 * What a failed test does to the tests after it: skip them all (default),
 * none of them (skipWhenFailed(false)), or only the rest of its dataset
 * (skipWhenFailed('dataset')). Runs the suite loop without a browser.
 */
final class ContinueOnFailureTest extends TestCase
{
    /**
     * Two tests per dataset: the first fails for the datasets marked 'broken'.
     *
     * @param list<array<string, mixed>> $datasets
     * @return list<string> one state per executed test, in run order
     */
    private function runSuite(bool|string|null $skipWhenFailed, array $datasets): array
    {
        $suite = new class (loadGlobals: false, getBrowser: false) extends TestsSuite {};

        $suite
            ->it('first step', function () {
                Expect::that($this->getParam('broken'))->equals(false);
            })
            ->it('second step', function () {
                Expect::that(true)->equals(true);
            });

        if ($datasets !== []) {
            $suite->with($datasets);
        }
        if ($skipWhenFailed !== null) {
            $suite->skipWhenFailed($skipWhenFailed);
        }

        $suite->run(cli: true, mode: TestsSuite::OUTPUT_JSON);

        return array_map(fn (array $test) => $test['state'], $suite->tests);
    }

    private const DATASETS = [
        ['broken' => true],
        ['broken' => false],
        ['broken' => true],
    ];

    public function test_default_skips_every_later_test(): void
    {
        $this->assertSame(
            ['fail', 'skipped', 'skipped', 'skipped', 'skipped', 'skipped'],
            $this->runSuite(null, self::DATASETS)
        );
    }

    public function test_false_runs_every_test(): void
    {
        $this->assertSame(
            ['fail', 'pass', 'pass', 'pass', 'fail', 'pass'],
            $this->runSuite(false, self::DATASETS)
        );
    }

    public function test_dataset_scope_skips_only_the_rest_of_the_failed_dataset(): void
    {
        $this->assertSame(
            ['fail', 'skipped', 'pass', 'pass', 'fail', 'skipped'],
            $this->runSuite(TestsSuite::SKIP_DATASET, self::DATASETS)
        );
    }

    public function test_dataset_scope_without_datasets_behaves_like_the_default(): void
    {
        $suite = new class (loadGlobals: false, getBrowser: false) extends TestsSuite {};
        $suite
            ->it('fails', fn () => Expect::that(1)->equals(2))
            ->it('after', fn () => Expect::that(1)->equals(1))
            ->skipWhenFailed(TestsSuite::SKIP_DATASET)
            ->run(cli: true, mode: TestsSuite::OUTPUT_JSON);

        $this->assertSame(['fail', 'skipped'], array_map(fn ($t) => $t['state'], $suite->tests));
    }

    public function test_unknown_scope_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new class (loadGlobals: false, getBrowser: false) extends TestsSuite {})->skipWhenFailed('suite');
    }
}
