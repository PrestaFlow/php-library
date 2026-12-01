<?php

namespace PrestaFlow\Tests\Fixtures\Suites\OrphanChrome;

use PrestaFlow\Library\Tests\TestsSuite;

/**
 * Lance un vrai Chrome puis s'arrête sans fin normale de run, selon
 * PRESTAFLOW_FIXTURE_MODE : exit, throw, ou hang (attend d'être tué).
 */
class LaunchesThenStops extends TestsSuite
{
    public function __construct()
    {
        parent::__construct(loadGlobals: true, getBrowser: false);
    }

    public function init()
    {
        TestsSuite::getBrowser();

        switch (getenv('PRESTAFLOW_FIXTURE_MODE')) {
            case 'throw':
                throw new \RuntimeException('suite qui plante après le lancement de Chrome');
            case 'hang':
                touch((string) getenv('PRESTAFLOW_FIXTURE_READY'));
                sleep(60);
                break;
            default:
                exit;
        }
    }
}
