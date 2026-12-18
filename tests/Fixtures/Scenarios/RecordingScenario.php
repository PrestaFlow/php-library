<?php

namespace PrestaFlow\Tests\Fixtures\Scenarios;

use PrestaFlow\Library\Expects\Expect;
use PrestaFlow\Library\Scenarios\Scenario;

/** Scénario de test : un it() nommé par le paramètre `title`, qui échoue si `fail`. */
class RecordingScenario extends Scenario
{
    public $params = [
        'title' => 'step',
        'fail'  => false,
    ];

    public function steps($testSuite)
    {
        $fail = (bool) $this->params['fail'];
        $testSuite->it((string) $this->params['title'], function () use ($fail) {
            Expect::that($fail)->equals(false);
        });

        return $testSuite;
    }
}
