<?php

namespace PrestaFlow\Library\Tests\Suites\Scenarios;

use PrestaFlow\Library\Tests\TestsSuite;
use PrestaFlow\Library\Utils\Env;

class EnsureModule extends TestsSuite
{
    protected $groups = ['modules'];

    public function init()
    {
        $this
        ->describe('Make sure a module is installed and enabled')
        ->scenario(\PrestaFlow\Library\Scenarios\EnsureModule::class, [
            'module' => Env::get('PRESTAFLOW_MODULE', 'blockwishlist'),
        ]);
    }
}
