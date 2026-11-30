<?php

namespace PrestaFlow\Tests\Unit\Pages;

use PHPUnit\Framework\TestCase;

final class BackOfficeSearchAliasesTest extends TestCase
{
    private const PAGE = 'PrestaFlow\\Library\\Pages\\v9\\BackOffice\\ShopParameters\\Search\\Page';

    private function make(): object
    {
        $class = self::PAGE;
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

    public function testAnAliasIsLowercaseLettersAndDigitsOnly(): void
    {
        $class = self::PAGE;
        $this->assertSame('pfdemoalias', $class::validateAlias('pfdemoalias'));
        $this->assertSame('pfdemoalias', $class::validateAlias(' PfDemoAlias '));

        $this->expectException(\InvalidArgumentException::class);
        $class::validateAlias('Pf demo"');
    }

    public function testTheAliasesCellIsSplitAndNormalized(): void
    {
        $class = self::PAGE;
        $this->assertSame(['bloose', 'blues'], $class::splitAliases("bloose,   Blues\n"));
        $this->assertSame([], $class::splitAliases('  '));
    }

    public function testTermsCompareWithoutCaseOrSpaces(): void
    {
        $class = self::PAGE;
        $this->assertTrue($class::sameTerm(' Blouse ', 'blouse'));
        $this->assertTrue($class::sameTerm('Imprimé', 'imprimé'));
        $this->assertTrue($class::sameTerm('imprime', 'Imprimé'));
        $this->assertSame('imprime', $class::normalizeTerm(' Imprimé '));
        $this->assertFalse($class::sameTerm('blouse', 'blouses'));
    }

    public function testDeclaresTheGridAndFormSelectors(): void
    {
        $selectors = $this->make()->selectors;
        $this->assertSame('#subtab-AdminAliases', $selectors['aliasesTab']);
        $this->assertSame('#alias_grid_table tbody tr', $selectors['gridRow']);
        $this->assertSame('#alias_${column}', $selectors['gridFilter']);
        $this->assertSame('#page-header-desc-configuration-add', $selectors['addLink']);
        $this->assertSame('#search_term_search', $selectors['formSearchTerm']);
        $this->assertSame('#save-button', $selectors['formSaveButton']);
    }

    public function testHasTheAliasActions(): void
    {
        $page = $this->make();
        foreach (['goTo', 'findTermOf', 'hasAlias', 'addAlias', 'removeAlias'] as $method) {
            $this->assertTrue(method_exists($page, $method), $method);
        }
    }
}
