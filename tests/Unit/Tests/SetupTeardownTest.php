<?php

namespace PrestaFlow\Tests\Unit\Tests;

use PHPUnit\Framework\TestCase;
use PrestaFlow\Library\Expects\Expect;
use PrestaFlow\Library\Tests\TestsSuite;
use PrestaFlow\Tests\Fixtures\Scenarios\RecordingScenario;

/**
 * setup() / teardown() : scénarios de préparation et de remise en état d'une suite
 * (ex. couper puis remettre le reCAPTCHA de connexion d'une préprod).
 */
final class SetupTeardownTest extends TestCase
{
    protected function tearDown(): void
    {
        putenv('PRESTAFLOW_ONLY_TEST');
        unset($_ENV['PRESTAFLOW_ONLY_TEST']);
    }

    private function suite(): TestsSuite
    {
        return new class (loadGlobals: false, getBrowser: false) extends TestsSuite {};
    }

    /** @return array<int, string> "phase:titre=état" */
    private function outcome(TestsSuite $suite): array
    {
        $suite->run(cli: true, mode: TestsSuite::OUTPUT_JSON);

        return array_map(
            fn (array $t) => ($t['phase'] ?? 'test') . ':' . $t['title'] . '=' . $t['state'],
            $suite->tests
        );
    }

    public function test_setup_runs_first_and_teardown_last_whatever_the_declaration_order(): void
    {
        $suite = $this->suite()
            ->teardown(RecordingScenario::class, ['title' => 'remet le reCAPTCHA'])
            ->it('teste la boutique', fn () => Expect::that(1)->equals(1))
            ->setup(RecordingScenario::class, ['title' => 'coupe le reCAPTCHA']);

        $this->assertSame([
            'setup:coupe le reCAPTCHA=pass',
            'test:teste la boutique=pass',
            'teardown:remet le reCAPTCHA=pass',
        ], $this->outcome($suite));
    }

    public function test_setup_and_teardown_run_once_around_every_dataset(): void
    {
        $suite = $this->suite()
            ->setup(RecordingScenario::class, ['title' => 'prépare'])
            ->teardown(RecordingScenario::class, ['title' => 'range'])
            ->it('jeu', fn () => Expect::that(1)->equals(1))
            ->with([['a' => 1], ['a' => 2]]);

        $this->assertSame([
            'setup:prépare=pass',
            'test:jeu=pass',
            'test:jeu=pass',
            'teardown:range=pass',
        ], $this->outcome($suite));
    }

    public function test_a_failed_setup_skips_the_tests_but_not_the_teardown(): void
    {
        $suite = $this->suite()
            ->skipWhenFailed(false) // même en « continuer après un échec »
            ->setup(RecordingScenario::class, ['title' => 'prépare', 'fail' => true])
            ->teardown(RecordingScenario::class, ['title' => 'range'])
            ->it('un', fn () => Expect::that(1)->equals(1))
            ->it('deux', fn () => Expect::that(1)->equals(1));

        $this->assertSame([
            'setup:prépare=fail',
            'test:un=skipped',
            'test:deux=skipped',
            'teardown:range=pass',
        ], $this->outcome($suite));
    }

    public function test_the_teardown_runs_after_a_failed_test(): void
    {
        $suite = $this->suite()
            ->it('casse', fn () => Expect::that(1)->equals(2))
            ->it('après', fn () => Expect::that(1)->equals(1))
            ->teardown(RecordingScenario::class, ['title' => 'range']);

        $this->assertSame([
            'test:casse=fail',
            'test:après=skipped',
            'teardown:range=pass',
        ], $this->outcome($suite));
    }

    public function test_the_teardown_runs_after_a_skip_of_the_remaining_tests(): void
    {
        $suite = $this->suite()
            ->it('sans compte', fn () => $this->skipWithReason('pas de compte', skipRemaining: true))
            ->it('suite', fn () => Expect::that(1)->equals(1))
            ->teardown(RecordingScenario::class, ['title' => 'range']);

        $this->assertSame([
            'test:sans compte=skip',
            'test:suite=skip',
            'teardown:range=pass',
        ], $this->outcome($suite));
    }

    public function test_only_test_keeps_the_setup_and_the_teardown(): void
    {
        $_ENV['PRESTAFLOW_ONLY_TEST'] = 'deux';
        $suite = $this->suite()
            ->setup(RecordingScenario::class, ['title' => 'prépare'])
            ->it('un', fn () => Expect::that(1)->equals(1))
            ->it('deux', fn () => Expect::that(1)->equals(1))
            ->teardown(RecordingScenario::class, ['title' => 'range']);

        $this->assertSame([
            'setup:prépare=pass',
            'test:deux=pass',
            'teardown:range=pass',
        ], $this->outcome($suite));
    }
}
