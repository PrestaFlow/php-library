<?php

namespace PrestaFlow\Library\Tests\Suites\Modules;

use PrestaFlow\Library\Expects\Expect;
use PrestaFlow\Library\Pages\v9\BackOffice\Modules\ImageSlider\Page as ImageSliderPage;
use PrestaFlow\Library\Scenarios\EnsureModule;
use PrestaFlow\Library\Tests\TestsSuite;

/**
 * Image slider (ps_imageslider): a slide disabled in the back office leaves
 * the home carousel, and comes back once enabled again.
 *
 * 1. the module is installed and enabled (fixture);
 * 2. the first active slide of the list is picked; the home slide count is
 *    remembered;
 * 3. the slide is disabled: the home carousel has one slide fewer, without
 *    its title;
 * 4. the slide is enabled again: the carousel is back to its count.
 *
 * Nothing is created or deleted. The last step runs even when an earlier one
 * failed, once a slide was picked. Titles are compared as the back office
 * lists them, so the back office and the front office are expected in the
 * same language (PRESTAFLOW_LOCALE). A run interrupted between steps 3 and 4
 * leaves the slide disabled: the suite cannot tell it from a merchant's
 * choice.
 */
class ImageSliderTest extends TestsSuite
{
    protected $groups = ['modules', 'demo', 'imageslider'];

    public function init()
    {
        $locale = $this->getLocale();

        $this
        ->describe('Image slider module: a slide disabled in the back office leaves the home carousel')
        // A failing step must not skip the last one, which restores the shop.
        ->skipWhenFailed(false)
        ->scenario(EnsureModule::class, ['module' => 'ps_imageslider', 'locale' => $locale]);

        $this->importPage('BackOffice\Modules');
        $this->importPage('BackOffice\Modules\ImageSlider');
        $this->importPage('FrontOffice\Home');

        extract($this->pages);

        $openConfiguration = function () use ($backOfficeModulesPage) {
            $backOfficeModulesPage->goToPage('index');
            $backOfficeModulesPage->goTo();
            $backOfficeModulesPage->searchModule('ps_imageslider');

            Expect::that($backOfficeModulesPage->openConfiguration('ps_imageslider'))->equals(true);
        };

        $this
        ->it('pick an active slide shown on the home page', function () use ($openConfiguration, $backOfficeModulesImageSliderPage, $frontOfficeHomePage) {
            $openConfiguration();
            $slide = ImageSliderPage::pickActiveSlide($backOfficeModulesImageSliderPage->getSlides());
            if ($slide === null) {
                $this->skipWithReason('The image slider has no active slide to disable.', skipRemaining: true);
            }
            $this->store('slide', $slide);

            $frontOfficeHomePage->goToPage('home');
            $titles = $frontOfficeHomePage->getSlideTitles();
            if ($titles === []) {
                $this->skipWithReason('The home page shows no image slider (.carousel-item): is ps_imageslider hooked on displayHome?', skipRemaining: true);
            }
            $this->store('slideCount', count($titles));
            if ($slide['title'] !== '') {
                Expect::that(in_array($slide['title'], $titles, true))->equals(true);
            }
        })
        ->it('disable the slide', function () use ($openConfiguration, $backOfficeModulesImageSliderPage) {
            $slide = $this->retrieve('slide');
            if ($slide === null || $this->retrieve('slideCount') === null) {
                // Never disable a slide whose home state was not recorded.
                $this->skipWithReason('No slide and home slide count were recorded: nothing is changed.');
            }

            $openConfiguration();
            Expect::that($backOfficeModulesImageSliderPage->setSlideActive($slide['id'], false))->equals(true);
        })
        ->it('the home carousel has one slide fewer', function () use ($frontOfficeHomePage) {
            $frontOfficeHomePage->goToPage('home');
            $titles = $frontOfficeHomePage->getSlideTitles();
            Expect::that(count($titles))->equals($this->retrieve('slideCount') - 1);

            $title = $this->retrieve('slide')['title'];
            if ($title !== '') {
                Expect::that(in_array($title, $titles, true))->equals(false);
            }
        })
        ->it('enable the slide again', function () use ($openConfiguration, $backOfficeModulesImageSliderPage, $frontOfficeHomePage) {
            $slide = $this->retrieve('slide');
            if ($slide === null) {
                return; // no slide was picked, so none was disabled
            }

            $openConfiguration();
            Expect::that($backOfficeModulesImageSliderPage->setSlideActive($slide['id'], true))->equals(true);

            $frontOfficeHomePage->goToPage('home');
            Expect::that(count($frontOfficeHomePage->getSlideTitles()))->equals($this->retrieve('slideCount'));
        });
    }
}
