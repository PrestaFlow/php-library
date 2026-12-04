<?php

namespace PrestaFlow\Library\Pages;

use Exception;
use HeadlessChromium\Exception\ElementNotFoundException;
use HeadlessChromium\Exception\OperationTimedOut;
use HeadlessChromium\Exception\TargetDestroyed;
use HeadlessChromium\Page as DomPage;
use PrestaFlow\Library\Exceptions\InvalidVersionException;
use PrestaFlow\Library\Exceptions\TimeoutException;
use PrestaFlow\Library\Expects\Expect;
use PrestaFlow\Library\Resolvers\Translations;
use PrestaFlow\Library\Support\ConsoleErrors;
use PrestaFlow\Library\Support\FailedRequests;
use PrestaFlow\Library\Support\Frame;
use PrestaFlow\Library\Tests\TestsSuite;
use PrestaFlow\Library\Traits\Locale;
use PrestaFlow\Library\Utils\TestsPath;


class CommonPage
{
    use Translations;
    use Locale;

    /** Budget par défaut de pixels changés tolérés par un checkpoint visuel. */
    public const DEFAULT_MAX_DIFF_PIXELS = 100;

    /**
     * Délai d'écriture d'une capture visuelle. chrome-php attend 5 s par défaut
     * dans saveToFile() : la toute première capture d'un Chrome qui vient de
     * démarrer l'a dépassé en CI (header, 8.2.8).
     */
    public const SCREENSHOT_TIMEOUT_MS = 30000;

    /**
     * Attente maximale de l'élément d'un checkpoint visuel. La 1re navigation d'un run, sur une
     * boutique encore froide, peut rendre la main sur une page encore blanche : sans attente, le
     * sélecteur était déclaré introuvable en 570 ms (header Desktop d'un run cloud).
     */
    public const VISUAL_ELEMENT_TIMEOUT_MS = 10000;

    /**
     * Attente maximale des images (et polices) de la zone capturée, juste avant
     * chaque capture visuelle : waitForVisualImages(). Au-delà, la capture part
     * quand même, avec un avertissement sur le test. Surcharge :
     * PRESTAFLOW_VISUAL_IMAGES_TIMEOUT (ms, 0 = pas d'attente), ou le paramètre
     * $imagesTimeoutMs de visualCheckpoint() (clé `imagesTimeout` d'un
     * checkpoint de VisualTestsSuite).
     */
    public const DEFAULT_VISUAL_IMAGES_TIMEOUT_MS = 5000;

    /** Plafond de l'attente des images, quelle que soit la configuration. */
    public const MAX_VISUAL_IMAGES_TIMEOUT_MS = 60000;

    /** Début de l'avertissement posé quand des images manquent à l'échéance. */
    public const IMAGES_WARNING_PREFIX = 'Images non chargées';

    /**
     * Avertissement d'une 1re capture aux images non servies (statut `incomplete`) :
     * elle n'est pas enregistrée comme référence.
     */
    public const INCOMPLETE_WARNING = 'Référence non enregistrée : capture incomplète, à recapturer.';

    /**
     * Nombre maximal d'URL d'images cassées relevées par capture
     * (brokenVisualImages(), clé `broken_images` du résultat).
     */
    public const MAX_BROKEN_IMAGES = 20;

    /** Raisons pour lesquelles une page aux images cassées n'est pas rechargée (visualReloadBlocker()). */
    public const RELOAD_DISABLED = 'rechargement désactivé';
    public const RELOAD_NOT_REQUESTED = 'rechargement non demandé';
    public const RELOAD_ALREADY_BROKEN = 'images déjà en erreur après rechargement';
    public const RELOAD_BLOCKED_FORM = 'page issue d\'un formulaire';
    public const RELOAD_BLOCKED_URL = 'adresse non rechargeable';
    public const RELOAD_BLOCKED_UNKNOWN = 'historique de navigation illisible';

    /** Lectures du viewport avant de se rabattre sur la taille configurée (getViewportSize()). */
    private const VIEWPORT_READ_ATTEMPTS = 3;

    protected $customs = [
        'selectors' => [],
        'messages' => [],
        'urls' => [],
    ];

    protected $globals = [];
    public $selectors = [];
    public $messages = [];

    public string $url = '';
    public string $pageTitle = '';

    /**
     * Plafond (ms) des navigations de goToUrl() et, en back-office, de
     * goToPage() / goToMenu() ; null = défaut de chrome-php (30 s). Posé puis
     * rétabli par VisualTestsSuite::openBackOfficeCheckpoint() pour le
     * sélecteur visuel de l'app, qui doit rester sous les 60 s de nginx.
     * FrontOfficePage::goToUrl() redéfinit goToUrl() et ne l'applique pas
     * (goToUrlInPlace(), qui passe par CommonPage::goToUrl(), l'applique).
     */
    public ?int $navigationTimeout = null;

    protected $patchVersion = null;

    public function __construct(string $locale, string $patchVersion, array $globals, array $customs = [])
    {
        $this->initVersion(patchVersion: $patchVersion, globals: $globals);
        $this->globals = $globals;
        $this->customs = array_merge($this->customs, $customs);
        $this->patchVersion = $patchVersion;
        $this->initLocale(locale: $locale);

        /*
        $this->init(
            $locale,
            $patchVersion
        );
        */

        return $this;
    }

    /**
     * Version PrestaShop de cette page : son patchVersion, sinon le
     * PS_VERSION des globals. Appelée en tête des constructeurs, avant que
     * getSelectors()/getMessages() ne choisissent les fichiers par majeure.
     */
    protected function initVersion(string $patchVersion, array $globals): void
    {
        $version = $patchVersion !== '' ? $patchVersion : ($globals['PS_VERSION'] ?? null);

        if (!is_string($version) || $version === '') {
            throw new InvalidVersionException(
                static::class . ' : version PrestaShop inconnue (ni patchVersion ni PS_VERSION dans les globals).'
            );
        }

        $this->exctractVersions($version);
    }

    public function setCustoms(string $type, array $data = [])
    {
        if (isset($this->customs[$type]) && is_array($this->customs[$type])) {
            $this->customs[$type] = array_merge($this->customs[$type], $data);
        } else {
            $this->customs[$type] = $data;
        }

        return $this;
    }

    public function init(string $locale, string $patchVersion): CommonPage
    {
        /*
        $this->initTranslations(
            $locale,
            $patchVersion
        );
        */

        /*
        $this->initUrls(
            $locale
        );
        */

        return $this;
    }

    public function message($message)
    {
        return $this->getMessage($message);
    }

    public function getMessage($message)
    {
        if (isset($this->messages[$message])) {
            return $this->messages[$message];
        }

        return null;
    }

    public function defineSelectors()
    {
        return [];
    }

    public function selector($selector, $replacements = [])
    {
        return $this->getSelector($selector, $replacements);
    }

    public function getSelector($selector, $replacements = [])
    {
        if (isset($this->selectors[$selector])) {
            $selector = $this->selectors[$selector];
            if (is_array($replacements)) {
                foreach ($replacements as $key => $value) {
                    $selector = str_replace('${' . $key . '}', $value, $selector);
                }
            }
            return $selector;
        }

        throw new Exception(sprintf('Selector "%s" is not defined on page "%s"', $selector, $this->getPagePath()));
    }

    /** Chemin de la page tel que rangé dans les JSON (FrontOffice\Registration), sans « \Page ». */
    public function getPagePath(): string
    {
        return (string) preg_replace('#\\\\Page$#', '', $this->getPageName());
    }

    public function __call($name, $arguments)
    {
        // getPage() rouvre une connexion CDP : les trois évaluations d'origine
        // (condition, method_exists, invocation) triplaient chaque appel proxifié.
        $page = $this->getPage();

        if (!is_null($page) && method_exists($page, $name)) {
            return call_user_func_array([$page, $name], $arguments);
        }

        // No browser page yet: keep the historical no-op for real chrome-php
        // methods, but never for a name nobody defines.
        if (is_null($page) && method_exists(DomPage::class, $name)) {
            return null;
        }

        // A typo or a method that lives elsewhere (e.g. waitForNavigation(), which
        // belongs to PageNavigation, not Page) used to be swallowed silently, so
        // the step "passed" without doing anything.
        throw new \BadMethodCallException(sprintf(
            'Call to undefined method %s::%s() (not defined on the page object nor on the chrome-php page).',
            static::class,
            $name
        ));
    }

    public function setGlobals($globals)
    {
        $this->globals = $globals;

        $locale = $this->getGlobal('LOCALE');

        /*
        $this->init(
            $locale,
            $this->patchVersion
        );
        */
    }

    public function getGlobals(): array
    {
        return $this->globals;
    }

    public function setGlobal(string $global, $value)
    {
        $this->globals[$global] = $value;

        if ($global === 'LOCALE') {
            $this->setLocale($value);

            /*
            $this->init(
                $value,
                $this->patchVersion
            );
            */
        }
    }

    /**
     * The theme whose selector variants apply to this page.
     *
     * Read from the globals rather than from a static trait like Locale: page
     * constructors call getSelectors() before importPage() could invoke a
     * setter, so trait-held state would always arrive too late to affect the
     * merge. $this->globals is assigned on the constructor's first line.
     */
    public function getTheme(): string
    {
        $theme = $this->globals['THEME'] ?? '';

        return is_string($theme) && $theme !== '' ? $theme : 'classic';
    }

    public function setTheme(string $theme): void
    {
        $this->globals['THEME'] = $theme;
    }

    /** Set by tests to point the theme loader at fixtures. */
    public array $themeDirs = [];

    /** The last missing-theme warning, kept so callers can surface it. */
    public string $lastThemeWarning = '';

    /**
     * Directories searched for <theme>.json, least specific first.
     *
     * The library's own themes, then the consuming project's — so a project can
     * correct or extend what the library ships without forking it. Mirrors the
     * root that Tests/Selectors/<locale>.json is already read from.
     */
    protected function themeDirectories(): array
    {
        if ($this->themeDirs !== []) {
            return $this->themeDirs;
        }

        return [
            __DIR__ . '/../Themes',
            TestsPath::dir('Themes', $this->globals),
        ];
    }

    /**
     * Selector overrides for the current theme.
     *
     * Classic gets no special case: the loader looks for classic.json like it
     * would for any other theme, finds nothing, and the caller keeps the base
     * map — which already IS Classic. That is what makes "Classic by default" a
     * structural property rather than a branch.
     */
    protected function getThemeSelectors(array $pageNames): array
    {
        $theme = $this->getTheme();
        $selectors = [];
        $found = false;

        $directories = $this->themeDirectories();
        $catalogs = [];

        foreach ($directories as $dir) {
            foreach ($this->themeFiles(rtrim($dir, '/'), $theme) as $path) {
                if (!file_exists($path)) {
                    continue;
                }

                $found = true;
                $decoded = json_decode(file_get_contents($path), true);
                if (!is_array($decoded)) {
                    continue;
                }

                $catalogs[] = $decoded;
            }
        }

        // Least specific first: a block declared on an ancestor page applies to
        // every page that inherits from it, and the concrete page still wins.
        foreach ($this->themePageChains($pageNames) as $chain) {
            foreach ($catalogs as $catalog) {
                $selectors = [...$selectors, ...$this->walkThemeCatalog($catalog, $chain)];
            }
        }

        // Silence here would recreate the failure mode this whole mechanism
        // exists to remove: a suite that looks like it ran and proved nothing.
        if (!$found && $theme !== 'classic') {
            $this->lastThemeWarning = sprintf(
                'No selector file found for theme "%s"; falling back to the Classic base selectors.',
                $theme
            );
        }

        return $selectors;
    }

    /**
     * The selector files of one theme in one directory, least specific first:
     * <theme>.json, then <theme>/<major>.json, <theme>/<major.minor>.json and
     * <theme>/<major.minor.patch>.json for the shop's PrestaShop version.
     *
     * A theme's markup changes between the releases bundled with PrestaShop
     * (Hummingbird 0.2.0 on 9.0, a reworked one on 9.2). <theme>.json holds the
     * latest markup; a version file only restates the selectors that version
     * renders differently. Each selector stays the exact one measured on its
     * version, instead of a union that would match either markup and hide
     * which one the shop really runs. Keyed on PS_VERSION because that is the
     * version the library already requires and resolves its page classes on;
     * a shop running a non-bundled release of a theme corrects it in its own
     * Themes/ directory, which is read after the library's.
     *
     * @return array<int, string>
     */
    protected function themeFiles(string $dir, string $theme): array
    {
        $files = [$dir . '/' . $theme . '.json'];

        $version = $this->globals['PS_VERSION'] ?? '';
        // "9.0.0-rc.1" is a 9.0.0: only the numeric release counts.
        if (!is_string($version) || !preg_match('/^\d+(?:\.\d+)*/', $version, $match)) {
            return $files;
        }

        $parts = [];
        foreach (array_slice(explode('.', $match[0]), 0, 3) as $part) {
            $parts[] = $part;
            $files[] = $dir . '/' . $theme . '/' . implode('.', $parts) . '.json';
        }

        return $files;
    }

    /**
     * The page-name chains whose theme blocks apply to this page, least
     * specific first.
     *
     * Theme overrides used to be keyed on the CONCRETE class alone, so a page
     * that extends a sibling page (Category extends Listing, PricesDrop extends
     * Listing, ...) never saw its parent's overrides even though it inherits
     * every selector the parent defines. Walking class_parents() fixes that.
     *
     * The concrete page keeps going through getPageName() so a subclass that
     * overrides it (tests do) still steers its own lookup.
     *
     * @param array $pageNames the concrete page's chain, as computed by the caller
     * @return array<int, array<int, string>>
     */
    protected function themePageChains(array $pageNames): array
    {
        $chains = [];

        // The area's shared block, least specific of all. A selector declared
        // on the area base (FrontOfficePage's desktopLogo, userInfoLink, ...)
        // is inherited by every page in the area, but its own chain --
        // "FrontOffice\Page" -- is dropped by the guard below, so there was
        // nowhere to theme it once. The alternative was repeating it in all 31
        // page blocks. "_common" cannot collide with a page name: page segments
        // come from class namespaces and never start with an underscore.
        $area = $pageNames[0] ?? '';
        if (is_string($area) && $area !== '' && $area !== 'Page') {
            $chains[] = [$area, '_common'];
        }

        // array_reverse puts the furthest ancestor first, which is the order we
        // want to merge in.
        foreach (array_reverse(array_values(class_parents($this) ?: [])) as $class) {
            $name = preg_replace(
                '#^PrestaFlow\\\\Library\\\\Pages\\\\(?:v\\d+|Common)\\\\#',
                '',
                $class
            );

            if ($name === null || $name === $class) {
                // Not a page class under Pages\v{N}\ or Pages\Common\.
                continue;
            }

            $chains[] = explode('\\', $name);
        }

        $chains[] = $pageNames;

        // Trap 1: "Common\FrontOffice\Page" strips to "FrontOffice\Page". Its
        // walk descends FrontOffice, skips the trailing "Page" and lands on the
        // FrontOffice node -- a map of PAGE NAMES, not selectors. Merging that
        // would inject "Product", "Listing", ... as if they were selector keys.
        // A usable chain names an area AND a page, so anything shorter is dropped.
        $chains = array_values(array_filter(
            $chains,
            fn (array $chain): bool => count(array_filter($chain, fn ($s) => $s !== 'Page')) >= 2
        ));

        // A parent may resolve to the same chain as the child (same names under
        // two version namespaces); merging it twice is harmless but pointless.
        $unique = [];
        foreach ($chains as $chain) {
            $unique[implode('\\', $chain)] = $chain;
        }

        return array_values($unique);
    }

    /**
     * Descend the theme catalog one level per page-name segment, skipping the
     * trailing "Page", and return the selectors found there.
     *
     * Trap 2: only flat string values are selectors. Filtering to strings is the
     * belt to the chain-length braces above -- if a walk ever lands on a node of
     * page blocks again, nested arrays are dropped instead of polluting the map.
     */
    protected function walkThemeCatalog(array $catalog, array $chain): array
    {
        $node = $catalog;

        foreach ($chain as $pageName) {
            if ($pageName === 'Page') {
                continue;
            }
            $node = is_array($node) && isset($node[$pageName]) ? $node[$pageName] : [];
        }

        if (!is_array($node)) {
            return [];
        }

        return array_filter($node, fn ($value): bool => is_string($value));
    }

    public function getGlobal($index)
    {
        $globals = $this->getGlobals();

        if (!str_contains($index, '_')) {
            if (isset($globals[$index])) {
                return $globals[$index];
            }
        } else {
            // Test is, by the way, like PS_VERSION
            if (isset($globals[$index])) {
                return $globals[$index];
            }
            $indexes = explode('_', $index);
            if (is_array($indexes) && count($indexes)) {
                foreach ($indexes as $_index) {
                    if (isset($globals[$_index])) {
                        $globals = $globals[$_index];
                    }
                }
                return $globals;
            }
        }

        return null;
    }

    public function getPage()
    {
        return TestsSuite::getPage();
    }

    /**
     * Iframe d'un autre domaine (paiement Stripe, PayPal…) dont l'URL contient $urlContains,
     * pour y cliquer et taper par sélecteur. Lève une TimeoutException si elle n'apparaît pas.
     * frameUrls() liste les iframes ouvertes pour trouver le motif.
     *
     *   $card = $page->frame('js.stripe.com');
     *   $card->type('#cardNumber', '4242424242424242');
     */
    public function frame(string $urlContains, int $timeout = 10000): Frame
    {
        // Une page masquée répond aux événements souris en ~5 s : voir TestsSuite::bringPageToFront().
        TestsSuite::bringPageToFront();
        $frame = Frame::find($this->getPage(), $urlContains, $timeout);
        if ($frame === null) {
            throw new TimeoutException(sprintf(
                'Aucune iframe dont l\'URL contient « %s » (iframes ouvertes : %s)',
                $urlContains,
                implode(', ', Frame::urls($this->getPage())) ?: 'aucune'
            ));
        }

        return $frame;
    }

    /**
     * URL des iframes d'un autre domaine ouvertes dans le navigateur.
     *
     * @return list<string>
     */
    public function frameUrls(): array
    {
        return Frame::urls($this->getPage());
    }

    /**
     * Erreurs JavaScript relevées sur la page depuis le début du test (exceptions non
     * rattrapées, console.error), une par message distinct. Pour un test strict :
     * Expect::that($page->jsErrors())->isEmpty().
     *
     * @return list<string>
     */
    public function jsErrors(): array
    {
        return array_map(
            fn (array $e) => $e['message'].($e['url'] !== null ? ' ('.$e['url'].($e['line'] !== null ? ':'.$e['line'] : '').')' : ''),
            ConsoleErrors::instance()->errors()
        );
    }

    /**
     * Requêtes réseau en échec depuis le début du test (réponse HTTP ≥ 400, chargement qui
     * n'aboutit pas), une par requête distincte : « POST https://… → 500 ». Pour un test
     * strict : Expect::that($page->failedRequests())->isEmpty().
     *
     * @return list<string>
     */
    public function failedRequests(): array
    {
        return array_map(
            fn (array $r) => $r['method'].' '.$r['url'].' → '.($r['status'] ?? $r['error']),
            FailedRequests::instance()->requests()
        );
    }

    /**
     * Scrolle jusqu'à ce que $selector arrive en haut du viewport. À utiliser
     * juste avant une capture en mode VIEWPORT (visualCheckpoint sans sélecteur,
     * $fullPage=false) pour cadrer la capture sur le contenu utile plutôt que
     * sur le haut de la page (bandeaux promo, cookies, etc.). No-op si le
     * sélecteur est absent — la lib laisse au projet le soin de garantir la
     * présence de l'ancre (waitFor, etc.).
     */
    public function scrollToAnchor(string $selector, int $settleMs = 400): void
    {
        try {
            $selectorJson = json_encode($selector);
            $this->getPage()->evaluate(
                "(function(){"
                . " var el = document.querySelector($selectorJson);"
                . " if (el) { el.scrollIntoView({block: 'start'}); }"
                . "})()"
            );
            usleep($settleMs * 1000);
        } catch (\Throwable $e) {
            // best-effort : l'écart de capture tranchera si le scroll a échoué
        }
    }

    /**
     * Fige les animations avant la capture, comme Playwright
     * (`animations: 'disabled'`) : une animation finie est amenée à son état
     * final (un fondu d'apparition reste visible), une animation infinie est
     * annulée et revient à son état de départ (fond animé, loader…). Couvre
     * les animations et transitions CSS via l'API Web Animations. Best-effort.
     */
    private function settleAnimations(): void
    {
        try {
            $this->getPage()->evaluate(
                \PrestaFlow\Library\Visual\PageScripts::SETTLE_ANIMATIONS
            )->getReturnValue();
        } catch (\Throwable $e) {
            // best-effort : l'écart de capture tranchera si le gel a échoué
        }
    }

    /**
     * Attente des images de la zone, avertissement éventuel sur le test, puis
     * nouveau gel des animations : une image arrivée pendant l'attente peut en
     * lancer (fondu d'un lazyload), comme le défilement de la pleine page
     * (en-tête collant).
     */
    private function prepareVisualImages(string $zone, ?string $selector, ?int $timeoutMs): ?array
    {
        $report = $this->waitForVisualImages($zone, $selector, $timeoutMs);
        if ($report === null) {
            return null;
        }
        if ($report['warning'] !== null) {
            self::addVisualWarning($report['warning']);
        }
        $this->settleAnimations();

        return $report;
    }

    /** Gel des transitions et animations CSS pendant la capture (mise en page du menu BO 9.x). */
    private const FREEZE_CSS = '*, *::before, *::after { transition: none !important; animation: none !important; }';

    /** Ajoute un <style id=…> ; sans effet si $css est vide. */
    private function injectVisualStyle(string $id, string $css): void
    {
        if ($css === '') {
            return;
        }
        $this->getPage()->evaluate(sprintf(
            "(function(){var s=document.createElement('style');s.id=%s;s.textContent=%s;document.head.appendChild(s);})()",
            json_encode($id, JSON_THROW_ON_ERROR),
            json_encode($css, JSON_THROW_ON_ERROR)
        ))->getReturnValue();
    }

    private function removeVisualStyle(string $id): void
    {
        try {
            $this->getPage()->evaluate(sprintf(
                "(function(){var s=document.getElementById('%s');if(s){s.remove();}})()",
                $id
            ))->getReturnValue();
        } catch (\Throwable $e) {
            // best-effort : la page a pu changer entre-temps
        }
    }

    private function applyVisualMasks(array $masks): void
    {
        $masks = array_values(array_filter(array_map('trim', $masks)));
        if ($masks === []) {
            return;
        }
        // Une règle CSS par sélecteur : un sélecteur invalide ne doit pas faire
        // échouer le bloc entier et désactiver le masquage des autres.
        // Les descendants sont masqués aussi : `visibility` se ré-ouvre sur un
        // enfant (ex. Owl Carousel force `.owl-stage { visibility: visible }`).
        // :is() garde groupée une liste « .a, .b » saisie comme un seul masque.
        $css = json_encode(
            implode("\n", array_map(fn ($m) => ":is({$m}), :is({$m}) * { visibility: hidden !important; }", $masks)),
            JSON_THROW_ON_ERROR
        );
        $this->getPage()->evaluate(
            "(function(){var s=document.createElement('style');s.id='pf-visual-masks';s.textContent={$css};document.head.appendChild(s);})()"
        )->getReturnValue();
        // En plus du <style> (qui couvre les éléments insérés ensuite) : inline
        // !important, seul à battre une règle !important en @layer.
        $this->applyVisualInline('masks', $masks, 'visibility', 'hidden', true);
    }

    private function removeVisualMasks(array $masks): void
    {
        if (array_filter(array_map('trim', $masks)) === []) {
            return;
        }
        try {
            $this->getPage()->evaluate(
                "(function(){var s=document.getElementById('pf-visual-masks');if(s){s.remove();}})()"
            )->getReturnValue();
        } catch (\Throwable $e) {
            // best-effort : ne doit jamais masquer l'exception d'origine de la capture
        }
        $this->restoreVisualInline('masks');
    }

    /**
     * Style inline `$prop: $value !important` sur les éléments de $selectors
     * (+ descendants si $deep), valeurs d'origine mémorisées côté page. Le
     * <style> injecté ne suffit pas : une règle !important en @layer
     * (utilitaires Bootstrap de Hummingbird) bat une règle !important hors
     * couche ; l'inline !important gagne toujours. Best-effort.
     */
    private function applyVisualInline(string $kind, array $selectors, string $prop, string $value, bool $deep): void
    {
        try {
            $this->getPage()->evaluate(sprintf(
                '(%s)(%s, %s, %s, %s, %s)',
                \PrestaFlow\Library\Visual\PageScripts::APPLY_INLINE,
                json_encode($kind, JSON_THROW_ON_ERROR),
                json_encode(array_values($selectors), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                json_encode($prop, JSON_THROW_ON_ERROR),
                json_encode($value, JSON_THROW_ON_ERROR),
                json_encode($deep, JSON_THROW_ON_ERROR)
            ))->getReturnValue();
        } catch (\Throwable $e) {
            // best-effort : le <style> injecté reste en place
        }
    }

    /** Restaure les styles inline posés par applyVisualInline() pour $kind (best-effort). */
    private function restoreVisualInline(string $kind): void
    {
        try {
            $this->getPage()->evaluate(sprintf(
                '(%s)(%s)',
                \PrestaFlow\Library\Visual\PageScripts::RESTORE_INLINE,
                json_encode($kind, JSON_THROW_ON_ERROR)
            ))->getReturnValue();
        } catch (\Throwable $e) {
            // best-effort : ne doit jamais masquer l'exception d'origine de la capture
        }
    }

    /** Remet le scroll en haut de page (best-effort). */
    public function scrollToTop(int $settleMs = 0): void
    {
        try {
            $this->getPage()->evaluate('window.scrollTo(0, 0)')->getReturnValue();
            if ($settleMs > 0) {
                usleep($settleMs * 1000);
            }
        } catch (\Throwable $e) {
            // best-effort : l'écart de capture tranchera si le scroll a échoué
        }
    }

    /** Scrolle juste sous l'élément (ex. header) : le viewport commence au contenu utile. */
    public function scrollBelow(string $selector, int $settleMs = 400): void
    {
        try {
            $sel = json_encode($selector, JSON_THROW_ON_ERROR);
            $this->getPage()->evaluate(
                "(function(){window.scrollTo(0, 0);var e=document.querySelector({$sel});if(!e){return;}var r=e.getBoundingClientRect();window.scrollTo(0, r.bottom + window.scrollY);})()"
            )->getReturnValue();
            usleep($settleMs * 1000);
        } catch (\Throwable $e) {
            // best-effort : l'écart de capture tranchera si le scroll a échoué
        }
    }

    /**
     * Attend le chargement complet + polices + images visibles, sans lever si
     * le délai expire. Sont ignorées : les images sans boîte de rendu (masquées
     * par CSS — display:none, bloc caché sur mobile… — elles ne se chargent
     * jamais) et les images lazy hors du viewport. Une image de taille 0×0 mais
     * rendue n'est PAS ignorée : c'est l'état d'une image sans dimensions
     * explicites encore en cours de chargement.
     *
     * @return bool true = page stable, false = délai expiré (capture à prendre quand même)
     */
    public function waitForStable(int $timeout = 5000): bool
    {
        try {
            return $this->waitForJsCondition(
                \PrestaFlow\Library\Visual\PageScripts::STABLE_CONDITION,
                $timeout
            );
        } catch (\Throwable $e) {
            // best-effort : ne doit jamais lever, même en cas d'échec du polling
            return false;
        }
    }

    /**
     * Délai d'attente des images avant une capture : $override s'il est donné,
     * sinon PRESTAFLOW_VISUAL_IMAGES_TIMEOUT (ms) s'il est numérique, sinon
     * DEFAULT_VISUAL_IMAGES_TIMEOUT_MS. Borné à 0..MAX_VISUAL_IMAGES_TIMEOUT_MS ;
     * 0 = pas d'attente.
     */
    public static function visualImagesTimeout(?int $override = null): int
    {
        $value = $override;
        if ($value === null) {
            $raw = \PrestaFlow\Library\Utils\Env::get('PRESTAFLOW_VISUAL_IMAGES_TIMEOUT');
            $raw = is_scalar($raw) ? trim((string) $raw) : '';
            $value = $raw !== '' && is_numeric($raw) ? (int) $raw : self::DEFAULT_VISUAL_IMAGES_TIMEOUT_MS;
        }

        return max(0, min(self::MAX_VISUAL_IMAGES_TIMEOUT_MS, $value));
    }

    /**
     * Attend, juste avant une capture, que les images de la zone capturée soient
     * chargées et décodées, puis les polices (PageScripts::WAIT_FOR_IMAGES :
     * images `<img>` visibles, chargement différé forcé en pleine page et pour
     * un élément, images de fond CSS). Ne lève jamais : à l'échéance, ou si le
     * script échoue, le rapport porte un avertissement et la capture part quand
     * même. Une image en erreur définitive (404) ne fait pas attendre.
     *
     * @param string      $zone     'viewport', 'full' ou 'element'
     * @param string|null $selector sélecteur de l'élément capturé (zone 'element')
     *
     * @return array{timedOut: bool, waitedMs: int, images: int, backgrounds: int, pending: int, pendingSources: list<string>, failed: int, failedSources: list<string>, fonts: bool, scrolled: bool, error: ?string, timeoutMs: int, warning: ?string}|null
     *         null si l'attente est désactivée (délai 0)
     */
    public function waitForVisualImages(string $zone = 'viewport', ?string $selector = null, ?int $timeoutMs = null): ?array
    {
        $timeoutMs = self::visualImagesTimeout($timeoutMs);
        if ($timeoutMs === 0) {
            return null;
        }

        $raw = null;
        $error = null;
        try {
            $raw = $this->getPage()->evaluate(sprintf(
                '(%s)(%d, %s, %s)',
                \PrestaFlow\Library\Visual\PageScripts::WAIT_FOR_IMAGES,
                $timeoutMs,
                json_encode($zone, JSON_THROW_ON_ERROR),
                json_encode($selector, JSON_THROW_ON_ERROR)
            ))->getReturnValue($timeoutMs + 5000);
        } catch (\Throwable $e) {
            // page occupée, navigation en cours, délai CDP : la capture part quand même
            $error = $e->getMessage() !== '' ? $e->getMessage() : get_class($e);
        }

        $report = self::imagesReport($raw, $timeoutMs, $error);
        $report['warning'] = self::imagesWarning($report);

        return $report;
    }

    /**
     * Rapport normalisé du script d'attente (chaîne JSON). Une valeur
     * inexploitable donne un rapport neutre (rien en attente), sauf $error.
     *
     * @return array{timedOut: bool, waitedMs: int, images: int, backgrounds: int, pending: int, pendingSources: list<string>, failed: int, failedSources: list<string>, fonts: bool, scrolled: bool, error: ?string, timeoutMs: int}
     */
    public static function imagesReport(mixed $raw, int $timeoutMs, ?string $error = null): array
    {
        $data = is_string($raw) ? json_decode($raw, true) : null;
        $data = is_array($data) ? $data : [];
        $list = static fn ($v): array => is_array($v) ? array_values(array_map('strval', array_filter($v, 'is_scalar'))) : [];
        $scriptError = isset($data['error']) && is_scalar($data['error']) ? (string) $data['error'] : null;

        return [
            'timedOut' => (bool) ($data['timedOut'] ?? false),
            'waitedMs' => (int) ($data['waitedMs'] ?? 0),
            'images' => (int) ($data['images'] ?? 0),
            'backgrounds' => (int) ($data['backgrounds'] ?? 0),
            'pending' => (int) ($data['pending'] ?? 0),
            'pendingSources' => $list($data['pendingSources'] ?? []),
            'failed' => (int) ($data['failed'] ?? 0),
            'failedSources' => $list($data['failedSources'] ?? []),
            'fonts' => (bool) ($data['fonts'] ?? true),
            'scrolled' => (bool) ($data['scrolled'] ?? false),
            'error' => $error ?? $scriptError,
            'timeoutMs' => $timeoutMs,
        ];
    }

    /**
     * Avertissement du test pour un rapport d'attente des images : null si tout
     * est prêt. Les images en erreur définitive (404) ne déclenchent rien : elles
     * sont rendues telles quelles, et l'écart visuel le dira.
     */
    public static function imagesWarning(array $report): ?string
    {
        $seconds = rtrim(rtrim(number_format(((int) ($report['timeoutMs'] ?? 0)) / 1000, 1, ',', ''), '0'), ',');
        if (!empty($report['error'])) {
            return sprintf('%s : attente interrompue (%s), capture prise quand même.', self::IMAGES_WARNING_PREFIX, (string) $report['error']);
        }

        $pending = (int) ($report['pending'] ?? 0);
        $fonts = (bool) ($report['fonts'] ?? true);
        if (empty($report['timedOut']) && $pending === 0 && $fonts) {
            return null;
        }

        $parts = [];
        if ($pending > 0) {
            $sources = array_slice((array) ($report['pendingSources'] ?? []), 0, 3);
            $parts[] = sprintf('%d en attente%s', $pending, $sources !== [] ? ' : '.implode(', ', $sources).($pending > count($sources) ? '…' : '') : '');
        }
        if (!$fonts) {
            $parts[] = 'polices en attente';
        }

        return sprintf('%s après %s s (%s), capture prise quand même.', self::IMAGES_WARNING_PREFIX, $seconds, $parts !== [] ? implode(' ; ', $parts) : 'délai dépassé');
    }

    /**
     * Relance de la page quand des images de la zone capturée sont cassées :
     * $override s'il est donné (option `reloadOnBrokenImages` d'un checkpoint),
     * sinon PRESTAFLOW_VISUAL_RELOAD_BROKEN_IMAGES s'il est lisible comme booléen
     * (`0`, `false`, `no`, `off` la coupent), sinon activée.
     */
    public static function visualReloadOnBrokenImages(?bool $override = null): bool
    {
        if ($override !== null) {
            return $override;
        }
        $raw = \PrestaFlow\Library\Utils\Env::get('PRESTAFLOW_VISUAL_RELOAD_BROKEN_IMAGES');
        $raw = is_scalar($raw) ? trim((string) $raw) : '';
        if ($raw === '') {
            return true;
        }

        return filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;
    }

    /**
     * URL des images cassées de la zone capturée (PageScripts::BROKEN_IMAGES),
     * MAX_BROKEN_IMAGES au plus. Ne lève jamais : un échec du script (page
     * occupée, navigation en cours) donne une liste vide, et la capture part.
     *
     * @param string      $zone     'viewport', 'full' ou 'element'
     * @param string|null $selector sélecteur de l'élément capturé (zone 'element')
     *
     * @return list<string>
     */
    public function brokenVisualImages(string $zone = 'viewport', ?string $selector = null): array
    {
        try {
            $raw = $this->getPage()->evaluate(sprintf(
                '(%s)(%s, %s, %d)',
                \PrestaFlow\Library\Visual\PageScripts::BROKEN_IMAGES,
                json_encode($zone, JSON_THROW_ON_ERROR),
                json_encode($selector, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                self::MAX_BROKEN_IMAGES
            ))->getReturnValue(5000);
        } catch (\Throwable $e) {
            return [];
        }

        return self::brokenImagesList($raw);
    }

    /**
     * Liste normalisée renvoyée par PageScripts::BROKEN_IMAGES (chaîne JSON) :
     * chaînes non vides, sans doublon, MAX_BROKEN_IMAGES au plus. Une valeur
     * inexploitable donne une liste vide.
     *
     * @return list<string>
     */
    public static function brokenImagesList(mixed $raw): array
    {
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            return [];
        }
        $urls = array_filter($data, static fn ($v) => is_string($v) && $v !== '');

        return array_slice(array_values(array_unique($urls)), 0, self::MAX_BROKEN_IMAGES);
    }

    /**
     * Avertissement du test pour des images restées cassées sur la capture :
     * null si aucune. $reload : informations de relance du checkpoint (clé
     * `broken_images_reload` du résultat).
     *
     * @param list<string> $broken
     */
    public static function brokenImagesWarning(array $broken, ?array $reload): ?string
    {
        if ($broken === []) {
            return null;
        }
        $short = static function (string $url): string {
            $s = explode('?', explode('#', $url)[0])[0];
            $s = substr($s, strrpos($s, '/') !== false ? strrpos($s, '/') + 1 : 0) ?: $s;

            return mb_strlen($s) > 60 ? mb_substr($s, 0, 57).'…' : $s;
        };
        $sources = implode(', ', array_map($short, array_slice($broken, 0, 3))).(count($broken) > 3 ? '…' : '');

        if (!empty($reload['reloaded'])) {
            return sprintf('%s : %d en erreur après rechargement (%s), capture prise quand même.', self::IMAGES_WARNING_PREFIX, count($broken), $sources);
        }
        $reason = is_string($reload['skipped'] ?? null) ? $reload['skipped'] : self::RELOAD_DISABLED;

        return sprintf('%s : %d en erreur (%s), page non rechargée (%s), capture prise quand même.', self::IMAGES_WARNING_PREFIX, count($broken), $sources, $reason);
    }

    /**
     * Raison de ne PAS recharger la page courante pour des images cassées, ou
     * null si le rechargement est sûr. Règle simple et prudente, lue dans
     * l'historique de navigation de Chrome (Page.getNavigationHistory) :
     * - adresse autre que http(s) (data:, about:blank, page d'erreur) : non ;
     * - entrée courante arrivée par un formulaire (`transitionType`
     *   `form_submit`, POST comme GET, redirection comprise) : non. Recharger
     *   un POST le rejouerait (commande, message, inscription envoyés deux fois),
     *   et le reste en GET pourrait afficher autre chose ;
     * - historique illisible : non, dans le doute.
     * Une page atteinte par une adresse ou un lien se recharge : même URL, même
     * session (cookies). Un état posé en AJAX (panier vidé, connexion) est
     * gardé côté serveur ; un état purement côté page (onglet ouvert, modale
     * affichée par un clic) serait perdu, d'où `reloadOnBrokenImages => false`
     * pour un tel checkpoint.
     */
    protected function visualReloadBlocker(): ?string
    {
        try {
            $response = $this->getPage()->getSession()->sendMessageSync(
                new \HeadlessChromium\Communication\Message('Page.getNavigationHistory'),
                5000
            );
            $entries = $response->getResultData('entries');
            $index = $response->getResultData('currentIndex');
        } catch (\Throwable $e) {
            return self::RELOAD_BLOCKED_UNKNOWN;
        }

        $entry = is_array($entries) && is_int($index) ? ($entries[$index] ?? null) : null;
        if (!is_array($entry)) {
            return self::RELOAD_BLOCKED_UNKNOWN;
        }

        return self::reloadBlockerFor($entry);
    }

    /**
     * Règle de visualReloadBlocker() pour une entrée de l'historique de
     * navigation ({url, transitionType}).
     */
    public static function reloadBlockerFor(array $entry): ?string
    {
        $scheme = strtolower((string) parse_url((string) ($entry['url'] ?? ''), PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return self::RELOAD_BLOCKED_URL;
        }
        if (($entry['transitionType'] ?? null) === 'form_submit') {
            return self::RELOAD_BLOCKED_FORM;
        }

        return null;
    }

    /**
     * Recharge la page courante (même URL, même session) et attend son
     * DOMContentLoaded, comme goToUrl() : les en-têtes persistants sont
     * réappliqués, le délai est celui des navigations ($navigationTimeout,
     * 30 s par défaut). Cache HTTP gardé : les images déjà reçues reviennent
     * du cache, une requête échouée n'y est pas et repart.
     */
    protected function reloadForVisualImages(): void
    {
        \PrestaFlow\Library\Tests\TestsSuite::applyExtraHttpHeaders();
        $page = $this->getPage();
        $loaderId = $page->getFrameManager()->getMainFrame()->getLatestLoaderId();
        $response = $page->getSession()->sendMessageSync(new \HeadlessChromium\Communication\Message('Page.reload'));
        if (!$response->isSuccessful()) {
            throw new \RuntimeException('Page.reload refusé : '.(string) $response->getErrorMessage());
        }
        $page->waitForReload(DomPage::DOM_CONTENT_LOADED, $this->navigationTimeout ?? 30000, $loaderId);
    }

    /**
     * Ajoute un avertissement de capture à celui du test (Expect::$latestWarning
     * n'en porte qu'un) sans le dupliquer.
     */
    public static function addVisualWarning(string $warning): void
    {
        $current = (string) Expect::$latestWarning;
        if ($current === '') {
            Expect::setWarning($warning);
        } elseif (!str_contains($current, $warning)) {
            Expect::setWarning($current.' '.$warning);
        }
    }

    /**
     * Dimensions du viewport courant (window.innerWidth / innerHeight), pour le
     * tag auto. Lecture retentée (VIEWPORT_READ_ATTEMPTS) : juste après une
     * stabilisation expirée, la page peut encore naviguer ou être occupée, et
     * l'évaluation échoue (contexte détruit, délai CDP). Une valeur nulle ou à 0
     * est inexploitable (document pas encore mis en page) : à défaut de mieux,
     * la taille configurée du navigateur (TestsSuite::browserOptions(), celle
     * que reçoit chaque page), plutôt qu'un tag `0x0` qui créerait en silence
     * une référence orpheline à chaque échec de lecture.
     *
     * @return array{0: ?int, 1: ?int} [width, height]
     */
    private function getViewportSize(): array
    {
        for ($attempt = 1; $attempt <= self::VIEWPORT_READ_ATTEMPTS; $attempt++) {
            try {
                $value = $this->getPage()->evaluate(
                    '(function(){return [window.innerWidth, window.innerHeight];})()'
                )->getReturnValue();

                if (is_array($value) && count($value) === 2
                    && is_numeric($value[0]) && is_numeric($value[1])
                    && (int) $value[0] > 0 && (int) $value[1] > 0) {
                    return [(int) $value[0], (int) $value[1]];
                }
            } catch (\Throwable $e) {
                // page occupée ou en navigation : nouvel essai
            }
            if ($attempt < self::VIEWPORT_READ_ATTEMPTS) {
                usleep(250000);
            }
        }

        try {
            [$width, $height] = \PrestaFlow\Library\Tests\TestsSuite::browserOptions()['windowSize'];

            return [(int) $width ?: null, (int) $height ?: null];
        } catch (\Throwable $e) {
            // best-effort : le tag auto retombera sur des jetons filename-safe
        }

        return [null, null];
    }

    /** @return array{0: float, 1: float} [scrollX, scrollY] (0 si indisponible) */
    private function getScrollOffset(): array
    {
        try {
            $value = $this->getPage()->evaluate('[window.scrollX, window.scrollY]')->getReturnValue();
            if (is_array($value) && count($value) === 2) {
                return [(float) $value[0], (float) $value[1]];
            }
        } catch (\Throwable $e) {
            // best-effort : sans offset, la capture reste correcte en haut de page
        }

        return [0.0, 0.0];
    }

    /**
     * Point de contrôle de régression visuelle.
     * - pas de référence => capture-la (auto-baseline), PASS.
     * - référence présente => compare pixel à pixel (PASS, sinon FAIL + attaches actual/diff).
     * - PRESTAFLOW_VISUAL_UPDATE=1 => même capture, mais elle remplace la
     *   référence (statut baseline, `updated` = une référence existait), PASS.
     *
     * Règle de passage :
     * - budget de pixels (défaut) : PASS si le nombre de pixels changés
     *   <= $maxDiffPixels (défaut self::DEFAULT_MAX_DIFF_PIXELS = 100). Un
     *   budget absolu, car un % reste aveugle à une ligne de texte modifiée sur
     *   une grande capture (≈ 0,03 % d'une 1920×1080) ;
     * - ratio historique : seulement si $threshold est fourni SANS
     *   $maxDiffPixels => PASS si score >= $threshold.
     * Un pixel est « changé » quand l'écart RGB cumulé dépasse 40 (marge
     * d'anticrénelage). Score = 1 - pixels changés / pixels totaux.
     *
     * Modes de capture :
     * - $selector non null => capture de l'élément ;
     * - $selector null && $fullPage=true (défaut) => pleine page ;
     * - $selector null && $fullPage=false => VIEWPORT seul (hauteur fixe de la
     *   fenêtre). À utiliser pour les pages HAUTES à contenu lazy dont la hauteur
     *   pleine page varie selon l'état de chargement (faux écarts).
     *
     * $tag : identifiant de baseline `(name, tag)`. `'auto'` (défaut) dérive le
     * tag de la version PS majeure + du viewport + de la locale (cf.
     * VisualTag::resolve()). Un tag libre est utilisé tel quel — il doit
     * matcher `^[a-z0-9._-]+$`, sinon exception explicite.
     *
     * $hide : sélecteurs passés en `display: none` le temps de la capture
     * (popups, fonds de modale : libère la place au lieu de la griser).
     * $hide et $masks sont posés via un <style> ET en style inline !important
     * sur les éléments trouvés (une règle !important en @layer, ex. utilitaires
     * Bootstrap de Hummingbird, bat le <style> hors couche) ; tout est restauré
     * après la capture, y compris en cas d'échec.
     * $freezeTransitions : coupe les transitions/animations CSS avant le
     * réglage des animations (menu animé du BO). Styles retirés après la capture.
     *
     * Juste avant chaque capture, les images de la zone capturée (et les
     * polices) sont attendues : waitForVisualImages(), $imagesTimeoutMs au plus
     * (null = visualImagesTimeout(), 5 s par défaut ; 0 = pas d'attente). À
     * l'échéance, la capture part quand même et le test porte un avertissement
     * (IMAGES_WARNING_PREFIX) ; le rapport est gardé dans le résultat visuel
     * brut (clé `images`), hors du bloc results.json.
     *
     * Images cassées : après cette attente, une `<img>` de la zone dont la
     * requête a échoué (brokenVisualImages()) peut faire recharger la page UNE
     * fois avant la capture (reloadSkipReason() : jamais une page issue d'un
     * formulaire, ni pour des images déjà restées cassées après une relance de
     * ce run), puis tout le préparatif est refait (élément, gel, masques, hide,
     * attente des images). Après la relance : $afterReload s'il est donné
     * (VisualTestsSuite y refait stabilité et waitFor), sinon waitForStable() ;
     * puis le défilement d'avant la relance est rétabli.
     * Relance automatique seulement avec $afterReload (suites visuelles, page
     * ouverte par son adresse) : appelé depuis un scénario, où la page peut
     * porter un état posé par un clic (perdu au rechargement), visualCheckpoint()
     * ne recharge que si $reloadOnBrokenImages vaut true. false = jamais ;
     * null = PRESTAFLOW_VISUAL_RELOAD_BROKEN_IMAGES (activée par défaut) dans
     * une suite visuelle. Des images encore cassées n'empêchent pas la capture ;
     * leurs URL vont dans `broken_images` (résultat brut et bloc results.json), la
     * relance dans `broken_images_reload` (brut), et le test porte un
     * avertissement (IMAGES_WARNING_PREFIX). Elles ne changent pas le statut d'une
     * comparaison ; mais une 1re capture (pas de référence, hors
     * PRESTAFLOW_VISUAL_UPDATE) n'est alors PAS enregistrée comme référence : statut
     * `incomplete`, capture gardée, test conforme avec INCOMPLETE_WARNING.
     */
    public function visualCheckpoint(string $name, ?string $selector = null, ?float $threshold = null, bool $fullPage = true, string $tag = 'auto', array $masks = [], ?int $maxDiffPixels = null, array $hide = [], bool $freezeTransitions = false, ?int $imagesTimeoutMs = null, ?bool $reloadOnBrokenImages = null, ?\Closure $afterReload = null): void
    {
        $legacyRatio = $threshold !== null && $maxDiffPixels === null;
        $budget = $legacyRatio ? null : max(0, $maxDiffPixels ?? self::DEFAULT_MAX_DIFF_PIXELS);

        // Majeure de cette page ; '1.7' / '1.6' sont des majeures valides
        // (auparavant rejetées → « v? »).
        $rawMajorVersion = $this->getMajorVersion();
        $majorVersion = \PrestaFlow\Library\Visual\VisualTag::majorFromVersion(
            is_scalar($rawMajorVersion) ? (string) $rawMajorVersion : null
        );

        [$viewportWidth, $viewportHeight] = $this->getViewportSize();

        $resolvedTag = \PrestaFlow\Library\Visual\VisualTag::resolve(
            $tag,
            $majorVersion,
            $viewportWidth,
            $viewportHeight,
            $this->getLocale()
        );

        $file = $name . '--' . $resolvedTag . '.png';
        $actualPath = \PrestaFlow\Library\Utils\Screenshots::actualPath($file, create: true);
        $refPath = \PrestaFlow\Library\Utils\Screenshots::referencePath($file, create: true);

        $hide = array_values(array_filter(array_map('trim', $hide)));
        $reload = null;
        // Avertissement d'avant la 1re passe : celui d'une passe abandonnée pour relance ne reste pas.
        $warningBefore = (string) Expect::$latestWarning;
        // Images cassées avant la 1re capture : true = relance possible, la capture attend.
        $onBroken = function (array $broken) use (&$reload, $reloadOnBrokenImages, $afterReload): bool {
            $reload = ['first' => $broken, 'reloaded' => false, 'skipped' => null, 'error' => null];
            $reload['skipped'] = $this->reloadSkipReason($broken, $reloadOnBrokenImages, $afterReload !== null);

            return $reload['skipped'] === null;
        };

        $shot = $this->captureVisualZone($actualPath, $selector, $fullPage, $masks, $hide, $freezeTransitions, $imagesTimeoutMs, $onBroken);
        if (!$shot['captured']) {
            // Une seule relance par checkpoint : la 2e passe capture quoi qu'il arrive.
            Expect::setWarning($warningBefore);
            $reload['reloaded'] = true;
            $reload['error'] = $this->reloadAfterBrokenImages($afterReload);
            $shot = $this->captureVisualZone($actualPath, $selector, $fullPage, $masks, $hide, $freezeTransitions, $imagesTimeoutMs, null);
            // encore cassées après une relance réussie : en erreur permanente, plus de
            // relance pour elles dans ce run (une relance ratée ne prouve rien)
            if ($reload['error'] === null) {
                \PrestaFlow\Library\Tests\TestsSuite::$persistentBrokenImages = array_values(array_unique(array_merge(
                    \PrestaFlow\Library\Tests\TestsSuite::$persistentBrokenImages,
                    $shot['broken']
                )));
            }
        }
        ['images' => $images, 'origin' => $origin, 'broken' => $broken] = $shot;
        $brokenWarning = self::brokenImagesWarning($broken, $reload);
        if ($brokenWarning !== null) {
            self::addVisualWarning($brokenWarning);
        }

        $hadReference = is_file($refPath);
        $updateMode = self::visualUpdateMode();
        if (!$hadReference && !$updateMode && $broken !== []) {
            // 1re capture avec des images non servies : elle ne devient pas la référence (les
            // runs suivants seraient comparés à une page incomplète). Capture gardée, statut
            // `incomplete` ; le prochain run retente la référence, ou on l'accepte à la main.
            $size = @getimagesize($actualPath);
            $total = $size ? $size[0] * $size[1] : null;
            self::addVisualWarning(self::INCOMPLETE_WARNING);
            \PrestaFlow\Library\Tests\TestsSuite::recordVisualResult([
                'name' => $name, 'tag' => $resolvedTag, 'status' => 'incomplete', 'score' => null,
                'threshold' => self::effectiveThreshold($threshold, $budget, $total),
                'changed_pixels' => null, 'total_pixels' => $total, 'max_diff_pixels' => $budget,
                'reference' => null, 'actual' => $actualPath, 'diff' => null,
                'origin' => $origin,
                'images' => $images,
                'broken_images' => $broken,
                'broken_images_reload' => $reload,
            ]);
            \PrestaFlow\Library\Expects\Expect::that(true)->isTheSameAs(true);
            return;
        }
        if (!$hadReference || $updateMode) {
            // auto-baseline (pas de référence) ou PRESTAFLOW_VISUAL_UPDATE :
            // la capture devient la référence, sans comparaison.
            copy($actualPath, $refPath);
            if ($updateMode) {
                // une ancienne diff ne correspond plus à la nouvelle référence
                $staleDiff = \PrestaFlow\Library\Utils\Screenshots::diffPath($file);
                if (is_file($staleDiff)) {
                    @unlink($staleDiff);
                }
            }
            $size = @getimagesize($actualPath);
            $total = $size ? $size[0] * $size[1] : null;
            \PrestaFlow\Library\Tests\TestsSuite::recordVisualResult([
                'name' => $name, 'tag' => $resolvedTag, 'status' => 'baseline', 'score' => null,
                'threshold' => self::effectiveThreshold($threshold, $budget, $total),
                'changed_pixels' => null, 'total_pixels' => $total, 'max_diff_pixels' => $budget,
                'reference' => $refPath, 'actual' => $actualPath, 'diff' => null,
                'origin' => $origin,
                'updated' => $hadReference,
                'images' => $images,
                'broken_images' => $broken,
                'broken_images_reload' => $reload,
            ]);
            \PrestaFlow\Library\Expects\Expect::that(true)->isTheSameAs(true);
            return;
        }

        // Un seul passage pixel à pixel : score, compte de pixels et image de diff cohérents.
        $diffPath = \PrestaFlow\Library\Utils\Screenshots::diffPath($file, create: true);
        $result = (new \PrestaFlow\Library\Visual\VisualComparator())->compareAndDiff($refPath, $actualPath, $diffPath);

        $passed = $legacyRatio ? $result->score >= $threshold : $result->changedPixels <= $budget;
        $status = $passed ? 'pass' : 'fail';
        \PrestaFlow\Library\Tests\TestsSuite::recordVisualResult([
            'name' => $name, 'tag' => $resolvedTag, 'status' => $status, 'score' => $result->score,
            'threshold' => self::effectiveThreshold($threshold, $budget, $result->totalPixels),
            'changed_pixels' => $result->changedPixels, 'total_pixels' => $result->totalPixels, 'max_diff_pixels' => $budget,
            'reference' => $refPath, 'actual' => $actualPath, 'diff' => $diffPath,
            'origin' => $origin,
            'images' => $images,
            'broken_images' => $broken,
            'broken_images_reload' => $reload,
        ]);

        if ($status === 'fail') {
            \PrestaFlow\Library\Expects\Expect::setVisualAttachments([
                \PrestaFlow\Library\Utils\Screenshots::relativeVisualPath('actual', $file),
                \PrestaFlow\Library\Utils\Screenshots::relativeVisualPath('diff', $file),
            ]);
        }

        \PrestaFlow\Library\Expects\Expect::that($passed)->isTheSameAs(true);
    }

    /**
     * Préparatif et capture d'une passe de visualCheckpoint() : gel des
     * transitions, des animations, masques, hide, élément, attente des images,
     * relevé des images cassées, puis capture dans $actualPath. Styles posés
     * retirés à la fin, y compris en cas d'échec.
     *
     * $onBroken reçoit les images cassées (liste non vide) avant la capture ;
     * s'il renvoie true, la passe s'arrête là, sans capture (`captured` false)
     * pour une relance de la page. null : la capture part toujours.
     *
     * @return array{captured: bool, images: ?array, origin: array{0: int, 1: int}, broken: list<string>}
     */
    private function captureVisualZone(string $actualPath, ?string $selector, bool $fullPage, array $masks, array $hide, bool $freezeTransitions, ?int $imagesTimeoutMs, ?\Closure $onBroken): array
    {
        $page = $this->getPage();
        $images = null;
        $origin = [0, 0];
        $broken = [];
        // Relevé des images cassées après l'attente ; true = pas de capture, relance demandée.
        $stop = function (string $zone) use ($selector, $onBroken, &$broken): bool {
            $broken = $this->brokenVisualImages($zone, $selector);

            return $broken !== [] && $onBroken !== null && $onBroken($broken) === true;
        };

        if ($freezeTransitions) {
            // Avant le gel des animations : la capture pleine page déclenche elle-même
            // des `resize`, et une transition lancée à ce moment fausserait l'image.
            $this->injectVisualStyle('pf-visual-freeze', self::FREEZE_CSS);
        }
        $this->settleAnimations();
        $this->applyVisualMasks($masks);
        try {
            // Une règle par sélecteur, comme les masques ; `display: none` libère la place.
            $this->injectVisualStyle('pf-visual-hide', implode("\n", array_map(fn ($h) => ":is({$h}) { display: none !important; }", $hide)));
            if ($hide !== []) {
                // Inline !important en plus : le <style> perd face à un utilitaire
                // !important en @layer (`.d-md-block` de Hummingbird).
                $this->applyVisualInline('hide', $hide, 'display', 'none', false);
            }
            if ($selector !== null) {
                $this->waitForVisualElement($selector);
                // Avant la boîte : une image qui finit de charger change la mise en page.
                $images = $this->prepareVisualImages('element', $selector, $imagesTimeoutMs);
                if ($stop('element')) {
                    return ['captured' => false, 'images' => $images, 'origin' => $origin, 'broken' => $broken];
                }
                $node = $page->dom()->querySelector($selector);
                if ($node === null) {
                    throw new \RuntimeException("visualCheckpoint : sélecteur introuvable « {$selector} »");
                }
                // Node::getClip() est relatif au viewport, le clip de capture au
                // document (et coupé au viewport sans captureBeyondViewport) : via
                // screenshotElement(), un élément sous la ligne de flottaison
                // (footer) donnait une image vide.
                $clip = $node->getClip();
                if ($clip === null) {
                    throw new \RuntimeException("visualCheckpoint : l'élément « {$selector} » n'a pas de boîte de rendu");
                }
                [$scrollX, $scrollY] = $this->getScrollOffset();
                $origin = [(int) round($clip->getX() + $scrollX), (int) round($clip->getY() + $scrollY)];
                $page->screenshot([
                    'captureBeyondViewport' => true,
                    'clip' => new \HeadlessChromium\Clip(
                        $clip->getX() + $scrollX,
                        $clip->getY() + $scrollY,
                        $clip->getWidth(),
                        $clip->getHeight()
                    ),
                    'format' => 'png',
                ])->saveToFile($actualPath, self::SCREENSHOT_TIMEOUT_MS);
            } elseif ($fullPage) {
                $images = $this->prepareVisualImages('full', null, $imagesTimeoutMs);
                if ($stop('full')) {
                    return ['captured' => false, 'images' => $images, 'origin' => $origin, 'broken' => $broken];
                }
                $origin = [0, 0];
                $page->screenshot([
                    'captureBeyondViewport' => true,
                    'clip' => $page->getFullPageClip(),
                    'format' => 'png',
                ])->saveToFile($actualPath, self::SCREENSHOT_TIMEOUT_MS);
            } else {
                // Viewport seul : hauteur fixe (fenêtre), indépendante du total de la page.
                $images = $this->prepareVisualImages('viewport', null, $imagesTimeoutMs);
                if ($stop('viewport')) {
                    return ['captured' => false, 'images' => $images, 'origin' => $origin, 'broken' => $broken];
                }
                [$sx, $sy] = $this->getScrollOffset();
                $origin = [(int) round($sx), (int) round($sy)];
                $page->screenshot(['format' => 'png'])->saveToFile($actualPath, self::SCREENSHOT_TIMEOUT_MS);
            }
        } finally {
            $this->removeVisualMasks($masks);
            if ($hide !== []) {
                $this->restoreVisualInline('hide');
                $this->removeVisualStyle('pf-visual-hide');
            }
            if ($freezeTransitions) {
                $this->removeVisualStyle('pf-visual-freeze');
            }
        }

        return ['captured' => true, 'images' => $images, 'origin' => $origin, 'broken' => $broken];
    }

    /**
     * Raison de ne pas recharger pour ces images cassées, ou null : relance
     * coupée (option false, ou variable d'environnement dans une suite),
     * non demandée (scénario sans $afterReload ni option true), images toutes
     * déjà restées cassées après une relance de ce run, puis la garde de la
     * page (visualReloadBlocker()).
     *
     * @param list<string> $broken
     */
    private function reloadSkipReason(array $broken, ?bool $option, bool $suitePreparation): ?string
    {
        if ($option === false || ($option === null && $suitePreparation && !self::visualReloadOnBrokenImages())) {
            return self::RELOAD_DISABLED;
        }
        if ($option === null && !$suitePreparation) {
            return self::RELOAD_NOT_REQUESTED;
        }
        if (array_diff($broken, \PrestaFlow\Library\Tests\TestsSuite::$persistentBrokenImages) === []) {
            return self::RELOAD_ALREADY_BROKEN;
        }

        return $this->visualReloadBlocker();
    }

    /**
     * Relance de la page pour des images cassées (reloadForVisualImages()),
     * puis préparatif d'avant capture ($afterReload s'il est donné, sinon
     * waitForStable()) et retour au défilement d'avant la relance. Ne lève
     * pas : l'échec de la relance (délai de navigation) ou du préparatif est
     * renvoyé, et la capture part quand même.
     *
     * @return string|null message d'échec, null si tout a abouti
     */
    private function reloadAfterBrokenImages(?\Closure $afterReload): ?string
    {
        [$scrollX, $scrollY] = $this->getScrollOffset();
        $error = null;
        try {
            $this->reloadForVisualImages();
        } catch (\Throwable $e) {
            $error = $e->getMessage() !== '' ? $e->getMessage() : get_class($e);
        }

        try {
            if ($afterReload !== null) {
                $afterReload();
            } else {
                $this->waitForStable();
            }
        } catch (\Throwable $e) {
            // préparatif raté (waitFor absent…) : noté, la capture part quand même
            $message = $e->getMessage() !== '' ? $e->getMessage() : get_class($e);
            $error = $error === null ? $message : $error.' ; '.$message;
        }
        try {
            $this->getPage()->evaluate(sprintf('window.scrollTo(%d, %d)', (int) round($scrollX), (int) round($scrollY)))->getReturnValue();
        } catch (\Throwable $e) {
            // best-effort : l'écart de capture tranchera si le défilement a échoué
        }

        return $error;
    }

    /**
     * PRESTAFLOW_VISUAL_UPDATE=1 : chaque capture remplace la référence
     * (statut `baseline`, `updated` = une référence existait déjà).
     */
    public static function visualUpdateMode(): bool
    {
        $raw = \PrestaFlow\Library\Utils\Env::get('PRESTAFLOW_VISUAL_UPDATE');

        return is_scalar($raw) && filter_var($raw, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Seuil toujours numérique pour le bloc results.json (exigé par l'API) :
     * le seuil explicite en mode ratio, sinon le ratio équivalent au budget
     * (1 - budget / pixels totaux, borné à 0..1 ; 1.0 si la taille est inconnue).
     */
    private static function effectiveThreshold(?float $threshold, ?int $budget, ?int $totalPixels): float
    {
        if ($budget === null) {
            return (float) $threshold;
        }
        if (!$totalPixels) {
            return 1.0;
        }

        return max(0.0, min(1.0, 1.0 - $budget / $totalPixels));
    }

    public function pageTitle()
    {
        return $this->translate($this->pageTitle);
    }

    public function getPageTitle()
    {
        return $this->getPage()->evaluate('document.title')->getReturnValue();
    }

    public function getMetaTitle()
    {
        return $this->getPage()->evaluate('document.title')->getReturnValue();
    }

    /** Attend l'élément d'un checkpoint ; s'il n'apparaît pas, visualCheckpoint() le dit introuvable. */
    protected function waitForVisualElement(string $selector): void
    {
        try {
            $this->getPage()->waitUntilContainsElement($selector, self::VISUAL_ELEMENT_TIMEOUT_MS);
        } catch (\Throwable) {
            // Introuvable ou délai dépassé : signalé juste après, avec le sélecteur.
        }
    }

    public function goToUrl(string $url)
    {
        // Filet : réappliquer les en-têtes persistants (ex. Authorization Basic
        // Auth) avant chaque navigation. Sans ça, la 1re navigation d'un run peut
        // partir sans les en-têtes si la page courante n'a jamais été (re)configurée
        // → 401 → chrome-error://. Idempotent, no-op sans en-têtes définis.
        \PrestaFlow\Library\Tests\TestsSuite::applyExtraHttpHeaders();
        // DOM_CONTENT_LOADED (au lieu du LOAD par défaut) : on n'attend pas les
        // assets tardifs (images, tracking, iframes). Les getters ont chacun leur
        // waitUntilContainsElement, donc c'est safe pour la majorité des cas.
        $this->getPage()->navigate($url)->waitForNavigation(DomPage::DOM_CONTENT_LOADED, $this->navigationTimeout);
    }

    /**
     * Wait until the current document has been parsed (DOMContentLoaded, i.e.
     * readyState "interactive" or "complete") and has a <body>.
     *
     * This polls the page state; it does not observe a navigation. Right after
     * an action that triggers one, the previous document may still report
     * itself as ready, so prefer waiting on navigate()->waitForNavigation() or
     * on an element of the next page when you have one.
     *
     * @throws TimeoutException when the page is still loading after $timeout ms
     */
    public function waitForPageLoaded(int $timeout = 30000): void
    {
        $loaded = $this->waitForJsCondition(
            "document.readyState !== 'loading' && !!document.body",
            $timeout
        );

        if (!$loaded) {
            throw new TimeoutException(sprintf('Page did not finish loading within %d ms.', $timeout));
        }
    }

    public function getTextContent($selector, $index = 1, $waitForSelector = true, $timeout = 3000)
    {
        try {
            $page = $this->getPage();
            if ($waitForSelector) {
                $page->waitUntilContainsElement($selector, $timeout);
            }
            $element = $page->dom()->querySelector($selector);
            $value = $element->getText();
            if ($value === null) {
                return '';
            }
            return trim(str_replace(['&nbsp;'], '', $value));
        } catch (OperationTimedOut | Exception $e) {
            return false;
        }
    }

    public function getInputValue($selector, $index = 1, $waitForSelector = true, $timeout = 3000)
    {
        try {
            $page = $this->getPage();
            if ($waitForSelector) {
                $page->waitUntilContainsElement($selector, $timeout);
            }
            // Read the live `.value` property (works for <textarea> and for
            // values that differ from the initial `value` attribute).
            $value = $page->evaluate(sprintf(
                '(function(){var e=document.querySelector(%s);return e?e.value:null;})()',
                json_encode($selector)
            ))->getReturnValue();
            if ($value === null) {
                return '';
            }
            return trim(str_replace(['&nbsp;'], '', (string) $value));
        } catch (OperationTimedOut | Exception $e) {
            return false;
        }
    }

    public function navigateTo($selector, $index = 1, $waitForSelector = true, $timeout = 3000)
    {
        try {
            $page = $this->getPage();
            if ($waitForSelector) {
                $page->waitUntilContainsElement($selector, $timeout);
            }
            $element = $page->dom()->querySelector($selector);
            return $element->click();
        } catch (OperationTimedOut | Exception $e) {
            return false;
        }
    }

    public function click($selector, $nth = 1)
    {
        $page = $this->getPage();

        try {
            $element = $page->dom()->querySelector($selector);
            if ($element !== null) {
                return $element->click();
            }
        } catch (\Throwable $e) {
            // Element is hidden or outside the viewport (e.g. a collapsed menu
            // sub-link): fall back to a JS click, which navigates regardless.
        }

        return $page->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);if(e){e.click();return true;}return false;})()',
            json_encode($selector)
        ))->getReturnValue();
    }

    public function leftClick($selector, $nth = 1)
    {
        return $this->getPage()->mouse()->find($selector, $nth)->click();
    }

    public function clickAndWaitReload($selector, $nth = 1): void
    {
        $this->click($selector, $nth);
        $this->waitForPageReload();
    }

    public function waitForPageReload()
    {
        try {
            // Wait for the navigation triggered by the preceding action, bounded and
            // non-blocking: if it already completed (or is slow), downstream selector
            // waits take over instead of hanging on chrome-php's 30s default.
            $this->getPage()->waitForReload(\HeadlessChromium\Page::LOAD, 10000);
        } catch (\Throwable $e) {
        }
    }

    /**
     * Poll a JS expression until it is truthy or the timeout expires.
     *
     * Complements waitForPageReload() (navigation) and elementIsVisible()
     * (presence) with a wait on *state*: a section that finished rendering over
     * AJAX, a button that lost its disabled attribute. Returns whether the
     * condition was met, so callers choose between asserting and branching.
     *
     * Not to be confused with waitUntil(), which is the other waiter on this
     * class and behaves differently in three ways that matter:
     *
     *  - the condition runs HERE, in the browser, not in PHP;
     *  - a timeout returns false instead of throwing TimeoutException;
     *  - a page that is busy mid-poll (navigation in flight, target detached)
     *    is retried rather than blowing up the step.
     *
     * Reach for waitUntil() when the condition is PHP-side, or when you want a
     * timeout to fail the step by itself.
     *
     * @param string $jsExpression a single JS *expression* (no statements, no
     *                             trailing `//` comments), evaluated for
     *                             truthiness; it is spliced into an expression
     *                             position, so a malformed one is a parse error
     *                             that surfaces as a thrown exception rather than
     *                             a `false` return
     * @param int    $timeout      total budget in milliseconds
     * @param int    $interval     delay between two polls, in milliseconds
     */
    public function waitForJsCondition(string $jsExpression, int $timeout = 10000, int $interval = 200): bool
    {
        $deadline = microtime(true) + ($timeout / 1000);
        $interval = max(1, $interval);

        $everPolled = false;
        $lastError = null;

        do {
            try {
                // The expression is wrapped in its own try/catch: a TypeError on a
                // node that is not in the DOM yet means "not ready", not "failed".
                // This only catches runtime errors: a parse error in $jsExpression
                // fails the whole script and is caught below instead.
                $remaining = max(1, (int) (($deadline - microtime(true)) * 1000));
                $met = $this->getPage()->evaluate(
                    '(function(){try{return !!(' . $jsExpression . ');}catch(e){return false;}})()'
                )->getReturnValue($remaining);

                $everPolled = true;

                if ($met === true) {
                    return true;
                }
            } catch (\Throwable $e) {
                // The page is busy (navigation in flight, target detached): retry
                // until the deadline rather than failing the whole step. But if
                // every single poll fails this way, it is far more likely a
                // malformed $jsExpression (parse error) than a transient blip, so
                // it gets rethrown below instead of masquerading as a timeout.
                $lastError = $e;
            }

            $remainingBeforeSleep = $deadline - microtime(true);
            if ($remainingBeforeSleep <= 0) {
                break;
            }

            usleep((int) min($interval * 1000, $remainingBeforeSleep * 1000000));
        } while (microtime(true) < $deadline);

        if (!$everPolled && $lastError !== null) {
            throw $lastError;
        }

        return false;
    }

    /**
     * @deprecated since 1.8.0, use waitForJsCondition() instead.
     *
     * The old name said "condition" without saying whose: this class also has
     * waitUntil(), which takes a PHP callable and throws on timeout. Neither
     * name told a reader which one they wanted, so the JS one now says so.
     *
     * Kept as a thin alias rather than removed — the rename is cosmetic, and
     * breaking a public method on a point release would cost callers more than
     * the confusion did.
     */
    public function waitForCondition(string $jsExpression, int $timeout = 10000, int $interval = 200): bool
    {
        return $this->waitForJsCondition($jsExpression, $timeout, $interval);
    }

    public function selectOption($selector, $value)
    {
        // Works with any CSS selector (incl. compound). Select the <option> by
        // its label and fire "change" so JS-enhanced selects (select2) update.
        $found = $this->getPage()->evaluate(sprintf(
            '(function(){var s=document.querySelector(%s);if(!s)return false;'
            . 'var o=[].slice.call(s.options).find(function(x){return x.text.trim()===%s;});'
            . 'if(!o)return false;s.value=o.value;s.dispatchEvent(new Event("change",{bubbles:true}));return true;})()',
            json_encode($selector),
            json_encode($value)
        ))->getReturnValue();

        if ($found !== true) {
            Expect::that($found)->equals(true, 'Option "' . $value . '" not found for selector "' . $selector . '"');
        }
    }

    /**
     * selectOption() by the option's value instead of its label: an id does
     * not depend on the language of the person or shop reading the list.
     */
    public function selectOptionByValue($selector, string|int $value): void
    {
        $found = $this->getPage()->evaluate(sprintf(
            '(function(){var s=document.querySelector(%s);if(!s)return false;'
            . 'var o=[].slice.call(s.options).find(function(x){return x.value===%s;});'
            . 'if(!o)return false;s.value=o.value;s.dispatchEvent(new Event("change",{bubbles:true}));return true;})()',
            json_encode($selector),
            json_encode((string) $value)
        ))->getReturnValue();

        if ($found !== true) {
            Expect::that($found)->equals(true, 'Option of value "' . $value . '" not found for selector "' . $selector . '"');
        }
    }

    public function selectValue($selector, $value)
    {
        $this->selectOption($selector, $value);
    }

    public function setValueByJs(string $selector, string $value): void
    {
        // Set a value directly via JS (value + input/change). Reliable for fields
        // on inactive tabs or otherwise not focusable, where click+type fails.
        $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);if(e){e.value=%s;'
            . 'e.dispatchEvent(new Event("input",{bubbles:true}));'
            . 'e.dispatchEvent(new Event("change",{bubbles:true}));}})()',
            json_encode($selector),
            json_encode($value)
        ));
    }

    /**
     * Delete the existing text then type new value on input
     */
    public function setValue($selector, $value)
    {
        $this->click($selector);

        $textContent = $this->getInputValue($selector);

        $page = $this->getPage();

        if ($textContent !== null && $textContent !== '') {
            // Clear the live value, not only the attribute: typing used to be
            // appended to what the field held, so a quantity field showing 1
            // became 11 once 1 was typed (Classic's product page).
            $page->evaluate(sprintf(
                '(function(){var e=document.querySelector(%s);if(e){e.value="";e.setAttribute("value","");}})()',
                json_encode($selector)
            ));
        }

        // Alternatively, you can use the keyboard to delete the text
        // $page->keyboard()->typeRawKey('Del'); // Delete key
        $page->keyboard()->typeText($value);
        // or
        // $element->sendKeys($value);
    }

    public function fillQuantity($selector, int $qty): void
    {
        $this->setValue($selector, $qty);
    }

    public function elementIsVisible($selector, $timeout = 1000)
    {
        try {
            $elem = $this->getPage()->waitUntilContainsElement($selector, $timeout);
            if (get_class($elem->dom()) instanceof \HeadlessChromium\Dom) {
                return true;
            }
        } catch (TargetDestroyed $e) {
            // The browser or the page went away (closed by another process,
            // crashed). That is not "the element is missing": answering false
            // would turn a lost browser into a failed assertion on the shop.
            throw $e;
        } catch (ElementNotFoundException | OperationTimedOut | Exception $e) {
            return false;
        }

        return true;
    }

    /**
     * Poll a PHP callable until it returns truthy, or throw TimeoutException.
     *
     * The base the waitVisible() / waitHidden() / waitForText() helpers are
     * built on. The condition is NOT wrapped: if the callable throws, that
     * exception propagates — which is what you want for a condition that reads
     * state PrestaFlow already holds, and not what you want for one that has to
     * reach into a page that may be navigating.
     *
     * For the latter, use waitForJsCondition(): it evaluates a JS expression in
     * the browser, survives a busy page, and returns false on timeout rather
     * than throwing.
     */
    public function waitUntil(callable $condition, int $timeout = 10000, string $message = 'Condition was not met.'): void
    {
        $deadline = microtime(true) + ($timeout / 1000);
        $interval = 100000; // 100ms

        while (true) {
            if ($condition()) {
                return;
            }

            $remaining = $deadline - microtime(true);
            if ($remaining <= 0) {
                break;
            }

            // Cap the sleep so we don't overshoot the deadline.
            usleep((int) min($interval, $remaining * 1_000_000));
        }

        throw new TimeoutException($message);
    }

    public function waitVisible($selector, int $timeout = 10000, ?string $message = null): void
    {
        $this->waitUntil(
            fn () => $this->isVisible($selector, 100),
            $timeout,
            $message ?? sprintf('Element did not become visible: %s', $selector)
        );
    }

    public function waitHidden($selector, int $timeout = 10000, ?string $message = null): void
    {
        $this->waitUntil(
            fn () => !$this->isVisible($selector, 100),
            $timeout,
            $message ?? sprintf('Element did not become hidden: %s', $selector)
        );
    }

    public function waitForText(string $text, int $timeout = 10000, string $selector = 'body', ?string $message = null): void
    {
        $waitForSelector = true;

        $this->waitUntil(
            function () use ($selector, $text, &$waitForSelector) {
                $content = $this->getTextContent($selector, 1, $waitForSelector, 100);
                // Only wait for the selector on the first poll; subsequent
                // polls only care about the text content.
                $waitForSelector = false;

                // getTextContent returns false on timeout and '' when the
                // element has no text yet — is_string filters out the false.
                return is_string($content) && str_contains($content, $text);
            },
            $timeout,
            $message ?? sprintf('Text did not appear in %s: %s', $selector, $text)
        );
    }

    public function isVisible($selector, $timeout = 1000)
    {
        return $this->elementIsVisible($selector, $timeout);
    }

    public function getStoragePath($dir)
    {
        if (function_exists('storage_path')) {
            return storage_path();
        }

        return $dir . '/../../../..';
    }

    public function getPageName(): string
    {
        return str_replace('PrestaFlow\\Library\\Pages\\v' . $this->getMajorVersion(namespace: true) . '\\', '', get_class($this));
    }

    public function getSelectors(array $selectors = []): array
    {
        $pageSelectors = [];
        if (method_exists($this, 'defineSelectors')) {
            $pageSelectors = $this->defineSelectors();
        }

        $pageNames = explode('\\', $this->getPageName());

        $baseSelectors = [...$selectors, ...$pageSelectors];

        $customSelectors = TestsPath::readJson(TestsPath::dir('Selectors', $this->globals) . $this->getLocale() . '.json');
        if (count($customSelectors)) {
            foreach ($pageNames as $pageName) {
                if ($pageName !== 'Page') {
                    $customSelectors = is_array($customSelectors[$pageName] ?? null) ? $customSelectors[$pageName] : [];
                }
            }
        }

        $specificSelectors = [];
        if (is_array($this->customs['selectors'])) {
            $specificSelectors = $this->customs['selectors'];
            foreach ($pageNames as $pageName) {
                if ($pageName !== 'Page') {
                    if (isset($specificSelectors[$pageName])) {
                        $specificSelectors = $specificSelectors[$pageName];
                    } else {
                        $specificSelectors = [];
                    }
                }
            }
        }

        $mergedSelectors = [
            ...$baseSelectors,
            ...$this->getThemeSelectors($pageNames),
            ...$customSelectors,
            ...$specificSelectors,
        ];

        return $mergedSelectors;
    }

    public function getMessages(): array
    {
        $messages = [];

        $pageMessages = [];
        if (method_exists($this, 'defineMessages')) {
            $pageMessages = $this->defineMessages();
        }

        $pageNames = explode('\\', $this->getPageName());

        $baseMessages = [...$messages, ...$pageMessages];

        $customMessages = TestsPath::readJson(TestsPath::dir('Messages', $this->globals) . $this->getLocale() . '.json');
        if (count($customMessages)) {
            foreach ($pageNames as $pageName) {
                if ($pageName !== 'Page') {
                    $customMessages = is_array($customMessages[$pageName] ?? null) ? $customMessages[$pageName] : [];
                }
            }
        }

        $specificMessages = [];
        if (is_array($this->customs['messages'])) {
            $specificMessages = $this->customs['messages'];
            foreach ($pageNames as $pageName) {
                if ($pageName !== 'Page') {
                    if (isset($specificMessages[$pageName])) {
                        $specificMessages = $specificMessages[$pageName];
                    } else {
                        $specificMessages = [];
                    }
                }
            }
        }

        $mergedMessages = [
            ...$baseMessages,
            ...$customMessages,
            ...$specificMessages,
        ];

        return $mergedMessages;
    }
}
