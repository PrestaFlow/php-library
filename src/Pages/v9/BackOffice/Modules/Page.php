<?php

namespace PrestaFlow\Library\Pages\v9\BackOffice\Modules;

use PrestaFlow\Library\Pages\Common\BackOffice\Page as BasePage;

/**
 * Module Manager ("Modules > Module Manager").
 *
 * Every module is a card carrying its state in data attributes
 * (data-tech-name, data-installed, data-active): this page reads those
 * rather than button labels, which are translated.
 *
 * The admin URLs of a module carry a security token. A hand-built
 * `controller=AdminModules&configure=…` is answered with an "Invalid security
 * token" page, so the configuration URL is always READ from the card's
 * "Configure" link, never assembled.
 */
class Page extends BasePage
{
    public string $pageTitle = 'Module manager';
    public string $menuSelector = '#subtab-AdminModulesSf';
    public string $parentMenuSelector = '#subtab-AdminParentModulesSf';

    public function defineSelectors()
    {
        return [
            'pageHeading' => '.page-title',
            'searchInput' => '#module-search-bar',
            'searchButton' => '#module-search-button',
            'moduleCard' => '.module-item[data-tech-name="${module}"]',
            'installButton' => '.module-item[data-tech-name="${module}"] .module_action_menu_install',
            'enableButton' => '.module-item[data-tech-name="${module}"] .module_action_menu_enable',
            'configureLink' => '.module-item[data-tech-name="${module}"] a[href*="/action/configure/"], .module-item[data-tech-name="${module}"] a[href*="configure="]',
        ];
    }

    public function goTo(): void
    {
        $this->goToSubMenu($this->parentMenuSelector, $this->menuSelector);
    }

    /**
     * The card selector for a technical name. The name is spliced into a CSS
     * attribute selector, so anything outside [A-Za-z0-9_] — which no module
     * technical name contains — is refused rather than escaped.
     */
    public function moduleCardSelector(string $name): string
    {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
            throw new \InvalidArgumentException(sprintf('Nom technique de module invalide : %s', $name));
        }

        return $this->getSelector('moduleCard', ['module' => $name]);
    }

    /**
     * Filter the list on the technical name, so the card is rendered and
     * clickable (the manager folds long categories).
     */
    public function searchModule(string $name): void
    {
        $this->setValue($this->getSelector('searchInput'), $name);
        $this->click($this->getSelector('searchButton'));
        $this->elementIsVisible($this->moduleCardSelector($name), 5000);
    }

    public function isListed(string $name): bool
    {
        return $this->cardAttribute($name, 'data-tech-name') !== null;
    }

    public function isInstalled(string $name): bool
    {
        return $this->cardAttribute($name, 'data-installed') === '1';
    }

    public function isEnabled(string $name): bool
    {
        return $this->cardAttribute($name, 'data-active') === '1';
    }

    public function install(string $name): bool
    {
        return $this->runCardAction($name, 'installButton', 'isInstalled');
    }

    public function enable(string $name): bool
    {
        return $this->runCardAction($name, 'enableButton', 'isEnabled');
    }

    /**
     * The "Configure" link of the card, token included, or null when the
     * module has no configuration page (or is not installed).
     */
    public function getConfigurationUrl(string $name): ?string
    {
        $this->moduleCardSelector($name);
        $selector = json_encode($this->getSelector('configureLink', ['module' => $name]));
        $href = $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);return e&&e.href?e.href:null;})()',
            $selector
        ))->getReturnValue();

        return is_string($href) && $href !== '' ? $href : null;
    }

    public function openConfiguration(string $name): bool
    {
        $url = $this->getConfigurationUrl($name);
        if ($url === null) {
            return false;
        }

        $this->getPage()->navigate($url)->waitForNavigation(\HeadlessChromium\Page::DOM_CONTENT_LOADED, $this->navigationTimeout);

        return true;
    }

    /**
     * Open a module's configuration page in one call, on 1.7, 8 and 9 alike:
     * dashboard (the menu is read from there), Module Manager, search, then
     * the card's own "Configure" link. Never a hand-built URL: 8 needs the
     * AdminModules `token` (not the dashboard's), 9 a `_token`, and the card
     * carries the right one. Needs an open back-office session.
     *
     * Returns false when the module has no configuration page or is not installed.
     */
    public function goToConfiguration(string $name): bool
    {
        $this->moduleCardSelector($name);
        $this->goToPage('index');
        $this->goTo();
        $this->searchModule($name);

        return $this->openConfiguration($name);
    }

    private function cardAttribute(string $name, string $attribute): ?string
    {
        $value = $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);return e?e.getAttribute(%s):null;})()',
            json_encode($this->moduleCardSelector($name)),
            json_encode($attribute)
        ))->getReturnValue();

        return is_string($value) ? $value : null;
    }

    /**
     * Click a card action, then judge the result on a FRESH Module Manager:
     * the action is an AJAX call whose in-page re-rendering is not a contract,
     * the card attributes after a reload are.
     */
    private function runCardAction(string $name, string $buttonKey, string $stateMethod): bool
    {
        if ($this->{$stateMethod}($name)) {
            return true;
        }

        $button = $this->getSelector($buttonKey, ['module' => $name]);
        $this->click($button);
        // The button disappears once the action succeeded (the menu is
        // re-rendered with the next possible action). A timeout here is not
        // fatal: the reload below is the verdict.
        $this->waitForJsCondition('!document.querySelector(' . json_encode($button) . ')', 30000);

        // Installing or enabling a module rebuilds the Symfony container
        // cache, and the next back-office request can answer HTTP 500 while
        // it does (same trap as Theme::reopenUntilReady): reopen until the
        // manager is back before judging.
        for ($try = 1; $try <= 3; ++$try) {
            $this->goTo();
            if ($this->elementIsVisible($this->getSelector('searchInput'), 5000)) {
                break;
            }
        }
        $this->searchModule($name);

        return $this->{$stateMethod}($name);
    }
}
