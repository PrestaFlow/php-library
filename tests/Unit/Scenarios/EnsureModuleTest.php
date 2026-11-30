<?php

namespace PrestaFlow\Tests\Unit\Scenarios;

use PHPUnit\Framework\TestCase;

final class EnsureModuleTest extends TestCase
{
    public function testScenarioAndSuiteExist(): void
    {
        $scenario = 'PrestaFlow\\Library\\Scenarios\\EnsureModule';
        $suite = 'PrestaFlow\\Library\\Tests\\Suites\\Scenarios\\EnsureModule';

        $this->assertTrue(is_subclass_of($scenario, 'PrestaFlow\\Library\\Scenarios\\Scenario'));
        $this->assertTrue(is_subclass_of($suite, 'PrestaFlow\\Library\\Tests\\TestsSuite'));

        $groups = (new \ReflectionClass($suite))->getDefaultProperties()['groups'] ?? [];
        $this->assertContains('modules', $groups);
    }

    public function testModuleHasNoDefault(): void
    {
        $params = (new \ReflectionClass('PrestaFlow\\Library\\Scenarios\\EnsureModule'))
            ->getDefaultProperties()['params'] ?? [];

        $this->assertArrayHasKey('module', $params);
        $this->assertNull($params['module'], 'a fixture that silently picks a module proves nothing');
    }
}
