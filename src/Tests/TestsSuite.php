<?php

namespace PrestaFlow\Library\Tests;

use Closure;
use Dotenv\Dotenv;
use Error;
use Exception;
use HeadlessChromium\BrowserFactory;
use HeadlessChromium\Communication\Message;
use HeadlessChromium\Cookies\Cookie;
use HeadlessChromium\Cookies\CookiesCollection;
use HeadlessChromium\Exception\BrowserConnectionFailed;
use HeadlessChromium\Exception\OperationTimedOut;
use HeadlessChromium\Exception\TargetDestroyed;
use PrestaFlow\Library\Exceptions\SkipTestException;
use PrestaFlow\Library\Exceptions\SoftAssertionsException;
use PrestaFlow\Library\Expects\Expect;
use PrestaFlow\Library\Support\ConsoleErrors;
use PrestaFlow\Library\Support\FailedRequests;
use PrestaFlow\Library\Support\LaunchedBrowsers;
use PrestaFlow\Library\Support\RemoteBrowser;
use PrestaFlow\Library\Support\ScreenRecorder;
use PrestaFlow\Library\Traits\ImportPage;
use PrestaFlow\Library\Traits\Locale;
use PrestaFlow\Library\Traits\Version;
use PrestaFlow\Library\Utils\BackOfficeUrl;
use PrestaFlow\Library\Utils\Env;
use PrestaFlow\Library\Utils\Output;
use PrestaFlow\Library\Utils\OutputStates;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\ErrorHandler\Error\FatalError;
use Throwable;
use UnexpectedValueException;

class TestsSuite implements OutputStates
{
    use Locale;
    use Version;
    use ImportPage;
    use Output;

    public string $title = '';
    public array $tests = [];

    /**
     * Optional callback invoked once per test, right after the test's state
     * ('pass' | 'fail' | 'skip' | 'skipped' | 'todo') is settled. Signature:
     *   function (TestsSuite $suite, array $test): void
     *
     * Consumers use this to stream progress out of a long-running suite —
     * e.g. persist partial stats to a DB row so a UI can show "3/10 passed"
     * before the suite finishes. Kept intentionally simple: no return value,
     * exceptions are swallowed (progress reporting must never break a run).
     */
    public $onAfterTest = null;
    protected array $stats = [
        'passes' => 0,
        'failures' => 0,
        'skips' => 0,
        'skippeds' => 0,
        'todos' => 0,
        'assertions' => 0,
        'time' => 0,
    ];

    public $warnings = [];
    public $screens = [];

    protected $suite = null;

    protected $start_time;
    protected $end_time;

    protected $init = false;
    protected $failed = false;

    /** skipWhenFailed() scope: a failure skips only the later tests of its own dataset. */
    public const SKIP_DATASET = 'dataset';

    /** @var bool|string true: a failure skips every later test; false: none; self::SKIP_DATASET: the rest of its dataset. */
    protected $skipWhenFailed = true;

    public $globals = [];
    public $pages = [];
    public $params = [];

    public $customs = [
        'selectors' => [],
        'messages' => [],
        'urls' => [],
    ];

    protected $dataset = [];
    protected $datasets = [];

    protected array $store = [];

    /** Set by a SkipTestException thrown with $skipRemaining: the later tests are skipped with it. */
    protected $skipRemainingReason = null;

    protected $scenarioName = '';
    protected $scenarioParams = [];

    protected static $lines = [];

    protected static array $pendingDebugMessages = [];

    /** Résultats de régression visuelle du run courant (alimentés par CommonPage::visualCheckpoint). */
    public static array $visualResults = [];

    /**
     * URL d'images encore cassées APRÈS une relance de la page
     * (CommonPage::visualCheckpoint()) : en erreur permanente sur la boutique,
     * elles ne font plus recharger les checkpoints suivants. Vidé au début de
     * chaque run().
     *
     * @var list<string>
     */
    public static array $persistentBrokenImages = [];

    public static function recordVisualResult(array $result): void
    {
        self::$visualResults[] = $result;
    }

    /**
     * Sérialise la tranche de self::$visualResults produite pendant l'exécution
     * du test courant (de $startIndex jusqu'à la fin) au format attendu dans
     * results.json (cf. spec MVP2, section « results.json — nouveau bloc »).
     *
     * `actual_relpath` / `diff_relpath` ne sont renseignés que pour un statut
     * `fail` (seul cas où l'action CI a besoin d'uploader ces fichiers) ;
     * `null` pour `baseline`/`pass`.
     *
     * `incomplete` = true pour une 1re capture aux images non servies, qui n'a PAS été
     * enregistrée comme référence (statut brut `incomplete`, cf. CommonPage::visualCheckpoint()) :
     * elle sort avec le statut `baseline`, que l'API connaît (un statut inconnu y fait
     * rejeter tout le run) ; sans fichier de référence, l'API n'en propose aucune.
     *
     * `threshold` reste toujours numérique (exigé par l'API) : en mode budget
     * de pixels, c'est le ratio équivalent 1 - max_diff_pixels / total_pixels.
     * `max_diff_pixels` est null en mode ratio historique (seuil explicite seul).
     *
     * `origin` = [x, y] du coin haut-gauche de la capture dans la page (null si inconnu).
     *
     * `updated` = true quand une référence existante a été remplacée
     * (PRESTAFLOW_VISUAL_UPDATE) ; false sinon, y compris pour une 1re baseline.
     *
     * `broken_images` = URL des images de la zone restées cassées sur la
     * capture (requête échouée, 20 au plus) ; [] si aucune. Informatif : le
     * statut n'en tient pas compte. `broken_images_reloaded` = la page a été
     * rechargée une fois pour des images cassées avant cette capture (que la
     * relance les ait réparées ou non).
     *
     * @return array<int, array{name: string, tag: ?string, status: string, score: ?float, threshold: float, changed_pixels: ?int, total_pixels: ?int, max_diff_pixels: ?int, origin: ?array{0: int, 1: int}, updated: bool, incomplete: bool, broken_images: list<string>, broken_images_reloaded: bool, actual_relpath: ?string, diff_relpath: ?string}>
     */
    private static function buildVisualBlock(int $startIndex): array
    {
        $slice = array_slice(self::$visualResults, $startIndex);

        return array_map(static function (array $raw): array {
            $needsFiles = $raw['status'] === 'fail';

            // `incomplete` sort en `baseline` + `incomplete: true` : l'API refuse un statut
            // inconnu (run CI rejeté en entier) ; l'appli lit le drapeau.
            $incomplete = $raw['status'] === 'incomplete';

            return [
                'name' => $raw['name'],
                'tag' => $raw['tag'] ?? null,
                'status' => $incomplete ? 'baseline' : $raw['status'],
                'incomplete' => $incomplete,
                'score' => $raw['score'],
                'threshold' => $raw['threshold'],
                'changed_pixels' => $raw['changed_pixels'] ?? null,
                'total_pixels' => $raw['total_pixels'] ?? null,
                'max_diff_pixels' => $raw['max_diff_pixels'] ?? null,
                'origin' => isset($raw['origin']) && is_array($raw['origin']) && count($raw['origin']) === 2
                    ? array_values(array_map('intval', $raw['origin']))
                    : null,
                'updated' => (bool) ($raw['updated'] ?? false),
                'broken_images' => array_values(array_filter((array) ($raw['broken_images'] ?? []), 'is_string')),
                'broken_images_reloaded' => (bool) ($raw['broken_images_reload']['reloaded'] ?? false),
                'actual_relpath' => ($needsFiles && !empty($raw['actual']))
                    ? \PrestaFlow\Library\Utils\Screenshots::relativeVisualPath('actual', basename($raw['actual']))
                    : null,
                'diff_relpath' => ($needsFiles && !empty($raw['diff']))
                    ? \PrestaFlow\Library\Utils\Screenshots::relativeVisualPath('diff', basename($raw['diff']))
                    : null,
            ];
        }, $slice);
    }

    /**
     * En-têtes HTTP à (ré)appliquer sur CHAQUE page, y compris celles recréées par
     * goToPage (qui ferme puis recrée la page). Alimenté par presetBasicAuth(),
     * presetExtraHeadersFromEnv() et applyEnvironment() ; vidé par clearEnvironment().
     */
    public static array $extraHttpHeaders = [];

    /**
     * Contexte de navigation courant ('FO' | 'BO' | null). Utilisé par
     * recreatePageIfContextChanged() pour n'imposer un close+createPage que
     * lorsqu'on bascule entre FrontOffice et BackOffice (ou au premier appel).
     * Une navigation intra-contexte réutilise la page courante — session,
     * cookies et JS state conservés — ce qui économise ~3s par navigation.
     */
    public static ?string $currentContext = null;

    /**
     * Navigateur déjà connecté et URI du socket associé : sans cette mémoïsation,
     * getBrowser() rouvre une WebSocket et un handshake CDP par appel.
     */
    protected static $browserInstance = null;
    protected static ?string $browserInstanceSocket = null;

    /**
     * Owner of the keepAlive browser files, see scopeBrowserFilesTo().
     */
    protected static ?string $browserFilesScope = null;

    /** Overrides posés par l'app (matrice visuelle) avant la création du navigateur. */
    protected static ?array $browserOptionOverrides = null;

    /**
     * Ne s'applique qu'à la PROCHAINE création de navigateur (dans getBrowser(),
     * quand aucun socket vivant n'est réutilisé) : un navigateur déjà lancé garde
     * sa taille/UA d'origine tant qu'on ne l'a pas fermé. Pour appliquer un nouvel
     * override à un navigateur déjà en cours, appeler resetBrowser() juste après.
     */
    public static function useBrowserOptions(?int $width, ?int $height, ?string $userAgent): void
    {
        self::$browserOptionOverrides = ($width === null && $height === null && $userAgent === null)
            ? null
            : ['width' => $width, 'height' => $height, 'userAgent' => $userAgent];
    }

    /**
     * Délai (ms) des appels synchrones à Chrome (evaluate, querySelector…),
     * l'option `sendSyncDefaultTimeout` de chrome-php : PRESTAFLOW_CDP_TIMEOUT,
     * sinon 5000, le défaut de chrome-php. Appliqué au lancement du navigateur
     * comme à la reconnexion au navigateur partagé.
     */
    public static function cdpTimeout(): int
    {
        $value = (int) Env::get('PRESTAFLOW_CDP_TIMEOUT');

        return $value > 0 ? $value : 5000;
    }

    /** @return array{windowSize: array{0:int,1:int}, userAgent: string} */
    public static function browserOptions(): array
    {
        $o = self::$browserOptionOverrides ?? [];

        $width = (int) (($o['width'] ?? null) ?: Env::get('PRESTAFLOW_WINDOW_SIZE_WIDTH'));
        if ($width <= 0) {
            $width = 1920;
        }

        $height = (int) (($o['height'] ?? null) ?: Env::get('PRESTAFLOW_WINDOW_SIZE_HEIGHT'));
        if ($height <= 0) {
            $height = 1080;
        }

        return [
            'windowSize' => [$width, $height],
            'userAgent' => (string) (($o['userAgent'] ?? null) ?: Env::get('PRESTAFLOW_USER_AGENT', 'PrestaFlow')),
        ];
    }

    /**
     * Ferme le navigateur partagé et oublie son socket : le prochain getBrowser()
     * en relancera un neuf (nécessaire quand la taille de fenêtre change).
     *
     * Si ce process n'a pas de navigateur en cache (self::$browserInstance) mais
     * qu'un fichier socket existe, on tente de s'y connecter pour le fermer quand
     * même : sinon un navigateur keepAlive lancé par un process précédent (ou
     * après un crash) resterait orphelin en arrière-plan.
     *
     * Hypothèse : un seul process possède le navigateur partagé à la fois (le
     * fichier socket est global, pas process-local). Des runs concurrents sur la
     * même machine/storage peuvent donc se fermer mutuellement leur navigateur.
     */
    public static function resetBrowser(): void
    {
        // Navigateur distant : on ferme la session de ce process, sans toucher aux
        // fichiers .browser (jamais écrits dans ce mode) ; le prochain getBrowser()
        // ouvre une nouvelle session distante.
        if (self::remoteBrowserConfig() !== null) {
            try {
                self::$browserInstance?->close();
            } catch (\Throwable) {
                // session déjà terminée / injoignable
            }
            self::$browserInstance = null;
            self::$browserInstanceSocket = null;

            return;
        }

        $socketFile = self::getFilePath('.browser');

        try {
            if (self::$browserInstance !== null) {
                self::$browserInstance->close();
            } elseif (file_exists($socketFile)) {
                $socket = trim((string) file_get_contents($socketFile));
                if ($socket !== '') {
                    BrowserFactory::connectToBrowser($socket)->close();
                }
            }
        } catch (\Throwable) {
            // navigateur déjà mort / injoignable : rien à faire
        }

        // Tous les Chrome lancés sous ce scope, pas seulement le dernier : un
        // navigateur remplacé ou un lancement raté n'a plus de fichier socket.
        LaunchedBrowsers::killAll();

        self::$browserInstance = null;
        self::$browserInstanceSocket = null;
        @unlink($socketFile);
        @unlink(self::getFilePath('.browser-options'));
    }

    protected $draft = false;
    protected $groups = 'all';

    /**
     * Valeur brute de l'URL BO quand loadGlobals() l'a complétée à partir de
     * l'URL FO de l'environnement (PRESTAFLOW_BO_URL relative : chemin, ni
     * absolue ni `//hôte`, vide, ou défaut `admin-dev/`) ; null sinon (BO
     * absolue, globals fournies). Permet à VisualTestsSuite::applySuiteUrls()
     * de suivre une $shopUrl du fichier.
     */
    protected ?string $backOfficeRelative = null;

    public function __construct(bool $loadGlobals = true, bool $getBrowser = true)
    {
        if ($loadGlobals) {
            $this->loadGlobals();
        } else {
            // Une suite a toujours une version ($psVersion, onVersion, env,
            // sinon 8.1.0) : before() la vérifie, et il n'y a plus de repli
            // implicite dans Version::getMajorVersion().
            $this->resolveVersion();
        }

        $this->before(getBrowser: $getBrowser);
    }

    public function getParam($paramName)
    {
        return $this->scenarioParams[$this->scenarioName][$paramName] ?? $this->dataset[$paramName] ?? null;
    }

    public function store(string $key, mixed $value): static
    {
        $this->store[$key] = $value;

        return $this;
    }

    public function retrieve(string $key, mixed $default = null): mixed
    {
        return $this->store[$key] ?? $default;
    }

    public function describe(string $description)
    {
        $this->title = $description;

        return $this;
    }

    public function getStats() : array
    {
        return $this->stats;
    }

    public function getSuite() : string
    {
        return $this->suite;
    }

    public function getDescribe() : string
    {
        return $this->title;
    }

    public function with(array $datasets = [])
    {
        $this->datasets = $datasets;

        return $this;
    }

    public function getDatasets() : array
    {
        return $this->datasets;
    }

    public function scenario($class, array $params = [])
    {
        $scenario = new $class($this, $params);

        $this->scenarioParams[get_class($scenario)] = $scenario->params;

        return $this;
    }

    /**
     * Préparation de la suite : les tests du scénario s'exécutent une fois, avant tous les
     * autres (quel que soit l'ordre de déclaration et les datasets). S'il échoue, les tests de
     * la suite sont sautés — même avec skipWhenFailed(false) — mais le teardown s'exécute.
     * Ex. : couper le reCAPTCHA de connexion d'une préprod avant des tests connectés.
     */
    public function setup($class, array $params = []): static
    {
        return $this->phaseScenario('setup', $class, $params);
    }

    /**
     * Remise en état : les tests du scénario s'exécutent une fois, après tous les autres, et
     * toujours — après un échec, un skip de la suite ou un setup en échec.
     */
    public function teardown($class, array $params = []): static
    {
        return $this->phaseScenario('teardown', $class, $params);
    }

    /** @var array{setup: array<int, array>, teardown: array<int, array>} */
    protected array $phaseTests = ['setup' => [], 'teardown' => []];

    /** Un test de préparation a échoué : les tests de la suite sont sautés. */
    protected bool $setupFailed = false;

    private function phaseScenario(string $phase, $class, array $params): static
    {
        $before = count($this->tests ?? []);
        $this->scenario($class, $params);
        $added = array_splice($this->tests, $before);
        foreach ($added as $test) {
            $test['phase'] = $phase;
            $this->phaseTests[$phase][] = $test;
        }

        return $this;
    }

    public function it(string $description, Closure $steps)
    {
        $reflection = new \ReflectionFunction($steps);
        $this->tests[] = [
            'title' => $description,
            'steps' => $steps,
            'datasets' => $this->datasets,
            'file' => $reflection->getFileName(),
            'line' => $reflection->getStartLine(),
        ];

        return $this;
    }

    /**
     * Skip the running test with a reason, from inside an it() closure.
     * $skipRemaining skips the rest of the suite with the same reason.
     */
    public function skipWithReason(string $reason, bool $skipRemaining = false): never
    {
        throw new SkipTestException($reason, $skipRemaining);
    }

    public function skip(string $description, Closure $steps)
    {
        $reflection = new \ReflectionFunction($steps);
        $this->tests[] = [
            'title' => $description,
            'steps' => $steps,
            'skip' => true,
            'file' => $reflection->getFileName(),
            'line' => $reflection->getStartLine(),
        ];

        return $this;
    }

    /**
     * Skips the test declared just before on the given environments of the project (PrestaFlow
     * sets PRESTAFLOW_ENVIRONMENT to the name of the environment a run targets: Production,
     * Preprod…). Case and surrounding spaces do not count. The test still runs everywhere else,
     * and wherever no environment is given (a run outside PrestaFlow, a project without any).
     *
     *     $this->it('pays with the new module', fn () => …)->skipOn('Production');
     *     $this->it('…', fn () => …)->skipOn(['Production', 'Principal'], 'not deployed yet');
     *
     * @param string|list<string> $environments
     */
    public function skipOn(string|array $environments, ?string $reason = null): static
    {
        $index = array_key_last($this->tests);
        if ($index === null) {
            throw new \LogicException('skipOn() applies to the test declared just before it: call it after it().');
        }

        $names = [];
        foreach ((array) $environments as $environment) {
            $name = self::environmentKey((string) $environment);
            if ($name === '') {
                throw new \InvalidArgumentException('skipOn() takes environment names, not an empty string.');
            }
            $names[] = $name;
        }

        $this->tests[$index]['skipOn'] = $names;
        $this->tests[$index]['skipOnReason'] = $reason;

        return $this;
    }

    /** Name of the environment the run targets (PRESTAFLOW_ENVIRONMENT), '' when none is given. */
    public static function currentEnvironment(): string
    {
        return trim((string) Env::get('PRESTAFLOW_ENVIRONMENT', ''));
    }

    private static function environmentKey(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    /** Reason to skip this test on the current environment (skipOn()), null to run it. */
    private function skippedOnEnvironment(array $test): ?string
    {
        $current = self::currentEnvironment();
        if (empty($test['skipOn']) || $current === '' || !in_array(self::environmentKey($current), $test['skipOn'], true)) {
            return null;
        }

        $reason = trim((string) ($test['skipOnReason'] ?? ''));

        return sprintf('Skipped on %s%s', $current, $reason !== '' ? ': ' . $reason : '');
    }

    public function todo(string $description, Closure $steps)
    {
        $reflection = new \ReflectionFunction($steps);
        $this->tests[] = [
            'title' => $description,
            'steps' => $steps,
            'todo' => true,
            'file' => $reflection->getFileName(),
            'line' => $reflection->getStartLine(),
        ];

        return $this;
    }

    public function isSkippable($test)
    {
        if (isset($test['skip']) && $test['skip']) {
            return true;
        }

        return false;
    }

    public function isSkipWhenFailed() : bool
    {
        return $this->skipWhenFailed !== false;
    }

    public function isSkippableCauseFailed($test)
    {
        if ($this->failed && $this->isSkipWhenFailed()) {
            return true;
        }

        return false;
    }

    /**
     * What a failed test does to the tests after it: true (default) skips them all,
     * false runs them all, self::SKIP_DATASET skips only the rest of the failed
     * test's dataset — the next dataset starts again from its first test.
     */
    public function skipWhenFailed(bool|string $skipWhenFailed = true)
    {
        if (is_string($skipWhenFailed) && $skipWhenFailed !== self::SKIP_DATASET) {
            throw new \InvalidArgumentException(sprintf(
                'skipWhenFailed() takes true, false or TestsSuite::SKIP_DATASET (\'%s\'), not \'%s\'.',
                self::SKIP_DATASET,
                $skipWhenFailed
            ));
        }

        $this->skipWhenFailed = $skipWhenFailed;
        return $this;
    }

    public function isTodoable($test)
    {
        if (isset($test['todo']) && $test['todo']) {
            return true;
        }

        return false;
    }

    public function isDraft() : bool
    {
        return (bool) $this->draft;
    }

    public function getGroups() : string|array
    {
        return $this->groups;
    }

    /**
     * Scope the keepAlive browser files (socket, options) to one run.
     *
     * Without a scope they sit at one path per machine, which every PrestaFlow
     * process shares: a run would reconnect to the Chrome another run is
     * driving, and ExecuteSuite, which closes that browser and deletes the file
     * when it ends, would tear it down under the other run ("The page was
     * closed and is not available anymore"). A run scopes the files to itself
     * so it only ever finds, and releases, the browser it launched.
     *
     * Null restores the shared path, for callers outside ExecuteSuite that
     * rely on reconnecting to an existing browser.
     */
    public static function scopeBrowserFilesTo(?string $scope): void
    {
        self::$browserFilesScope = ($scope === null || $scope === '') ? null : $scope;
    }

    public static function getFilePath($filename = '.browser')
    {
        if (self::$browserFilesScope !== null) {
            $filename = self::$browserFilesScope.'-'.$filename;
        }

        if (function_exists('storage_path')) {
            $dir = storage_path().'/datas';
            if (!is_dir($dir)) {
                @mkdir($dir, 0777, true);
            }
            return $dir.'/'.$filename;
        }

        return sys_get_temp_dir().'/prestaflow-'.$filename;
    }


    public static function _getBrowser(bool $headless = true, bool $force = true, array $globals = [])
    {
        $browser = null;

        $windowWidth = (int)$globals['BROWSER']['WINDOW_SIZE_WIDTH'] ?? 1920;
        $windowHeight = (int) $globals['BROWSER']['WINDOW_SIZE_HEIGHT'] ?? 1000;

        if ($windowWidth <= 0) {
            $windowWidth = 1920;
        }
        if ($windowHeight <= 0) {
            $windowHeight = 1000;
        }

        $browserOptions = [
            'userAgent' => $globals['BROWSER']['USER_AGENT'] ?? 'PrestaFlow',
            'keepAlive' => true,
            'windowSize' => [$windowWidth, $windowHeight],
            'headless' => (bool) $headless,
        ];

        $browserOptionsFile = TestsSuite::getFilePath('.browser-options');
        $socketFile = TestsSuite::getFilePath('.browser');

        $socket = null;
        if (file_exists($browserOptionsFile)) {
            $browserOptionsDatas = \file_get_contents($browserOptionsFile);
            $savedBrowserOptions = \json_decode($browserOptionsDatas, true);

            if (is_array($savedBrowserOptions)
                && count($browserOptions) == count($savedBrowserOptions)
                && array_diff($browserOptions, $savedBrowserOptions) === array_diff($savedBrowserOptions, $browserOptions)) {
                if (file_exists($socketFile)) {
                    $socket = \file_get_contents($socketFile);

                    if (!strlen($socket)) {
                        $socket = null;
                    }
                }
            } else {
                // options have changed, remove socket file to force new browser creation
                if (file_exists($socketFile)) {
                    unlink($socketFile);
                }
            }
        }

        try {
            if ($socket === null) {
                if (!$force) {
                    return null;
                }
                throw new BrowserConnectionFailed('');
            }
            $browser = BrowserFactory::connectToBrowser($socket, ['sendSyncDefaultTimeout' => self::cdpTimeout()]);
        } catch (BrowserConnectionFailed | OperationTimedOut $e) {
            if (!$force) {
                return null;
            }

            $profile = LaunchedBrowsers::newProfileDir();
            try {
                $browser = (new BrowserFactory())->createBrowser($browserOptions + [
                    'sendSyncDefaultTimeout' => self::cdpTimeout(),
                    'userDataDir' => $profile,
                ]);
            } catch (\Throwable $launchError) {
                LaunchedBrowsers::kill($profile);
                throw $launchError;
            }

            \file_put_contents($browserOptionsFile, \json_encode($browserOptions));
            \file_put_contents($socketFile, $browser->getSocketUri());
        }

        return $browser;
    }

    public static function getSocketFilePath()
    {
        return self::getFilePath('.browser');
    }

    /**
     * Navigateur distant demandé par l'environnement, null sinon :
     *  - PRESTAFLOW_BROWSER_WS : adresse ws:// ou wss:// du navigateur
     *    (Cloudflare Browser Run, Chrome en conteneur derrière un proxy…) ;
     *  - PRESTAFLOW_BROWSER_WS_TOKEN : jeton facultatif, envoyé dans l'en-tête
     *    `Authorization: Bearer …` de la poignée de main.
     *
     * Le jeton ne sort jamais de cet en-tête : ni fichier .browser, ni message
     * d'erreur (RemoteBrowser::redact()).
     *
     * @return array{uri: string, headers: array<string,string>}|null
     */
    public static function remoteBrowserConfig(): ?array
    {
        $uri = trim((string) Env::get('PRESTAFLOW_BROWSER_WS', ''));
        if ($uri === '') {
            return null;
        }

        $headers = [];
        $token = trim((string) Env::get('PRESTAFLOW_BROWSER_WS_TOKEN', ''));
        if ($token !== '') {
            $headers['Authorization'] = 'Bearer '.$token;
        }

        return ['uri' => $uri, 'headers' => $headers];
    }

    /**
     * getBrowser() en mode navigateur distant : une session par process, gardée
     * en mémoire seulement (rien dans .browser, que d'autres process liraient).
     * Jamais de Chrome local de repli : si la session ne s'ouvre pas, l'exception
     * remonte. Taille et user agent courants (browserOptions()) posés sur chaque page.
     *
     * @param array{uri: string, headers: array<string,string>} $remote
     */
    private static function getRemoteBrowser(array $remote, bool $force): ?RemoteBrowser
    {
        if (self::$browserInstance instanceof RemoteBrowser
            && self::$browserInstance->getConnection()->isConnected()) {
            return self::$browserInstance;
        }

        self::$browserInstance = null;
        self::$browserInstanceSocket = null;

        if (!$force) {
            return null;
        }

        $opts = self::browserOptions();
        $browser = RemoteBrowser::connect(
            $remote['uri'],
            $remote['headers'],
            self::cdpTimeout(),
            $opts['windowSize'],
            $opts['userAgent'],
        );

        self::$browserInstance = $browser;

        return $browser;
    }

    public static function getBrowser(bool $headless = true, bool $force = true)
    {
        $remote = self::remoteBrowserConfig();
        if ($remote !== null) {
            return self::getRemoteBrowser($remote, $force);
        }

        $browser = null;

        $socketFile = TestsSuite::getFilePath('.browser');

        $socket = null;
        if (file_exists($socketFile)) {
            $socket = \file_get_contents($socketFile);

            if (!strlen($socket)) {
                $socket = null;
            }
        }

        // Socket disparu/changé ou navigateur mort : le cache est périmé. isConnected()
        // ne lit que l'état local de la socket, sans aller-retour CDP.
        if (self::$browserInstance !== null) {
            if ($socket !== null
                && self::$browserInstanceSocket === $socket
                && self::$browserInstance->getConnection()->isConnected()) {
                return self::$browserInstance;
            }

            self::$browserInstance = null;
            self::$browserInstanceSocket = null;
        }

        try {
            if ($socket === null) {
                if (!$force) {
                    return null;
                }
                throw new BrowserConnectionFailed('');
            }
            $browser = BrowserFactory::connectToBrowser($socket, ['sendSyncDefaultTimeout' => self::cdpTimeout()]);
        } catch (BrowserConnectionFailed | OperationTimedOut $e) {
            if (!$force) {
                return null;
            }

            // Dimensions de la fenêtre et user agent : overrides posés par
            // useBrowserOptions() sinon PRESTAFLOW_WINDOW_SIZE_WIDTH/HEIGHT /
            // PRESTAFLOW_USER_AGENT en env (utile pour émuler mobile/tablet/desktop).
            // Défaut FHD 1920×1080.
            $opts = self::browserOptions();

            $options = [
                'userAgent' => $opts['userAgent'],
                'keepAlive' => true,
                'windowSize' => $opts['windowSize'],
                'headless' => (bool) $headless,
                'ignoreCertificateErrors' => true,
                'sendSyncDefaultTimeout' => self::cdpTimeout(),
            ];

            // Le lancement d'un navigateur « froid » échoue parfois au handshake
            // CDP (« Message could not be sent. Reason: the connection is closed »).
            // On réessaie quelques fois : sinon toute la suite ne tourne pas (et,
            // sans rapport JUnit produit, le job peut passer au vert à tort).
            $browser = null;
            $lastError = null;
            for ($attempt = 0; $attempt < 3; $attempt++) {
                // Profil dédié et noté : chrome-php ne tue pas un Chrome keepAlive
                // dont le handshake échoue après le démarrage du processus.
                $profile = LaunchedBrowsers::newProfileDir();
                try {
                    $browser = (new BrowserFactory())->createBrowser($options + ['userDataDir' => $profile]);
                    $socket = $browser->getSocketUri();
                    \file_put_contents($socketFile, $socket);
                    $lastError = null;
                    break;
                } catch (\Throwable $e2) {
                    $lastError = $e2;
                    $browser = null;
                    LaunchedBrowsers::kill($profile);
                    usleep(700000);
                }
            }

            if ($lastError !== null) {
                throw $lastError;
            }
        }

        self::$browserInstance = $browser;
        self::$browserInstanceSocket = $socket;

        return $browser;
    }

    /**
     * Whether this process already holds a browser. Lets a page decide to read
     * something from the shop only when a run is actually driving one (never
     * from a unit test, never by launching Chrome as a side effect).
     */
    public static function pfHasBrowser(): bool
    {
        return self::$browserInstance !== null;
    }

    public static function getPage()
    {
        // L'énumération des targets (getPages) peut floter au démarrage à froid,
        // pendant qu'une page se ferme/crée : « Call to a member function
        // getTargetInfo() on null ». On réessaie quelques fois avant d'échouer.
        for ($try = 1; ; $try++) {
            try {
                // Un seul getBrowser() et une seule énumération par tentative : on ne
                // réénumère qu'après un createPage() effectif.
                $browser = TestsSuite::getBrowser();
                $pages = $browser?->getPages();

                if (count($pages) == 0) {
                    $browser?->createPage();

                    // Si on vient de créer la page (aucune n'existait), les en-têtes
                    // persistants (ex. Authorization Basic Auth) doivent y être appliqués
                    // AVANT que le consommateur n'y navigue. Sans ça, un goToUrl() ferait
                    // sa navigation sans Basic Auth → 401 → chrome-error. Les chemins
                    // via goToPage font déjà applyExtraHttpHeaders eux-mêmes.
                    TestsSuite::applyExtraHttpHeaders();

                    $pages = $browser?->getPages();
                }

                return $pages[0];
            } catch (\Throwable $e) {
                if ($try >= 3) {
                    throw $e;
                }
                usleep(500000);
            }
        }
    }

    public function before($headless = null, bool $getBrowser = true)
    {
        $this->suite = get_class($this);
        $this->start_time = hrtime(true);

        // Each suite reads the shop's URLs afresh: the app runs many suites,
        // possibly against several shops, in one process.
        \PrestaFlow\Library\Pages\FrontOfficePage::pfClearShopUrls();

        if (!$this->isVersionSupported()) {
            throw new Error('This version of PrestaShop is not supported by PrestaFlow.');
        }

        if ($headless === null) {
            $headless = $this->isHeadlessMode();
        }

        if ($getBrowser === false) {
            return;
        }

        TestsSuite::getBrowser(headless: $headless, force: true);
        TestsSuite::bringPageToFront();

        // 1) Nettoyer les cookies héritées de la suite précédente. Cet appel doit
        //    précéder presetEnvCookies() : sinon il EFFACE les cookies qu'on vient
        //    tout juste de poser (ex. ___kbgdcc pour neutraliser un bandeau RGPD →
        //    le bandeau ré-apparaît, un « h1 » générique attrape « Centre de
        //    paramètres des cookies » et les tests plantent).
        try {
            $page = TestsSuite::getPage();
            if ($page !== null) {
                $page->getSession()->sendMessageSync(
                    new \HeadlessChromium\Communication\Message('Network.clearBrowserCookies')
                );
            }
        } catch (\Throwable $e) {
        }

        // 2) Authentification HTTP Basic (env) posée en header sur TOUTES les
        // requêtes (navigation top-level, sous-ressources ET XHR), avant toute
        // navigation. Plus fiable que des identifiants dans l'URL, que Chrome
        // n'applique pas aux requêtes XHR ni toujours aux redirections.
        $this->presetBasicAuth();

        // 2b) En-têtes HTTP arbitraires depuis l'environnement (PRESTAFLOW_EXTRA_HEADERS,
        // JSON objet). Utiles pour un bypass WAF/CDN (Cloudflare WAF Skip rule via
        // `X-CI-Bypass: <secret>`), du request tracing (`X-Request-Id`), etc.
        // Posés APRÈS Basic Auth pour pouvoir les surcharger si besoin.
        $this->presetExtraHeadersFromEnv();

        // 2c) Accept-Language = the run's language, without a region.
        $this->presetAcceptLanguage();

        // 3) Pré-réglage de cookies fournis via l'environnement (PRESTAFLOW_COOKIES,
        // JSON), avant toute navigation. Pratique pour neutraliser un bandeau de
        // consentement (RGPD) sur un environnement protégé/preprod.
        $this->presetEnvCookies();

        $this->start_time = hrtime(true);
    }

    /**
     * Environnement du run (Basic Auth, en-têtes PRESTAFLOW_EXTRA_HEADERS, cookies
     * PRESTAFLOW_COOKIES) appliqué à un navigateur et à une page donnés, pour ceux
     * qui ne passent pas par before() : PageSnapshot::take() et le sélecteur
     * visuel de l'app. Mêmes étapes, dans le même ordre, que before() :
     *  1. Basic Auth → TestsSuite::$extraHttpHeaders['Authorization'] ;
     *  2. PRESTAFLOW_EXTRA_HEADERS fusionnés par-dessus ;
     *  3. en-têtes posés sur la connexion (setConnectionHttpHeaders) et sur la page
     *     (Network.enable puis setExtraHTTPHeaders), à chacune des deux étapes ;
     *  4. cookies PRESTAFLOW_COOKIES posés sur la page.
     *
     * Cookie sans `domain` : posé avant toute navigation, la page est sur
     * about:blank, dont chrome-php tirerait un domaine nul (cookie refusé par
     * CDP). Le domaine vient alors du host de son `url`, sinon de $defaultUrl.
     *
     * Valeurs lues dans l'environnement (Env::get), jamais écrites dans un message
     * ni un journal. Sans variable, rien n'est posé. Best-effort comme before().
     * Les en-têtes restent dans TestsSuite::$extraHttpHeaders : clearEnvironment()
     * les oublie (PageSnapshot::take() sauvegarde et rétablit le tableau lui-même).
     *
     * @param object      $browser    \HeadlessChromium\Browser ; typé object pour les doubles de test
     * @param object      $page       \HeadlessChromium\Page ; typé object pour les doubles de test
     * @param string|null $defaultUrl URL qui sera visitée : son host sert de domaine aux cookies sans domain ni url exploitable
     */
    public static function applyEnvironment(object $browser, object $page, ?string $defaultUrl = null): void
    {
        $browserOf = static fn () => $browser;
        $pageOf = static fn () => $page;

        self::presetBasicAuthOn($browserOf, $pageOf);
        self::presetExtraHeadersOn($browserOf, $pageOf);
        self::presetCookiesOn($pageOf, $defaultUrl);
    }

    /**
     * Oublie les en-têtes persistants (TestsSuite::$extraHttpHeaders). Le run ne
     * l'appelle pas ; l'app l'appelle en libérant le navigateur du sélecteur
     * visuel, pour qu'un worker persistant ne garde pas les en-têtes d'un job
     * pour le suivant.
     *
     * N'oublie QUE le tableau statique : les en-têtes déjà posés sur la connexion
     * d'un navigateur (setConnectionHttpHeaders, hérités par chaque nouvelle page)
     * y restent. Fermer ou réinitialiser ce navigateur après usage (resetBrowser()).
     */
    public static function clearEnvironment(): void
    {
        TestsSuite::$extraHttpHeaders = [];
    }

    /**
     * Authentification HTTP Basic via l'environnement, posée en en-tête sur toutes
     * les requêtes (utile pour un environnement protégé : preprod/staging).
     *
     * PRESTAFLOW_BASIC_USER / PRESTAFLOW_BASIC_PASS. Best-effort.
     *
     * On pose l'en-tête au niveau de la CONNEXION du navigateur : BrowserFactory
     * réapplique ces en-têtes à chaque nouvelle page. C'est indispensable car
     * FrontOfficePage::goToPage() ferme la page courante et en crée une neuve —
     * un en-tête posé uniquement sur la page initiale serait perdu. On l'applique
     * aussi à la page courante pour couvrir la toute première navigation.
     *
     * Gardée pour les suites qui la surchargent : même code qu'applyEnvironment(),
     * sur le navigateur partagé et sa page courante.
     */
    protected function presetBasicAuth(): void
    {
        self::presetBasicAuthOn(
            static fn () => TestsSuite::getBrowser(),
            static fn () => TestsSuite::getPage(),
        );
    }

    /**
     * En-têtes HTTP arbitraires depuis l'environnement PRESTAFLOW_EXTRA_HEADERS.
     *
     * Format : objet JSON `{"Header-Name": "value", ...}`. Chaque paire est
     * fusionnée dans self::$extraHttpHeaders — donc appliquée à toutes les
     * requêtes (navigation top-level, sous-ressources, XHR) et réappliquée
     * après chaque recreatePage(). Mêmes garanties que presetBasicAuth().
     *
     * Cas d'usage :
     *  - Bypass WAF/CDN (ex. Cloudflare WAF Skip rule : `X-CI-Bypass: <secret>`)
     *  - Request tracing (`X-Request-Id`, `X-CI-Run: <id>`)
     *  - En-têtes spécifiques d'un edge (Netlify, Vercel, etc.)
     *
     * Best-effort : JSON invalide → warning stderr, on n'interrompt pas le
     * bootstrap. Les clés non-string ou valeurs non-string sont ignorées.
     *
     * Gardée pour les suites qui la surchargent : même code qu'applyEnvironment(),
     * sur le navigateur partagé (sans en lancer un) et sa page courante.
     */
    protected function presetExtraHeadersFromEnv(): void
    {
        self::presetExtraHeadersOn(
            static fn () => TestsSuite::getBrowser(force: false),
            static fn () => TestsSuite::getPage(),
        );
    }

    /**
     * The Accept-Language header the browser sends: the run's language alone
     * (PRESTAFLOW_LOCALE, "en"), never a region, unless PRESTAFLOW_EXTRA_HEADERS
     * sets one.
     *
     * With PS_DETECT_COUNTRY (on by default), PrestaShop picks the visitor's
     * country from the region of this header, and the address forms preselect
     * it. Chrome otherwise sends the locale of the machine it runs on: fr-FR on
     * a French laptop (France preselected), en-US on a CI runner (United States
     * preselected). On a shop whose payment modules are restricted to some
     * countries, the same checkout then passes on one machine and finds "no
     * payment method available" on the other. Without a region, PrestaShop
     * keeps its default country wherever the run happens.
     */
    protected function presetAcceptLanguage(): void
    {
        // Only PRESTAFLOW_EXTRA_HEADERS wins: a value left in the static array by
        // an earlier suite of the process (another locale) is replaced.
        $fromEnv = json_decode((string) Env::get('PRESTAFLOW_EXTRA_HEADERS', ''), true);
        foreach (array_keys(is_array($fromEnv) ? $fromEnv : []) as $name) {
            if (strcasecmp((string) $name, 'Accept-Language') === 0) {
                return;
            }
        }

        $language = self::acceptLanguageFor((string) ($this->globals['LOCALE'] ?? Env::get('PRESTAFLOW_LOCALE', 'en')));
        TestsSuite::$extraHttpHeaders['Accept-Language'] = $language;

        $browser = TestsSuite::getBrowser(force: false);
        if ($browser) {
            try {
                $browser->getConnection()->setConnectionHttpHeaders(TestsSuite::$extraHttpHeaders);
            } catch (Throwable $e) {
                // best-effort
            }
        }
        self::pushExtraHttpHeaders(TestsSuite::getPage());
    }

    /** "en", "fr-FR", "pt_BR" => "en", "fr", "pt"; anything unusable => "en". */
    public static function acceptLanguageFor(string $locale): string
    {
        $language = strtolower((string) preg_replace('/[-_].*$/', '', trim($locale)));

        return preg_match('/^[a-z]{2,3}$/', $language) ? $language : 'en';
    }

    /**
     * Étape Basic Auth de before() et d'applyEnvironment(). Navigateur et page
     * sont résolus seulement quand une variable est posée : sans variable, le run
     * n'ouvre rien de plus qu'avant.
     *
     * @param \Closure(): ?object $browserOf
     * @param \Closure(): ?object $pageOf
     */
    private static function presetBasicAuthOn(\Closure $browserOf, \Closure $pageOf): void
    {
        $user = Env::get('PRESTAFLOW_BASIC_USER');
        $pass = Env::get('PRESTAFLOW_BASIC_PASS');
        if ($user === null || $user === '') {
            return;
        }

        $authHeader = 'Basic '.\base64_encode($user.':'.($pass ?? ''));

        // Mémorisé pour réapplication après chaque (re)création de page (goToPage).
        TestsSuite::$extraHttpHeaders['Authorization'] = $authHeader;

        $browser = $browserOf();
        if ($browser) {
            try {
                // Hérité par chaque page créée ensuite (dont le createPage de goToPage).
                $browser->getConnection()->setConnectionHttpHeaders(['Authorization' => $authHeader]);
            } catch (Throwable $e) {
                // best-effort
            }
        }

        // Applique sur la page courante (première navigation).
        self::pushExtraHttpHeaders($pageOf());
    }

    /**
     * Étape PRESTAFLOW_EXTRA_HEADERS de before() et d'applyEnvironment().
     *
     * @param \Closure(): ?object $browserOf
     * @param \Closure(): ?object $pageOf
     */
    private static function presetExtraHeadersOn(\Closure $browserOf, \Closure $pageOf): void
    {
        $raw = Env::get('PRESTAFLOW_EXTRA_HEADERS');
        if ($raw === null || $raw === '') {
            return;
        }

        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            // STDERR n'existe qu'en CLI : applyEnvironment() tourne aussi dans une requête web (php-fpm).
            $msg = "[PrestaFlow] PRESTAFLOW_EXTRA_HEADERS: JSON invalide, ignoré.\n";
            defined('STDERR') ? fwrite(STDERR, $msg) : error_log(trim($msg));
            return;
        }

        $added = [];
        foreach ($decoded as $name => $value) {
            if (!is_string($name) || $name === '' || !is_scalar($value)) {
                continue;
            }
            $added[$name] = (string) $value;
        }
        if ($added === []) {
            return;
        }

        // Merge : on préserve les en-têtes déjà posés (ex. Authorization par
        // presetBasicAuth). L'ordre d'appel dans before() fait que Basic Auth
        // gagne — sauf si l'utilisateur redéfinit explicitement 'Authorization'
        // dans PRESTAFLOW_EXTRA_HEADERS (surcharge volontaire).
        TestsSuite::$extraHttpHeaders = array_merge(TestsSuite::$extraHttpHeaders, $added);

        // Même chemin d'application que Basic Auth : au niveau de la connexion
        // pour héritage par chaque nouvelle page, puis sur la page courante.
        $browser = $browserOf();
        if ($browser) {
            try {
                $browser->getConnection()->setConnectionHttpHeaders(TestsSuite::$extraHttpHeaders);
            } catch (Throwable $e) {
                // best-effort
            }

            self::pushExtraHttpHeaders($pageOf());
        }
    }

    /**
     * Ferme la page courante et en crée une fraîche, en réappliquant les en-têtes
     * persistants (ex. Authorization Basic Auth). C'est LE point d'entrée pour
     * démarrer sur une session propre : sans le applyExtraHttpHeaders derrière, la
     * navigation qui suit part sans en-têtes → 401 → chrome-error://. Idempotent
     * quant aux en-têtes (no-op si aucun n'est défini).
     */
    public static function recreatePage(): void
    {
        TestsSuite::getPage()?->close();
        TestsSuite::getBrowser()?->createPage();
        TestsSuite::bringPageToFront();
        TestsSuite::applyExtraHttpHeaders();
        // Vidéo de débogage : le flux suit la nouvelle page.
        ScreenRecorder::current()?->follow(self::currentSession());
        ConsoleErrors::instance()->follow(self::currentSession());
        FailedRequests::instance()->follow(self::currentSession());
    }

    /**
     * Met la page courante au premier plan (document.visibilityState = visible).
     *
     * Le navigateur est gardé entre les runs (keepAlive) et une page recréée ou retrouvée n'est
     * pas forcément l'onglet actif. Une page masquée est ralentie par Chrome : chaque événement
     * souris attend une image (~5 s, au-delà du délai CDP par défaut, d'où « Operation timed
     * out after 5s » sur Stripe Checkout), les animations et le screencast de la vidéo sont
     * gelés. Sans effet sur le reste si l'appel échoue.
     */
    public static function bringPageToFront(): void
    {
        try {
            TestsSuite::getPage()?->getSession()->sendMessageSync(
                new \HeadlessChromium\Communication\Message('Page.bringToFront'),
                3000
            );
        } catch (\Throwable) {
            // Page en cours de fermeture : la suivante sera mise au premier plan à sa création.
        }
    }

    /** Session CDP de la page courante, ou null si elle est inaccessible. */
    private static function currentSession(): ?object
    {
        try {
            return TestsSuite::getPage()?->getSession();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * PRESTAFLOW_ONLY_TEST="<titre>" : ne garde que ce test (rejeu d'un test en échec). Plusieurs titres,
     * un par ligne, gardent ces tests dans l'ordre de la suite (rejeu des tests en échec d'un run). Un
     * titre introuvable donne un test en échec, jamais une suite vide qui passerait pour verte.
     *
     * @param  list<array<string, mixed>>  $tests
     * @return list<array<string, mixed>>
     */
    public static function onlyTest(array $tests): array
    {
        $only = array_values(array_unique(array_filter(
            array_map('trim', explode("\n", str_replace("\r", '', (string) Env::get('PRESTAFLOW_ONLY_TEST', '')))),
            fn (string $title) => $title !== '',
        )));
        if ($only === []) {
            return $tests;
        }

        $kept = array_values(array_filter($tests, fn (array $t) => in_array(trim((string) ($t['title'] ?? '')), $only, true)));
        $found = array_map(fn (array $t) => trim((string) ($t['title'] ?? '')), $kept);
        foreach (array_diff($only, $found) as $missing) {
            $kept[] = [
                'title' => $missing,
                'steps' => static function () use ($missing): void {
                    throw new \RuntimeException(sprintf('Test introuvable dans la suite : « %s ».', $missing));
                },
                'datasets' => [],
                'dataset' => 1,
                'file' => __FILE__,
                'line' => __LINE__,
            ];
        }

        return $kept;
    }

    /**
     * Variante contextuelle de recreatePage(). Ne recrée la page que si le
     * contexte de navigation change (FO ↔ BO) ou au tout premier appel. Sinon,
     * réutilise la page courante et se contente de réappliquer les en-têtes
     * persistants — la session (cookies, JS state) est conservée, ce qui est
     * généralement souhaité pour un scénario multi-étapes dans un même côté.
     */
    public static function recreatePageIfContextChanged(string $context): void
    {
        if (TestsSuite::$currentContext === $context && TestsSuite::getPage() !== null) {
            TestsSuite::applyExtraHttpHeaders();
            return;
        }
        TestsSuite::recreatePage();
        TestsSuite::$currentContext = $context;
    }

    /**
     * (Ré)applique self::$extraHttpHeaders sur la page courante. À appeler après
     * toute (re)création de page — notamment dans goToPage — car un en-tête posé
     * sur une page fermée est perdu. Best-effort.
     */
    public static function applyExtraHttpHeaders(): void
    {
        if (empty(TestsSuite::$extraHttpHeaders)) {
            return;
        }

        self::pushExtraHttpHeaders(TestsSuite::getPage());
    }

    /** Pose self::$extraHttpHeaders sur $page (rien sans en-tête ni page). Best-effort. */
    private static function pushExtraHttpHeaders(?object $page): void
    {
        if (empty(TestsSuite::$extraHttpHeaders) || !$page) {
            return;
        }

        try {
            // Network doit être activé pour que Network.setExtraHTTPHeaders prenne effet.
            $page->getSession()->sendMessageSync(new Message('Network.enable'));
            $page->setExtraHTTPHeaders(TestsSuite::$extraHttpHeaders);
        } catch (Throwable $e) {
            // best-effort
        }
    }

    /**
     * Pré-règle des cookies fournis via l'environnement, avant toute navigation.
     *
     * PRESTAFLOW_COOKIES = tableau JSON d'objets {name, value, domain?, path?, secure?}.
     * Exemple (neutraliser un bandeau RGPD Knowband) :
     *   PRESTAFLOW_COOKIES=[{"name":"___kbgdcc","value":"eyIx...","domain":"preprod.example.com"}]
     *
     * Best-effort : n'interrompt jamais l'exécution si l'API cookies échoue.
     *
     * Gardée pour les suites qui la surchargent : même code qu'applyEnvironment(),
     * sur la page courante du navigateur partagé.
     */
    protected function presetEnvCookies(): void
    {
        self::presetCookiesOn(static fn () => TestsSuite::getPage());
    }

    /**
     * Étape PRESTAFLOW_COOKIES de before() et d'applyEnvironment().
     *
     * Sans `domain`, le domaine vient du host de `url`, sinon de $defaultUrl
     * (before() n'en donne pas : chrome-php le tire alors de la page courante).
     * Une `url` inexploitable (sans schéma, malformée, non chaîne) passe à
     * $defaultUrl. Poser `domain` explicitement fait un cookie de domaine
     * (sous-domaines compris) et non host-only : chrome-php l'impose de toute
     * façon (domain = host de la page courante quand il manque).
     *
     * @param \Closure(): ?object $pageOf
     * @param string|null         $defaultUrl repli pour un cookie sans domain ni url exploitable
     */
    private static function presetCookiesOn(\Closure $pageOf, ?string $defaultUrl = null): void
    {
        $raw = Env::get('PRESTAFLOW_COOKIES');
        if (!$raw) {
            return;
        }

        $cookies = \json_decode($raw, true);
        if (!is_array($cookies)) {
            return;
        }

        $page = $pageOf();
        if (!$page) {
            return;
        }

        foreach ($cookies as $c) {
            if (empty($c['name'])) {
                continue;
            }

            $params = [];
            foreach (['domain', 'path', 'secure', 'httpOnly', 'sameSite', 'expires', 'url'] as $key) {
                if (array_key_exists($key, $c)) {
                    $params[$key] = $c[$key];
                }
            }
            if (!isset($params['path'])) {
                $params['path'] = '/';
            }
            if (empty($params['domain'])) {
                // url du cookie d'abord, puis $defaultUrl : une url sans schéma (host null),
                // malformée (false) ou non chaîne passe au candidat suivant.
                foreach ([$params['url'] ?? null, $defaultUrl] as $candidate) {
                    $host = is_string($candidate) ? \parse_url($candidate, PHP_URL_HOST) : null;
                    if (is_string($host) && $host !== '') {
                        $params['domain'] = $host;
                        break;
                    }
                }
            }

            try {
                $page->setCookies([
                    Cookie::create($c['name'], (string) ($c['value'] ?? ''), $params),
                ])->await();
            } catch (Throwable $e) {
                // best-effort
            }
        }
    }

    public function after()
    {
        // The keepAlive browser is intentionally left open so the next suite in
        // the same run can reconnect to it. It is closed once at the end of the
        // run by the command (ExecuteSuite).
        $this->end_time = hrtime(true);
        $this->stats['time'] = round(($this->end_time - $this->start_time) / 1e+6);
    }

    public function getInstructions(&$test)
    {
        if ($this->cli) {
            return;
        }

        $instructions = [];
        $reflection = new \ReflectionFunction($test['steps']);

        if (isset(self::$lines[$reflection->getFileName()])) {
            $lines = self::$lines[$reflection->getFileName()];
        } else {
            $lines = file($reflection->getFileName());
            self::$lines[$reflection->getFileName()] = $lines;
        }
        for ($i = ($reflection->getStartLine() - 1) ; $i < ($reflection->getEndLine()) ; $i++) {
            $instructions[$i] = $lines[$i];
        }

        return $test['code'] = $instructions;
    }

    public function init()
    {
        $this->stats = [
            'passes' => 0,
            'failures' => 0,
            'skips' => 0,
            'skippeds' => 0,
            'todos' => 0,
            'assertions' => 0,
            'time' => 0,
        ];

        return $this;
    }

    public function setLocale(string $locale)
    {
        self::$locale = $locale;
        Expect::setLocale($locale);
    }

    public function setGlobals(array $globals = [])
    {
        $this->globals = array_merge($this->globals, $globals);
        if (isset($globals['BO'])) {
            // URL BO fournie : plus de valeur brute à recompléter.
            $this->backOfficeRelative = null;
        }

        $this->resolveVersion();
        $this->setLocale($this->globals['LOCALE'] ?? 'en');

        return $this;
    }

    public function setSelectors(array $selectors = [])
    {
        $this->customs['selectors'] = $selectors;

        return $this;
    }

    public function setMessages(array $messages = [])
    {
        $this->customs['messages'] = $messages;

        return $this;
    }

    public function setUrls(array $urls = [])
    {
        $this->customs['urls'] = $urls;

        return $this;
    }

    /**
     * Reads both $dir/.env and $dir/.env.local. Precedence: a variable exported
     * in the shell beats both files (immutable repository), and .env.local
     * beats .env. Within one load, Dotenv lets a later file overwrite what an
     * earlier one set, hence .env first. shortCircuit is off on purpose:
     * Dotenv's default reads only the first file it finds, and a .env.local
     * then hid every key of .env. A missing directory or file is not an error.
     */
    public static function loadDotenvFiles(string $dir): void
    {
        Dotenv::createImmutable($dir, ['.env', '.env.local'], false)->safeLoad();
    }

    public function loadGlobals()
    {
        // Répertoire de travail courant : le CLI `prestaflow` est lancé depuis la
        // racine du projet qui consomme la lib, où se trouvent .env / .env.local.
        // C'est le chemin le plus fiable, y compris quand la lib est installée en
        // symlink (path repo Composer) — auquel cas __DIR__ pointe hors du projet.
        self::loadDotenvFiles((string) getcwd());
        self::loadDotenvFiles(__DIR__.'/../../');
        // When importing the library in a project, the .env file is not in the same directory
        self::loadDotenvFiles(__DIR__.'/../../../../../');

        if (Env::has('PRESTAFLOW_DEBUG')) {
            $_ENV['PRESTAFLOW_DEBUG'] = filter_var(Env::get('PRESTAFLOW_DEBUG'), FILTER_VALIDATE_BOOLEAN);
        } else {
            $_ENV['PRESTAFLOW_DEBUG'] = false;
        }

        if (Env::has('PRESTAFLOW_HEADLESS')) {
            $_ENV['PRESTAFLOW_HEADLESS'] = filter_var(Env::get('PRESTAFLOW_HEADLESS'), FILTER_VALIDATE_BOOLEAN);
        } else {
            $_ENV['PRESTAFLOW_HEADLESS'] = true;
        }

        if (Env::has('PRESTAFLOW_PREFIX_LOCALE')) {
            $_ENV['PRESTAFLOW_PREFIX_LOCALE'] = filter_var(Env::get('PRESTAFLOW_PREFIX_LOCALE'), FILTER_VALIDATE_BOOLEAN);
        } else {
            $_ENV['PRESTAFLOW_PREFIX_LOCALE'] = false;
        }

        if (Env::has('PRESTAFLOW_VERBOSE')) {
            $_ENV['PRESTAFLOW_VERBOSE'] = filter_var(Env::get('PRESTAFLOW_VERBOSE'), FILTER_VALIDATE_BOOLEAN);
        } else {
            $_ENV['PRESTAFLOW_VERBOSE'] = true;
        }

        $frontOfficeUrl = Env::get('PRESTAFLOW_FO_URL', 'https://localhost/');
        if (!str_ends_with($frontOfficeUrl, '/')) {
            $frontOfficeUrl .= '/';
        }

        // Règle unique (BackOfficeUrl, la même que l'app et que $backOfficeUrl) :
        // chemin relatif complété par l'URL FO sans requête ni fragment,
        // `//hôte` au schéma de la FO, absolue gardée. Aucun refus ici.
        $rawBackOffice = (string) Env::get('PRESTAFLOW_BO_URL', 'admin-dev/');
        $trimmedBackOffice = trim($rawBackOffice);
        // Une valeur vide reste « relative » ('') : la BO suit alors une $shopUrl du fichier.
        $this->backOfficeRelative = ($trimmedBackOffice === '' || BackOfficeUrl::isRelative($trimmedBackOffice)) ? $trimmedBackOffice : null;
        $backOfficeUrl = BackOfficeUrl::resolve($rawBackOffice, $frontOfficeUrl);

        $this->globals = [
            'PS_VERSION' => Env::get('PRESTAFLOW_PS_VERSION', '8.1.0'),
            'LOCALE' => Env::get('PRESTAFLOW_LOCALE', 'en'),
            // Langue du back-office (celle de l'employé) ; vide = LOCALE.
            'BO_LOCALE' => (string) Env::get('PRESTAFLOW_BO_LOCALE', ''),
            // Selector variants are merged per theme. Classic is the default
            // because it is the library's historical baseline — see
            // CommonPage::getSelectors().
            'THEME' => Env::get('PRESTAFLOW_THEME', 'classic'),
            'PREFIX_LOCALE' => (bool) Env::get('PRESTAFLOW_PREFIX_LOCALE', false),
            'BO' => [
                'URL' => $backOfficeUrl,
                // No default account: a run against the user's shop must not
                // silently try PrestaShop's demo credentials. Login pages skip
                // with a clear reason when these are empty.
                'EMAIL' => (string) Env::get('PRESTAFLOW_BO_EMAIL', ''),
                'PASSWD' => (string) Env::get('PRESTAFLOW_BO_PASSWD', ''),
            ],
            'FO' => [
                'URL' => $frontOfficeUrl,
                'EMAIL' => (string) Env::get('PRESTAFLOW_FO_EMAIL', ''),
                'PASSWD' => (string) Env::get('PRESTAFLOW_FO_PASSWD', ''),
            ],
            // Shop the back-office settings of the scenarios are written for
            // (multistore). 1 is the shop every install starts with.
            'SHOP_ID' => max(1, (int) Env::get('PRESTAFLOW_SHOP_ID', 1)),
            'DEBUG' => (bool) Env::get('PRESTAFLOW_DEBUG', false),
            'VERBOSE' => (bool) Env::get('PRESTAFLOW_VERBOSE', true),
            'BROWSER' => [
                'HEADLESS' => (bool) Env::get('PRESTAFLOW_HEADLESS', true),
                'WINDOW_SIZE_HEIGHT' => Env::get('PRESTAFLOW_WINDOW_SIZE_HEIGHT', 1080),
                'WINDOW_SIZE_WIDTH' => Env::get('PRESTAFLOW_WINDOW_SIZE_WIDTH', 1920),
                'USER_AGENT' => Env::get('PRESTAFLOW_USER_AGENT', 'PrestaFlow'),
            ],
        ];

        // Not the environment alone: a suite may pin its version through
        // $psVersion or onVersion(), which resolveVersion() lets win.
        $this->resolveVersion();
        $this->setLocale(Env::get('PRESTAFLOW_LOCALE', 'en'));
    }

    public function isVerboseMode(): bool
    {
        return $this->getGlobals()['VERBOSE'] ?? true;
    }

    public function isHeadlessMode(): bool
    {
        return $this->getGlobals()['BROWSER']['HEADLESS'] ?? true;
    }

    public function isDebugMode(): bool
    {
        return $this->getGlobals()['DEBUG'] ?? false;
    }

    public function getGlobals() : array
    {
        if (!is_array($this->globals)) {
            throw new Exception('Globals are not set. Please call loadGlobals() first.');
        }
        return $this->globals;
    }

    public function run($cli = false, ?OutputInterface $output = null, string $mode = 'full', string $section = '', mixed $sectionOutput = null)
    {
        $this->cli = $cli;
        $this->output = $output;
        $this->outputMode = $mode;
        // images cassées en permanence : propres à ce run
        self::$persistentBrokenImages = [];

        if (!empty($section) && $sectionOutput !== null) {
            $this->outputSections[$section] = $sectionOutput;
        }

        if (!$this->init) {
            $this->init();
            $this->init = true;
        }

        $className = str_replace('\\', '/', $this->suite);

        $sectionId = ($this->cli ? 'cli-' : '') . sha1(str_replace('\\', '-', $this->suite));
        if (!array_key_exists($sectionId, $this->outputSections)) {
            if ($this->cli && self::OUTPUT_JSON !== $this->getOutputMode()) {
                $this->outputSections[$sectionId] = $output->section();
            } else {
                $this->outputSections[$sectionId] = [];
            }
        }

        if (isset($this->tests) && is_array($this->tests)) {
            $this->info($this->title, newLine: true, section: $sectionId);
            $this->cli(title: 'Suite:', bold: false, titleColor: 'gray', secondaryColor: 'white', message: $className, section: $sectionId);

            // Get DataSets
            $datasets = $this->getDatasets();
            if (count($datasets) === 0) {
                // Trick to get at least one execution of tests
                $datasets[] = [];
            }

            $tests = [];
            foreach ($datasets as $key => $dataset) {
                foreach ($this->tests as &$test) {
                    $test['datasets'] = $dataset;
                    $test['dataset'] = $key + 1;
                    $tests[] = $test;
                }
            }
            unset($test);
            // Setup et teardown : une fois chacun, autour des tests (filtrés par onlyTest, pas eux).
            $phase = static fn (array $t): array => [...$t, 'datasets' => [], 'dataset' => 1];
            $this->tests = [
                ...array_map($phase, $this->phaseTests['setup']),
                ...self::onlyTest($tests),
                ...array_map($phase, $this->phaseTests['teardown']),
            ];
            $this->setupFailed = false;
            $this->skipRemainingReason = null;
            $recorder = ScreenRecorder::current();
            $previousDataset = null;

            foreach ($this->tests as $testIndex => &$test) {
                $visualStartIndex = count(self::$visualResults);

                // Dataset scope: a failure only skips the rest of its own dataset.
                if ($this->skipWhenFailed === self::SKIP_DATASET && $test['dataset'] !== $previousDataset) {
                    $this->failed = false;
                }
                $previousDataset = $test['dataset'];

                try {
                    $startTime = hrtime(true);

                    $this->dataset = $test['datasets'];

                    $this->getInstructions($test);

                    $testPhase = $test['phase'] ?? null;
                    if ($testPhase === null && $this->setupFailed) {
                        // Préparation en échec : la boutique n'est pas dans l'état attendu.
                        $test['state'] = 'skipped';
                        $this->stats['skippeds']++;
                    } else if ($testPhase !== 'teardown' && $this->skipRemainingReason !== null) {
                        $test['state'] = 'skip';
                        $this->stats['skips']++;
                        Expect::$expectMessage['skip'][] = $this->skipRemainingReason;
                    } else if ($this->isSkippable($test) === true) {
                        $test['state'] = 'skip';
                        $this->stats['skips']++;
                    } else if (($environmentSkip = $this->skippedOnEnvironment($test)) !== null) {
                        // Planned on this environment: a skip with its reason, never a failure.
                        $test['state'] = 'skip';
                        $this->stats['skips']++;
                        Expect::$expectMessage['skip'][] = $environmentSkip;
                    } else if ($testPhase !== 'teardown' && $this->isSkippableCauseFailed($test) === true) {
                        $test['state'] = 'skipped';
                        $this->stats['skippeds']++;
                    } else if ($this->isTodoable($test) === true) {
                        $test['state'] = 'todo';
                        $this->stats['todos']++;
                    } else {
                        $this->scenarioName = null;

                        $reflection = new \ReflectionFunction($test['steps']);
                        $this->scenarioName = $reflection->getClosureCalledClass()->name;

                        ConsoleErrors::instance()->beginTest(self::currentSession());
                        FailedRequests::instance()->beginTest(self::currentSession());
                        if ($recorder !== null) {
                            $recorder->beginTest($testIndex, (string) $test['title'], self::currentSession());
                            $test['video'] = $testIndex;
                        }

                        $test['steps']->call($this);
                        // Expect::soft() mismatches fail the test here, all at once.
                        Expect::flushSoftFailures();
                        $this->stats['assertions'] += Expect::getNbAssertions();

                        $this->attachWarning($test);

                        $test['state'] = 'pass';
                        $this->stats['passes']++;
                    }
                } catch (SkipTestException $e) {
                    // The shop lacks what the test needs: a skip with its reason,
                    // not a failure, and never a reason to skip as if it failed.
                    $test['state'] = 'skip';
                    $this->stats['skips']++;
                    $this->stats['assertions'] += Expect::getNbAssertions();
                    Expect::$expectMessage['skip'][] = $e->getMessage();
                    if ($e->skipRemaining) {
                        $this->skipRemainingReason = $e->getMessage();
                    }
                } catch (OperationTimedOut | UnexpectedValueException | TargetDestroyed | FatalError | Throwable | Exception $e) {
                    $test['state'] = 'fail';
                    $recorder?->fail($e->getMessage(), self::currentSession());
                    // Soft mismatches noted before a hard failure are kept, listed first.
                    Expect::$expectMessage['fail'] = $e instanceof SoftAssertionsException
                        ? $e->failures
                        : [...Expect::takeSoftFailures(), $e->getMessage()];
                    $this->attachWarning($test);
                    $this->attachScreen($test);
                    $this->stats['assertions'] += Expect::getNbAssertions();
                    $this->stats['failures']++;
                    $this->failed = true;
                    if (($test['phase'] ?? null) === 'setup') {
                        $this->setupFailed = true;
                    }
                } finally {
                    // Reset structurel : aucune attache visuelle ne fuite d'un test
                    // à l'autre, quel que soit l'état (pass compris).
                    Expect::$latestAttachments = [];
                    Expect::takeSoftFailures(); // e.g. a skip after soft mismatches: nothing leaks
                    $test['expect'] = Expect::getExpectMessage();
                    $this->attachDebugMessages($test);
                    Expect::getNbAssertions();
                    $endTime = hrtime(true);
                    $test['time'] = round(($endTime - $startTime) / 1e+6);
                    $test['visual'] = self::buildVisualBlock($visualStartIndex);
                    // Erreurs JS et requêtes réseau en échec pendant le test : jointes, sans changer son état.
                    $test['js_errors'] = ConsoleErrors::instance()->endTest();
                    $test['failed_requests'] = FailedRequests::instance()->endTest();
                    $recorder?->endTest((string) $test['state']);

                    match ($test['state']) {
                        'skip' => $this->skipped(test: $test, section: $sectionId, newLine: true),
                        'skipped' => $this->skippedCauseItsFail(test: $test, section: $sectionId, newLine: true),
                        'todo' => $this->toBeDone(test: $test, section: $sectionId, newLine: true),
                        'pass' => $this->pass(test: $test, section: $sectionId, newLine: true),
                        'fail' => $this->fail(test: $test, section: $sectionId, newLine: true),
                        default => $this->info(message: $test, section: $sectionId, newLine: true)
                    };

                    // Progress hook — consumers stream partial state out of a
                    // long-running suite (see the property doc). Swallow any
                    // exception: progress reporting must never break a run.
                    if (is_callable($this->onAfterTest)) {
                        try {
                            ($this->onAfterTest)($this, $test);
                        } catch (Throwable $__) {
                            // deliberately silent
                        }
                    }
                }
            }

            unset($test);
            $recorder?->stop();

            $endTime = hrtime(true);
            $this->stats['time'] = round(($endTime - $this->start_time) / 1e+6);

            $tests = [];
            if ($this->stats['failures']) {
                $tests[] = sprintf('<fg=red;options=bold>%d failures</>', $this->stats['failures']);
            }
            if ($this->stats['passes']) {
                $tests[] = sprintf('<fg=green;options=bold>%d passed</>', $this->stats['passes']);
            }
            if ($this->stats['skips']) {
                $tests[] = sprintf('<fg=bright-yellow;options=bold>%d skips</>', $this->stats['skips']);
            }
            if ($this->stats['skippeds']) {
                $tests[] = sprintf('<fg=bright-yellow;options=bold>%d skippeds</>', $this->stats['skippeds']);
            }
            if ($this->stats['todos']) {
                $tests[] = sprintf('<fg=blue;options=bold>%d todos</>', $this->stats['todos']);
            }

            if ($this->cli && self::OUTPUT_JSON !== $this->getOutputMode()) {
                $this->outputSections[$sectionId]->writeln('');
                $this->outputSections[$sectionId]->writeln([
                        sprintf(
                            '  <fg=gray>Tests:</>    <fg=default>%s</><fg=gray> (%s assertions)</>',
                            implode('<fg=gray>,</> ', $tests),
                        (int) $this->stats['assertions']
                    ),
                ]);
                $this->outputSections[$sectionId]->writeln(sprintf('  <fg=gray>Duration:</> <fg=white>%ss</>', $this->formatSeconds($this->stats['time'])));
            } else {
                $this->outputSections[$sectionId]['stats'] = $this->stats;
                $this->outputSections[$sectionId]['duration'] = $this->formatSeconds($this->stats['time']).'s';
            }
        }

        $this->after();

        if (!empty($section)) {
            return $this->outputSections[$section];
        }
    }

    public function console(string|array $message): static
    {
        return $this->log($message);
    }

    public function log(string|array $message): static
    {
        self::$pendingDebugMessages[] = is_array($message)
            ? json_encode($message, JSON_PRETTY_PRINT)
            : $message;

        return $this;
    }

    public function attachWarning(&$test)
    {
        $test['warning'] = Expect::$latestWarning;
        $this->warnings[] = $test['warning'];
    }

    public function attachScreen(&$test)
    {
        $test['screen'] = Expect::$latestError;
        $this->screens[] = $test['screen'];

        $test['attachments'] = Expect::$latestAttachments ?? [];

        if (!empty(Expect::$latestScreenshotError)) {
            $this->log('Screenshot capture failed: ' . Expect::$latestScreenshotError);
            Expect::$latestScreenshotError = null;
        }
    }

    public function attachDebugMessages(&$test)
    {
        $test['debug'] = self::$pendingDebugMessages;
        self::$pendingDebugMessages = [];
    }

    public function results($json = true)
    {
        $results = [
            'suite' => $this->suite,
            'title' => $this->title,
            'stats' => $this->stats,
            'tests' => $this->tests,
            'warnings' => $this->warnings,
            'screens' => $this->screens,
        ];

        if (true === $json) {
            return json_encode($results);
        }

        return $results;
    }
}
