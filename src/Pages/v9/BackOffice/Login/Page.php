<?php

namespace PrestaFlow\Library\Pages\v9\BackOffice\Login;

use PrestaFlow\Library\Exceptions\SkipTestException;
use PrestaFlow\Library\Pages\Common\BackOffice\Page as BasePage;

class Page extends BasePage
{
    public string $pageTitle = 'PrestaShop';

    /**
     * Plafond (ms) de l'attente de l'issue de la connexion dans login().
     * 60 s pour un run (premier tableau de bord lent en CI, voir
     * waitForLoginOutcome()). Quand $loginOutcomeDeadline est posée, il borne
     * encore le temps restant (cas d'horloges divergentes).
     */
    public int $loginOutcomeTimeout = 60000;

    /**
     * Échéance (ms monotones, l'horloge de nowMs()) de l'attente de l'issue dans
     * login() : le plafond vaut alors le temps restant après le rechargement,
     * borné par $loginOutcomeTimeout, 1 s au moins. null (défaut, et toujours
     * pendant un run) : $loginOutcomeTimeout.
     * Posée par VisualTestsSuite::openBackOfficeCheckpoint() : un rechargement
     * court laisse le reste du budget à l'issue.
     */
    public ?int $loginOutcomeDeadline = null;

    /**
     * Issue de la dernière connexion de login() : true = vue (session ouverte
     * ou alerte d'erreur), false = plafond atteint sans issue, null = pas encore
     * attendue. isLoggedIn() reste le constat de la session.
     */
    public ?bool $loginOutcomeSeen = null;

    /**
     * Plafond (ms) de l'attente du jeton d'un captcha invisible avant le clic
     * de login() (voir waitForCaptchaToken()). 0 désactive l'attente.
     */
    public int $captchaTokenTimeout = 15000;

    /** Intervalle (ms) entre deux lectures du champ du jeton. */
    public int $captchaTokenInterval = 200;

    /**
     * Jeton du captcha à la dernière connexion de login() : true = rempli (ou
     * pas de captcha), false = plafond atteint, champ vide, null = pas attendu.
     */
    public ?bool $captchaTokenSeen = null;

    public function defineSelectors()
    {
        return [
            // Login header selectors
            'loginHeaderBlock' => '#login-header',
            // Login Form selectors
            'emailInput' => '#email',
            'passwordInput' => '#passwd',
            'submitLoginButton' => '#submit_login',
            // PS9: bootstrap-style .alert-danger replaces the legacy #error block.
            'alertDangerDiv' => '.alert-danger',
            'alertDangerTextBlock' => '.alert-danger',
            //
            'employeeInfosDropDown' => '#employee_infos a',
            // PS9: employee dropdown lives inside this container (collapsed by default).
            'headerEmployeeContainer' => '#header-employee-container',
            'logoutLink' => '#header_logout',
            // Champs cachés où les captchas invisibles (Turnstile, reCAPTCHA,
            // hCaptcha) déposent leur jeton, une fois le défi passé.
            'captchaTokenInputs' => '[name="cf-turnstile-response"], [name="g-recaptcha-response"], [name="h-captcha-response"]',
        ];
    }

    public function defineMessages()
    {
        return [
            'loginErrorText' => $this->translate('The employee does not exist, or the password provided is incorrect.'),
        ];
    }

    /**
     * Enter credentials and submit login form
     */
    public function login($email = null, $password = null, $waitForNavigation = true)
    {
        // Issue de CETTE connexion seulement : sans attente, elle reste inconnue.
        $this->loginOutcomeSeen = null;
        $this->captchaTokenSeen = null;
        if ($email === null) {
            $email = $this->getGlobal('BO_EMAIL');
        }
        if ($password === null) {
            $password = $this->getGlobal('BO_PASSWD');
        }
        if ((string) $email === '' || (string) $password === '') {
            throw new SkipTestException(
                'No back-office account configured: set PRESTAFLOW_BO_EMAIL and PRESTAFLOW_BO_PASSWD'
                . ' (the project\'s back-office credentials).',
                skipRemaining: true
            );
        }

        $this->setValue($this->getSelector('emailInput'), $email);
        $this->setValue($this->getSelector('passwordInput'), $password);

        if ($this->captchaTokenTimeout > 0) {
            $this->captchaTokenSeen = $this->waitForCaptchaToken($this->captchaTokenTimeout, $this->captchaTokenInterval);
        }

        // Wait for navigation if login is successful
        if ($waitForNavigation) {
            $this->click($this->getSelector('submitLoginButton'));
            $this->waitForPageReload();
            // Le plafond du run borne l'échéance : une échéance lue sur une autre
            // horloge que nowMs() ne peut pas allonger l'attente au-delà.
            $timeout = $this->loginOutcomeDeadline === null
                ? $this->loginOutcomeTimeout
                : max(1000, min($this->loginOutcomeTimeout, $this->loginOutcomeDeadline - $this->nowMs()));
            $this->loginOutcomeSeen = $this->waitForLoginOutcome($timeout);
        } else {
            $this->click($this->getSelector('submitLoginButton'));
        }
    }

    /** Horloge monotone en millisecondes, celle de $loginOutcomeDeadline (surchargée en test unitaire). */
    protected function nowMs(): int
    {
        return intdiv(hrtime(true), 1_000_000);
    }

    /**
     * Wait until an invisible captcha on the login form has written its token.
     *
     * Turnstile, reCAPTCHA and hCaptcha write their token into a hidden field
     * (cf-turnstile-response, g-recaptcha-response, h-captcha-response) a
     * moment after the page loads. A click before that posts an empty token,
     * the shop refuses the login, and the error reads like wrong credentials.
     *
     * Without any such field the condition holds on the first poll, so a shop
     * without a captcha pays one evaluate. On timeout the login is still
     * submitted: its outcome reports the refusal, and captchaTokenSeen says why.
     * This only waits for the widget: a challenge that needs a human (checkbox,
     * puzzle) never fills the field. For a test shop, use the provider's test
     * keys, which always pass.
     */
    public function waitForCaptchaToken(int $timeout = 15000, int $interval = 200): bool
    {
        return $this->waitForJsCondition(
            sprintf(
                '(function(){var f=Array.prototype.slice.call(document.querySelectorAll(%s));'
                . 'return f.length === 0 || f.every(function(e){return (e.value || "").trim() !== "";});})()',
                json_encode($this->getSelector('captchaTokenInputs'))
            ),
            $timeout,
            $interval
        );
    }

    /**
     * Wait until the login has an outcome: the logout link (session open) or
     * an error alert with text in it (credentials refused).
     *
     * waitForPageReload() alone is a fixed 10 s, and isLoggedIn() then looks
     * for 5 s more. The first dashboard after a cache clear can take longer
     * than that on a loaded CI runner: the session was open, the dashboard was
     * still loading, and the login was reported as refused (PS 9.2, reproduced
     * with a CPU-throttled shop). Waiting on the outcome costs nothing when
     * the shop is fast — either signal ends the wait as soon as it shows — and
     * the ceiling is only reached by a shop that is actually broken.
     *
     * The alert must have TEXT: 1.7 and 8 ship an empty .alert-danger in the
     * login page (see getLoginError()). Returns whether an outcome was seen;
     * callers still assert with isLoggedIn() / getLoginError().
     */
    public function waitForLoginOutcome(int $timeout = 60000, int $interval = 200): bool
    {
        return $this->waitForJsCondition(
            sprintf(
                '!!document.querySelector(%s) || (function(){var e=document.querySelector(%s);return !!e && e.textContent.trim() !== "";})()',
                json_encode($this->getSelector('logoutLink')),
                json_encode($this->getSelector('alertDangerTextBlock'))
            ),
            $timeout,
            $interval
        );
    }

    /**
     * Whether an employee session is actually open.
     *
     * login() fills the form and clicks, but asserts nothing: with wrong
     * credentials it completes just as quietly as with good ones, and every
     * later back-office step then silently does nothing while still reporting
     * success. Callers should assert on this instead of trusting login().
     *
     * The logout link is the marker: it only exists for an authenticated
     * employee. Deliberately NOT headerEmployeeContainer — that id belongs to
     * the 9.0-era header and is absent from 9.2, where a probe of a live
     * dashboard returns #header-employee-container: 0 but #header_logout: 1.
     */
    public function isLoggedIn(): bool
    {
        return $this->elementIsVisible($this->getSelector('logoutLink'), 5000);
    }

    /**
     * The error the login form shows, once it actually shows one.
     *
     * The wait is on CONTENT, not on presence, because presence proves nothing
     * on half the supported versions. 1.7 and 8 submit the admin login over
     * AJAX (`<form action="#">`, driven by js/admin/login.js) and ship the
     * container empty in the initial HTML:
     *
     *     <div id="error" class="hide alert alert-danger"></div>
     *
     * A presence wait finds that node on the first poll and reads "" whenever
     * the XHR has not landed yet — which, measured across repeated runs, hit
     * both outcomes on both versions. 9 does a real POST and only renders
     * .alert-danger on the error response, so presence was sufficient there
     * and a content wait is equally correct.
     *
     * Falling through on timeout rather than throwing keeps the failure where
     * it belongs: the caller asserts on the message and fails with its own
     * message, instead of a timeout thrown from inside a getter.
     */
    public function getLoginError(int $timeout = 10000, int $interval = 100)
    {
        $selector = $this->getSelector('alertDangerTextBlock');

        $this->waitForJsCondition(
            sprintf(
                '(function(){var e=document.querySelector(%s);return !!e && e.textContent.trim() !== "";})()',
                json_encode($selector)
            ),
            $timeout,
            $interval
        );

        return $this->getTextContent($selector);
    }

    /**
     * Log the employee out by following the back office's own logout link.
     *
     * This used to navigate to {BO_URL}logout, which is a Symfony route on 9
     * and nothing at all on 1.7 and 8: their legacy dispatcher ignores the
     * path and serves the dashboard, so logout() returned having done nothing
     * and the employee stayed authenticated. Unauthenticated, that same URL
     * 302s to the login page, which is why probing it with curl never showed
     * the defect — only a browser holding a live session does.
     *
     * The fix deliberately does NOT branch on the version, in either of the
     * two places it could have. Overriding logout() in the v7 and v8 page
     * objects would spread one behaviour across three classes, and branching
     * on getMinorVersion() here would hardcode URL shapes we cannot build
     * anyway: 1.7 and 8 need a live `token`, 9 a live `_token`, and both would
     * have to be read off #header_logout regardless. So we use the href the
     * shop itself put there. #header_logout is the same selector, carrying a
     * correct version-specific href, on 1.7.8, 8.2 and 9.2 alike: each version
     * resolves its own difference and the page object stays version-agnostic.
     *
     * Not being logged in is an error, not a no-op — the previous silence is
     * precisely what hid this.
     */
    public function logout()
    {
        $selector = $this->getSelector('logoutLink');

        $href = $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);return e && e.href ? e.href : null;})()',
            json_encode($selector)
        ))->getReturnValue();

        if (!is_string($href) || $href === '') {
            throw new \RuntimeException(
                'Cannot log out: no logout link found at "' . $selector . '". '
                . 'The back office is most likely not authenticated.'
            );
        }

        $this->goToUrl($href);
    }
}
