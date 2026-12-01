<?php

namespace PrestaFlow\Tests\Unit\Pages;

use PHPUnit\Framework\TestCase;

final class BackOfficeModulesTest extends TestCase
{
    private function make(): object
    {
        $class = 'PrestaFlow\\Library\\Pages\\v9\\BackOffice\\Modules\\Page';
        $globals = [
            'PS_VERSION' => '9.0.0',
            'LOCALE' => 'en',
            'PREFIX_LOCALE' => false,
            'BO' => ['URL' => 'http://localhost/admin/', 'EMAIL' => 'a@b.c', 'PASSWD' => 'x'],
            'FO' => ['URL' => 'http://localhost/', 'EMAIL' => 'a@b.c', 'PASSWD' => 'x'],
            'DEBUG' => false,
            'VERBOSE' => false,
        ];

        return new $class(locale: 'en', patchVersion: '9.0.0', globals: $globals, customs: []);
    }

    public function testCardSelectorTargetsTheTechnicalName(): void
    {
        $this->assertSame(
            '.module-item[data-tech-name="blockwishlist"]',
            $this->make()->moduleCardSelector('blockwishlist')
        );
    }

    public function testCardSelectorRejectsANameThatWouldBreakTheSelector(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->make()->moduleCardSelector('foo"] , body');
    }

    public function testDeclaresTheModuleManagerSelectors(): void
    {
        $selectors = $this->make()->selectors;
        foreach (['searchInput', 'searchButton', 'moduleCard', 'installButton', 'enableButton', 'configureLink'] as $key) {
            $this->assertArrayHasKey($key, $selectors, $key);
        }
        $this->assertSame('#module-search-bar', $selectors['searchInput']);
        $this->assertStringContainsString('a[href*="configure="]', $selectors['configureLink']);
    }

    public function testHasTheModuleActions(): void
    {
        $page = $this->make();
        foreach (['searchModule', 'isListed', 'isInstalled', 'isEnabled', 'install', 'enable', 'getConfigurationUrl', 'openConfiguration'] as $method) {
            $this->assertTrue(method_exists($page, $method), $method);
        }
    }

    public function testGoToConfigurationChainsDashboardManagerSearchAndCard(): void
    {
        $globals = [
            'PS_VERSION' => '8.2.0',
            'LOCALE' => 'en',
            'PREFIX_LOCALE' => false,
            'BO' => ['URL' => 'http://localhost/admin/', 'EMAIL' => 'a@b.c', 'PASSWD' => 'x'],
            'FO' => ['URL' => 'http://localhost/', 'EMAIL' => 'a@b.c', 'PASSWD' => 'x'],
            'DEBUG' => false,
            'VERBOSE' => false,
        ];
        $page = new class(locale: 'en', patchVersion: '8.2.0', globals: $globals, customs: []) extends \PrestaFlow\Library\Pages\v9\BackOffice\Modules\Page {
            public array $log = [];
            public function goToPage($page = null, $params = null) { $this->log[] = 'page '.$page; }
            public function goTo(): void { $this->log[] = 'manager'; }
            public function searchModule(string $name): void { $this->log[] = 'search '.$name; }
            public function openConfiguration(string $name): bool { $this->log[] = 'open '.$name; return true; }
        };

        $this->assertTrue($page->goToConfiguration('ps_emailsubscription'));
        $this->assertSame(
            ['page index', 'manager', 'search ps_emailsubscription', 'open ps_emailsubscription'],
            $page->log
        );
    }

    public function testConfigurationUrlIsReadFromTheCardNotBuilt(): void
    {
        $ref = new \ReflectionMethod($this->make(), 'getConfigurationUrl');
        $lines = file($ref->getFileName());
        $body = implode('', array_slice($lines, $ref->getStartLine() - 1, $ref->getEndLine() - $ref->getStartLine() + 1));

        $this->assertStringContainsString('configureLink', $body);
        $this->assertStringNotContainsString('controller=AdminModules', $body);
    }
}
