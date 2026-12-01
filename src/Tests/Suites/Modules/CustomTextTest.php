<?php

namespace PrestaFlow\Library\Tests\Suites\Modules;

use PrestaFlow\Library\Expects\Expect;
use PrestaFlow\Library\Pages\v9\BackOffice\Modules\CustomText\Page as CustomTextPage;
use PrestaFlow\Library\Scenarios\EnsureModule;
use PrestaFlow\Library\Tests\TestsSuite;

/**
 * Custom text block (ps_customtext): what the merchant writes in the back
 * office is what the home page shows.
 *
 * 1. the module is installed and enabled (fixture);
 * 2. the home page shows the custom text block;
 * 3. a unique marker paragraph is appended to the text of every language;
 * 4. the home page shows the marker;
 * 5. the original text is put back, and the marker is gone from the home.
 *
 * The last step runs even when an earlier one failed, and only once the text
 * was changed. A marker left by an interrupted run is removed before the
 * original text is remembered, so the restore never keeps one.
 */
class CustomTextTest extends TestsSuite
{
    protected $groups = ['modules', 'demo', 'customtext'];

    public function init()
    {
        $locale = $this->getLocale();

        $this
        ->describe('Custom text module: the text written in the back office shows on the home page')
        // A failing step must not skip the last one, which restores the shop.
        ->skipWhenFailed(false)
        ->scenario(EnsureModule::class, ['module' => 'ps_customtext', 'locale' => $locale]);

        $this->importPage('BackOffice\Modules');
        $this->importPage('BackOffice\Modules\CustomText');
        $this->importPage('FrontOffice\Home');

        extract($this->pages);

        $openConfiguration = function () use ($backOfficeModulesPage) {
            $backOfficeModulesPage->goToPage('index');
            $backOfficeModulesPage->goTo();
            $backOfficeModulesPage->searchModule('ps_customtext');

            Expect::that($backOfficeModulesPage->openConfiguration('ps_customtext'))->equals(true);
        };

        $this
        ->it('the home page shows the custom text block', function () use ($frontOfficeHomePage) {
            $frontOfficeHomePage->goToPage('home');
            $text = $frontOfficeHomePage->getCustomText();
            if ($text === null) {
                $this->skipWithReason('The home page has no custom text block (#custom-text): is ps_customtext hooked on displayHome?', skipRemaining: true);
            }
            $this->store('homeText', $text);
        })
        ->it('append a unique marker to the text', function () use ($openConfiguration, $backOfficeModulesCustomTextPage) {
            $openConfiguration();
            $original = array_map([CustomTextPage::class, 'stripMarkers'], $backOfficeModulesCustomTextPage->getTexts());
            Expect::that(count($original))->isGreaterThan(0);
            $this->store('originalTexts', $original);

            $marker = CustomTextPage::newMarker();
            $this->store('marker', $marker);
            $backOfficeModulesCustomTextPage->setTexts(array_map(
                fn (string $html) => CustomTextPage::withMarker($html, $marker),
                $original
            ));
            Expect::that($backOfficeModulesCustomTextPage->save())->equals(true);
        })
        ->it('the home page shows the marker', function () use ($frontOfficeHomePage) {
            $frontOfficeHomePage->goToPage('home');
            Expect::that((string) $frontOfficeHomePage->getCustomText())->contains($this->retrieve('marker'));
        })
        ->it('put the original text back', function () use ($openConfiguration, $backOfficeModulesCustomTextPage, $frontOfficeHomePage) {
            $original = $this->retrieve('originalTexts');
            if ($original === null) {
                return; // the text was never changed
            }

            $openConfiguration();
            $backOfficeModulesCustomTextPage->setTexts($original);
            Expect::that($backOfficeModulesCustomTextPage->save())->equals(true);

            $frontOfficeHomePage->goToPage('home');
            Expect::that((string) $frontOfficeHomePage->getCustomText())->notContains(CustomTextPage::MARKER_PREFIX);
            Expect::that($frontOfficeHomePage->getCustomText())->equals($this->retrieve('homeText'));
        });
    }
}
