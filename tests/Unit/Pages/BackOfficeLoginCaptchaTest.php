<?php

namespace PrestaFlow\Tests\Unit\Pages;

use PHPUnit\Framework\TestCase;
use PrestaFlow\Library\Pages\v9\BackOffice\Login\Page as LoginPage;

final class FakeCaptchaEvaluation
{
    public function __construct(private mixed $value)
    {
    }

    public function getReturnValue(?int $timeout = null): mixed
    {
        return $this->value;
    }
}

final class FakeCaptchaBrowserPage
{
    public function __construct(private FakeCaptchaLoginPage $owner)
    {
    }

    public function evaluate(string $js): FakeCaptchaEvaluation
    {
        if (str_contains($js, 'cf-turnstile-response')) {
            $this->owner->captchaPolls++;
            $this->owner->captchaJs = $js;
            $this->owner->log[] = 'captcha poll';

            return new FakeCaptchaEvaluation(
                !$this->owner->tokenNeverComes && $this->owner->captchaPolls >= $this->owner->tokenOnPoll
            );
        }

        // Issue de la connexion : vue tout de suite.
        return new FakeCaptchaEvaluation(true);
    }
}

/**
 * Formulaire de connexion protégé par un captcha invisible (Turnstile,
 * reCAPTCHA, hCaptcha) : le widget remplit son champ caché après coup, le
 * clic doit attendre ce jeton.
 */
final class FakeCaptchaLoginPage extends LoginPage
{
    public int $captchaPolls = 0;
    public int $tokenOnPoll = 1;
    public bool $tokenNeverComes = false;
    public string $captchaJs = '';
    public array $log = [];

    public function getPage()
    {
        return new FakeCaptchaBrowserPage($this);
    }

    public function setValue($selector, $value)
    {
        $this->log[] = 'set '.$selector;
    }

    public function click($selector, $nth = 1)
    {
        $this->log[] = 'click '.$selector;
    }

    public function waitForPageReload()
    {
        $this->log[] = 'reload';
    }
}

final class BackOfficeLoginCaptchaTest extends TestCase
{
    private function page(): FakeCaptchaLoginPage
    {
        $page = new FakeCaptchaLoginPage(
            locale: 'en',
            patchVersion: '9.2.0',
            globals: [
                'PS_VERSION' => '9.2.0',
                'LOCALE' => 'en',
                'PREFIX_LOCALE' => false,
                'BO' => ['URL' => 'http://localhost/admin-dev/', 'EMAIL' => 'a@b.c', 'PASSWD' => 'x'],
                'FO' => ['URL' => 'http://localhost/', 'EMAIL' => 'a@b.c', 'PASSWD' => 'x'],
                'DEBUG' => false,
                'VERBOSE' => false,
            ],
            customs: []
        );
        $page->captchaTokenInterval = 1;

        return $page;
    }

    public function testLoginWaitsForTheCaptchaTokenBeforeClicking(): void
    {
        $page = $this->page();
        $page->tokenOnPoll = 3;

        $page->login();

        $this->assertSame(
            ['set #email', 'set #passwd', 'captcha poll', 'captcha poll', 'captcha poll', 'click #submit_login', 'reload'],
            $page->log
        );
        $this->assertTrue($page->captchaTokenSeen);
    }

    public function testTheWaitAlsoRunsWithoutNavigationWait(): void
    {
        $page = $this->page();
        $page->tokenOnPoll = 2;

        $page->login(waitForNavigation: false);

        $this->assertSame(
            ['set #email', 'set #passwd', 'captcha poll', 'captcha poll', 'click #submit_login'],
            $page->log
        );
    }

    public function testTheConditionCoversTurnstileRecaptchaAndHcaptcha(): void
    {
        $page = $this->page();

        $page->login();

        $this->assertStringContainsString('cf-turnstile-response', $page->captchaJs);
        $this->assertStringContainsString('g-recaptcha-response', $page->captchaJs);
        $this->assertStringContainsString('h-captcha-response', $page->captchaJs);
        // Pas de champ captcha dans le formulaire : rien à attendre.
        $this->assertStringContainsString('length === 0', $page->captchaJs);
    }

    public function testATokenThatNeverComesStillSubmitsAndIsRecorded(): void
    {
        $page = $this->page();
        $page->tokenNeverComes = true;
        $page->captchaTokenTimeout = 50;

        $page->login();

        $this->assertContains('click #submit_login', $page->log);
        $this->assertFalse($page->captchaTokenSeen);
    }

    public function testAZeroTimeoutDisablesTheWait(): void
    {
        $page = $this->page();
        $page->captchaTokenTimeout = 0;

        $page->login();

        $this->assertSame(0, $page->captchaPolls);
        $this->assertNull($page->captchaTokenSeen);
    }

    public function testTheDefaultTimeoutIsFifteenSeconds(): void
    {
        $this->assertSame(15000, $this->page()->captchaTokenTimeout);
    }
}
