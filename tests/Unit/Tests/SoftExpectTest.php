<?php

namespace PrestaFlow\Tests\Unit\Tests;

use PHPUnit\Framework\TestCase;
use PrestaFlow\Library\Exceptions\SoftAssertionsException;
use PrestaFlow\Library\Expects\Expect;
use PrestaFlow\Library\Expects\SoftExpect;
use PrestaFlow\Library\Tests\TestsSuite;

/**
 * Expect::soft(): a mismatch is noted instead of thrown, and the it() fails
 * once at its end with every mismatch. No browser: no screenshot is taken.
 */
final class SoftExpectTest extends TestCase
{
    protected function setUp(): void
    {
        Expect::takeSoftFailures();
        Expect::getExpectMessage();
    }

    public function test_soft_notes_mismatches_without_throwing(): void
    {
        $soft = Expect::soft(1);
        $this->assertInstanceOf(SoftExpect::class, $soft);

        $soft->equals(2);
        Expect::soft('a')->equals('a');
        Expect::soft(3)->__('Stock of product 7')->equals(4);

        $failures = Expect::takeSoftFailures();
        $this->assertCount(2, $failures);
        $this->assertStringContainsString('2', $failures[0]);
        $this->assertStringContainsString('Stock of product 7', $failures[1]);
        $this->assertSame([], Expect::takeSoftFailures(), 'taking the failures empties the list');
    }

    public function test_flush_throws_once_with_every_mismatch(): void
    {
        Expect::soft(1)->equals(2);
        Expect::soft(3)->equals(4);

        try {
            Expect::flushSoftFailures();
            $this->fail('flushSoftFailures() must throw when mismatches were noted');
        } catch (SoftAssertionsException $e) {
            $this->assertCount(2, $e->failures);
            $this->assertStringContainsString('2 soft assertions failed', $e->getMessage());
        }

        Expect::flushSoftFailures(); // nothing left: no throw
        $this->addToAssertionCount(1);
    }

    public function test_soft_counts_assertions_like_that(): void
    {
        Expect::getNbAssertions();
        Expect::soft(1)->equals(1);
        Expect::soft(1)->equals(2);
        Expect::takeSoftFailures();

        $this->assertSame(2, Expect::getNbAssertions());
    }

    public function test_suite_fails_the_test_at_its_end_with_every_mismatch(): void
    {
        $reached = false;
        $suite = new class (loadGlobals: false, getBrowser: false) extends TestsSuite {};
        $suite
            ->it('compares the dump', function () use (&$reached) {
                foreach ([[1, 1], [2, 20], [3, 30]] as [$actual, $expected]) {
                    Expect::soft($actual)->__("Row {$expected}")->equals($expected);
                }
                $reached = true;
            })
            ->it('next test', fn () => Expect::that(true)->equals(true))
            ->skipWhenFailed(false)
            ->run(cli: true, mode: TestsSuite::OUTPUT_JSON);

        $this->assertTrue($reached, 'a soft mismatch must not stop the it()');
        $this->assertSame(['fail', 'pass'], array_map(fn ($t) => $t['state'], $suite->tests));
        $this->assertSame(['Row 20', 'Row 30'], $suite->tests[0]['expect']['fail']);
        $this->assertSame([], Expect::takeSoftFailures(), 'nothing leaks into the next test');
        $this->assertSame(4, $suite->getStats()['assertions']);
    }

    public function test_a_hard_failure_after_soft_mismatches_keeps_them(): void
    {
        $suite = new class (loadGlobals: false, getBrowser: false) extends TestsSuite {};
        $suite
            ->it('mixes', function () {
                Expect::soft(1)->__('Soft one')->equals(2);
                throw new \RuntimeException('Hard stop');
            })
            ->run(cli: true, mode: TestsSuite::OUTPUT_JSON);

        $this->assertSame('fail', $suite->tests[0]['state']);
        $this->assertSame(['Soft one', 'Hard stop'], $suite->tests[0]['expect']['fail']);
    }

    public function test_only_soft_passes_keep_the_test_green(): void
    {
        $suite = new class (loadGlobals: false, getBrowser: false) extends TestsSuite {};
        $suite
            ->it('all equal', fn () => Expect::soft(1)->equals(1))
            ->run(cli: true, mode: TestsSuite::OUTPUT_JSON);

        $this->assertSame('pass', $suite->tests[0]['state']);
    }
}
