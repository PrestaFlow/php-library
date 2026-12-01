<?php

namespace PrestaFlow\Library\Scenarios;

use PrestaFlow\Library\Expects\Expect;

/**
 * Make sure a module is installed and enabled, through the Module Manager.
 *
 * A fixture, like EnsureTestAccount and SwitchTheme: what it guarantees is
 * the END STATE, so a module already installed and enabled is a legitimate
 * pass. A module that is not on the shop at all fails here, with its name,
 * instead of surfacing later as a click on a selector that matches nothing.
 *
 * PrestaShop 1.7: the Module Manager only lists INSTALLED modules, so a
 * disabled module is enabled here, but a module that is not installed fails
 * at "present on the shop": install it first (Modules > Module selection).
 */
class EnsureModule extends Scenario
{
    public $params = [
        'locale' => 'en',
        // Technical name (blockwishlist, ps_emailsubscription…). Required.
        'module' => null,
    ];

    public function steps($testSuite)
    {
        $module = $this->params['module'] ?? null;
        if (!is_string($module) || $module === '') {
            throw new \InvalidArgumentException('EnsureModule : le paramètre "module" est obligatoire.');
        }

        $testSuite->params['locale'] = $this->params['locale'] ?? 'en';

        $testSuite->importPage('BackOffice\Login');
        $testSuite->importPage('BackOffice\Modules');

        extract($testSuite->pages);

        $testSuite
        ->it('log in on the BackOffice', function () use ($backOfficeLoginPage) {
            $backOfficeLoginPage->goToPage('login');
            $backOfficeLoginPage->login();

            Expect::that($backOfficeLoginPage->isLoggedIn())->equals(true);
        })
        ->it("find the module {$module} in the Module Manager", function () use ($backOfficeModulesPage, $module) {
            $backOfficeModulesPage->goTo();
            $backOfficeModulesPage->searchModule($module);

            Expect::that($backOfficeModulesPage->isListed($module))
                ->equals(true, "module {$module} présent sur la boutique");
        })
        ->it("make sure {$module} is installed and enabled", function () use ($backOfficeModulesPage, $module) {
            Expect::that($backOfficeModulesPage->install($module))
                ->equals(true, "module {$module} installé");
            Expect::that($backOfficeModulesPage->enable($module))
                ->equals(true, "module {$module} actif");
        });

        return $testSuite;
    }
}
