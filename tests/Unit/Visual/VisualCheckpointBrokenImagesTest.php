<?php

namespace PrestaFlow\Tests\Unit\Visual;

use PHPUnit\Framework\TestCase;
use PrestaFlow\Library\Expects\Expect;
use PrestaFlow\Library\Pages\CommonPage;
use PrestaFlow\Library\Tests\TestsSuite;
use PrestaFlow\Library\Tests\VisualTestsSuite;
use PrestaFlow\Library\Visual\PageScripts;

/**
 * Images cassées dans la zone capturée (requête échouée : complete et
 * naturalWidth 0) : une relance de la page par checkpoint, puis la capture,
 * avec la liste des images restées cassées dans le résultat du checkpoint.
 */
final class VisualCheckpointBrokenImagesTest extends TestCase
{
    private const ENV = 'PRESTAFLOW_VISUAL_RELOAD_BROKEN_IMAGES';

    private string $cwd;
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->cwd = getcwd();
        $this->tmpDir = sys_get_temp_dir().'/pfvis_broken_'.getmypid().'_'.uniqid();
        @mkdir($this->tmpDir, 0777, true);
        chdir($this->tmpDir);

        TestsSuite::$visualResults = [];
        TestsSuite::$persistentBrokenImages = [];
        Expect::setWarning('');
        $this->clearEnv();
    }

    protected function tearDown(): void
    {
        chdir($this->cwd);
        TestsSuite::$visualResults = [];
        TestsSuite::$persistentBrokenImages = [];
        Expect::setWarning('');
        $this->clearEnv();
    }

    private function clearEnv(): void
    {
        unset($_ENV[self::ENV], $_SERVER[self::ENV]);
        putenv(self::ENV);
    }

    /**
     * Page factice : chaque évaluation du script de détection consomme la
     * réponse suivante de $broken (liste d'URL ; la dernière se répète). Le
     * rechargement et sa garde sont simulés. Journal : évaluations, captures,
     * RELOAD, STABLE, ELEMENT, dans l'ordre.
     *
     * @param list<list<string>> $broken
     */
    private function makePage(array $broken, ?string $blocker = null, ?\Throwable $reloadError = null, array $scroll = [0, 0]): CommonPage
    {
        $page = new class ('en', '8.1.0', [], $broken, $blocker, $reloadError, $scroll) extends CommonPage {
            public array $log = [];
            public int $reloads = 0;
            public int $blockerCalls = 0;
            /** Rapports successifs du script d'attente des images (le dernier se répète). */
            public array $waits = [];

            public function __construct($locale, $version, $options, public array $broken, public ?string $blocker, public ?\Throwable $reloadError, public array $scroll)
            {
                parent::__construct($locale, $version, $options);
            }

            protected function visualReloadBlocker(): ?string
            {
                $this->blockerCalls++;

                return $this->blocker;
            }

            protected function reloadForVisualImages(): void
            {
                $this->log[] = 'RELOAD';
                $this->reloads++;
                if ($this->reloadError !== null) {
                    throw $this->reloadError;
                }
            }

            public function waitForStable(int $timeout = 5000): bool
            {
                $this->log[] = 'STABLE';

                return true;
            }

            public function answer(string $js): mixed
            {
                if (str_contains($js, PageScripts::BROKEN_IMAGES)) {
                    $next = count($this->broken) > 1 ? array_shift($this->broken) : ($this->broken[0] ?? []);

                    return json_encode($next);
                }
                if (str_contains($js, 'pendingSources')) {
                    $wait = count($this->waits) > 1 ? array_shift($this->waits) : ($this->waits[0] ?? []);

                    return json_encode($wait + ['timedOut' => false, 'waitedMs' => 50, 'images' => 3, 'pending' => 0, 'failed' => 0, 'fonts' => true]);
                }
                if (str_contains($js, 'window.innerWidth, window.innerHeight')) {
                    return [1280, 720];
                }
                if (str_contains($js, '[window.scrollX, window.scrollY]')) {
                    return $this->scroll;
                }

                return null;
            }

            public function getPage()
            {
                $outer = $this;

                return new class ($outer) {
                    public function __construct(private $outer)
                    {
                    }

                    public function screenshot(array $opts = [])
                    {
                        $this->outer->log[] = 'SCREENSHOT';

                        return new class {
                            public function saveToFile(string $path): void
                            {
                                $img = imagecreatetruecolor(40, 40);
                                imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
                                imagepng($img, $path);
                            }
                        };
                    }

                    public function getFullPageClip()
                    {
                        return [];
                    }

                    public function dom()
                    {
                        return new class {
                            public function querySelector(string $selector)
                            {
                                return new class {
                                    public function getClip()
                                    {
                                        return new \HeadlessChromium\Clip(0, 0, 40, 40);
                                    }
                                };
                            }
                        };
                    }

                    public function waitUntilContainsElement(string $selector, int $timeout): void
                    {
                        $this->outer->log[] = 'ELEMENT '.$selector;
                    }

                    public function evaluate(string $js)
                    {
                        $this->outer->log[] = $js;

                        return new class ($js, $this->outer) {
                            public function __construct(private string $js, private $outer)
                            {
                            }

                            public function getReturnValue($timeout = null)
                            {
                                return $this->outer->answer($this->js);
                            }
                        };
                    }
                };
            }
        };

        $page->setMajorVersion('9');
        $page->setLocale('fr');

        return $page;
    }

    private static function isBroken(string $entry): bool
    {
        return str_contains($entry, PageScripts::BROKEN_IMAGES);
    }

    /** Index des entrées du journal qui vérifient $match. */
    private static function indexes(CommonPage $page, \Closure $match): array
    {
        return array_keys(array_filter($page->log, $match));
    }

    private static function shots(CommonPage $page): array
    {
        return self::indexes($page, fn ($e) => $e === 'SCREENSHOT');
    }

    public function test_no_broken_image_no_reload_and_an_empty_list_in_the_result(): void
    {
        $page = $this->makePage([[]]);
        $page->visualCheckpoint('hdr', null, null, false);

        $this->assertSame(0, $page->reloads);
        $this->assertSame(0, $page->blockerCalls, 'garde non consultée sans image cassée');
        $this->assertCount(1, self::shots($page));
        $this->assertSame([], TestsSuite::$visualResults[0]['broken_images']);
        $this->assertNull(TestsSuite::$visualResults[0]['broken_images_reload']);
        $this->assertSame('', Expect::$latestWarning);
    }

    public static function zones(): array
    {
        return [
            'viewport' => [null, false, '"viewport", null'],
            'pleine page' => [null, true, '"full", null'],
            'élément' => ['#header', true, '"element", "#header"'],
        ];
    }

    /** @dataProvider zones */
    public function test_detection_runs_on_the_captured_zone_after_the_images_wait(?string $selector, bool $fullPage, string $args): void
    {
        $page = $this->makePage([[]]);
        $page->visualCheckpoint('hdr', $selector, null, $fullPage);

        $detect = self::indexes($page, fn ($e) => self::isBroken($e));
        $this->assertCount(1, $detect);
        $this->assertStringContainsString('('.$args.', '.CommonPage::MAX_BROKEN_IMAGES.')', $page->log[$detect[0]]);
        $wait = self::indexes($page, fn ($e) => str_contains($e, 'pendingSources'));
        $this->assertGreaterThan($wait[0], $detect[0]);
        $this->assertLessThan(self::shots($page)[0], $detect[0]);
    }

    public function test_broken_image_reloads_once_then_captures_in_the_same_conditions(): void
    {
        $url = 'https://shop.test/img/logo.png';
        $page = $this->makePage([[$url], []], scroll: [0, 350]);
        $page->visualCheckpoint('hdr', null, null, false, 'auto', ['.carousel'], null, ['.popup'], true, null, true);

        $this->assertSame(1, $page->reloads);
        $shots = self::shots($page);
        $this->assertCount(1, $shots, 'pas de capture avec l\'image cassée');
        $reload = array_search('RELOAD', $page->log, true);
        $this->assertLessThan($shots[0], $reload);

        // après la relance : stabilité, défilement d'origine, puis tout le
        // préparatif de la capture de nouveau (gel, masques, hide, attente, détection)
        $after = array_slice($page->log, $reload + 1);
        $this->assertSame('STABLE', $after[0]);
        $this->assertNotEmpty(array_filter($after, fn ($e) => str_contains($e, 'window.scrollTo(0, 350)')));
        foreach (['pf-visual-freeze', 'pf-visual-masks', 'pf-visual-hide', 'pendingSources'] as $marker) {
            $this->assertNotEmpty(array_filter($after, fn ($e) => str_contains($e, $marker) && !str_contains($e, 'remove()')), $marker.' réappliqué après la relance');
        }
        $this->assertCount(1, array_filter($after, fn ($e) => self::isBroken($e)));

        $result = TestsSuite::$visualResults[0];
        $this->assertSame('baseline', $result['status']);
        $this->assertSame([], $result['broken_images']);
        $this->assertSame(['first' => [$url], 'reloaded' => true, 'skipped' => null, 'error' => null], $result['broken_images_reload']);
        $this->assertSame('', Expect::$latestWarning, 'la relance a réparé : rien à signaler');
    }

    public function test_element_is_awaited_again_after_the_reload(): void
    {
        $page = $this->makePage([['https://shop.test/a.png'], []]);
        $page->visualCheckpoint('footer', '#footer', null, true, 'auto', [], null, [], false, null, true);

        $reload = array_search('RELOAD', $page->log, true);
        $elements = self::indexes($page, fn ($e) => $e === 'ELEMENT #footer');
        $this->assertCount(2, $elements);
        $this->assertGreaterThan($reload, $elements[1]);
    }

    public function test_images_still_broken_after_the_reload_are_captured_and_reported_once(): void
    {
        $urls = ['https://shop.test/img/logo.png', 'https://shop.test/img/truck.svg'];
        $page = $this->makePage([$urls]);
        $page->visualCheckpoint('hdr', null, null, true, 'auto', [], null, [], false, null, true);

        $this->assertSame(1, $page->reloads, 'une seule relance par checkpoint');
        $this->assertCount(1, self::shots($page));
        $result = TestsSuite::$visualResults[0];
        $this->assertSame('incomplete', $result['status'], '1re capture incomplète : pas de référence');
        $this->assertSame($urls, $result['broken_images']);
        $this->assertTrue($result['broken_images_reload']['reloaded']);
        $this->assertSame(
            'Images non chargées : 2 en erreur après rechargement (logo.png, truck.svg), capture prise quand même. '.CommonPage::INCOMPLETE_WARNING,
            Expect::$latestWarning
        );
    }

    public function test_first_capture_with_broken_images_is_kept_but_not_saved_as_reference(): void
    {
        $page = $this->makePage([['https://shop.test/a.png']]);
        $page->visualCheckpoint('hdr', null, null, false, 'auto', [], null, [], false, null, false);

        $result = TestsSuite::$visualResults[0];
        $this->assertSame('incomplete', $result['status']);
        $this->assertNull($result['reference']);
        $this->assertNull($result['diff']);
        $this->assertFileExists($result['actual'], 'capture gardée');
        $refs = glob(dirname(\PrestaFlow\Library\Utils\Screenshots::referencePath('x.png')).'/*.png') ?: [];
        $this->assertSame([], $refs, 'aucune référence écrite');
        $this->assertSame([], Expect::$expectMessage['fail'] ?? [], 'test conforme');

        // run suivant, images servies : la capture devient enfin la référence
        TestsSuite::$visualResults = [];
        Expect::setWarning('');
        $page = $this->makePage([[]]);
        $page->visualCheckpoint('hdr', null, null, false, 'auto', [], null, [], false, null, false);
        $this->assertSame('baseline', TestsSuite::$visualResults[0]['status']);
        $this->assertFileExists(TestsSuite::$visualResults[0]['reference']);
    }

    public function test_update_mode_still_saves_a_capture_with_broken_images(): void
    {
        $_ENV['PRESTAFLOW_VISUAL_UPDATE'] = '1';
        putenv('PRESTAFLOW_VISUAL_UPDATE=1');
        try {
            $page = $this->makePage([['https://shop.test/a.png']]);
            $page->visualCheckpoint('hdr', null, null, false, 'auto', [], null, [], false, null, false);
        } finally {
            unset($_ENV['PRESTAFLOW_VISUAL_UPDATE'], $_SERVER['PRESTAFLOW_VISUAL_UPDATE']);
            putenv('PRESTAFLOW_VISUAL_UPDATE');
        }

        $result = TestsSuite::$visualResults[0];
        $this->assertSame('baseline', $result['status'], 'mise à jour demandée : enregistrée');
        $this->assertFileExists($result['reference']);
    }

    public function test_status_of_a_compared_capture_is_left_untouched(): void
    {
        $page = $this->makePage([[]]);
        $page->visualCheckpoint('hdr', null, null, false);
        TestsSuite::$visualResults = [];

        $page = $this->makePage([['https://shop.test/a.png']]);
        $page->visualCheckpoint('hdr', null, null, false);

        $this->assertSame('pass', TestsSuite::$visualResults[0]['status']);
        $this->assertSame(['https://shop.test/a.png'], TestsSuite::$visualResults[0]['broken_images']);
    }

    public function test_reload_can_be_disabled_per_checkpoint(): void
    {
        $page = $this->makePage([['https://shop.test/a.png']]);
        $page->visualCheckpoint('hdr', null, null, false, 'auto', [], null, [], false, null, false);

        $this->assertSame(0, $page->reloads);
        $this->assertSame(0, $page->blockerCalls);
        $this->assertSame(['https://shop.test/a.png'], TestsSuite::$visualResults[0]['broken_images']);
        $this->assertSame(['first' => ['https://shop.test/a.png'], 'reloaded' => false, 'skipped' => 'rechargement désactivé', 'error' => null], TestsSuite::$visualResults[0]['broken_images_reload']);
        $this->assertSame('Images non chargées : 1 en erreur (a.png), page non rechargée (rechargement désactivé), capture prise quand même. '.CommonPage::INCOMPLETE_WARNING, Expect::$latestWarning);
    }

    public function test_reload_switch_reads_the_environment_and_the_checkpoint_wins(): void
    {
        $this->assertTrue(CommonPage::visualReloadOnBrokenImages());

        $_ENV[self::ENV] = '0';
        $this->assertFalse(CommonPage::visualReloadOnBrokenImages());
        $this->assertTrue(CommonPage::visualReloadOnBrokenImages(true), 'l\'option du checkpoint prime');

        $_ENV[self::ENV] = 'false';
        $this->assertFalse(CommonPage::visualReloadOnBrokenImages());
        $_ENV[self::ENV] = '1';
        $this->assertTrue(CommonPage::visualReloadOnBrokenImages());
        $this->assertFalse(CommonPage::visualReloadOnBrokenImages(false));
        $_ENV[self::ENV] = 'n\'importe quoi';
        $this->assertTrue(CommonPage::visualReloadOnBrokenImages(), 'valeur illisible : défaut');

        // suite visuelle (préparatif d'après relance fourni) : la variable coupe la relance
        $_ENV[self::ENV] = '0';
        $page = $this->makePage([['https://shop.test/a.png']]);
        $page->visualCheckpoint('hdr', null, null, false, 'auto', [], null, [], false, null, null, function () {});
        $this->assertSame(0, $page->reloads);
        $this->assertSame(CommonPage::RELOAD_DISABLED, TestsSuite::$visualResults[0]['broken_images_reload']['skipped']);
    }

    public function test_a_page_that_must_not_be_reloaded_is_captured_as_is(): void
    {
        $reason = CommonPage::RELOAD_BLOCKED_FORM;
        $page = $this->makePage([['https://shop.test/a.png']], $reason);
        $page->visualCheckpoint('hdr', null, null, false, 'auto', [], null, [], false, null, true);

        $this->assertSame(0, $page->reloads);
        $this->assertCount(1, self::shots($page));
        $this->assertSame(['first' => ['https://shop.test/a.png'], 'reloaded' => false, 'skipped' => $reason, 'error' => null], TestsSuite::$visualResults[0]['broken_images_reload']);
        $this->assertStringContainsString($reason, Expect::$latestWarning);
    }

    public function test_a_failed_reload_still_captures(): void
    {
        $page = $this->makePage([['https://shop.test/a.png']], null, new \RuntimeException('Navigation timed out'));
        $page->visualCheckpoint('hdr', null, null, false, 'auto', [], null, [], false, null, true);

        $this->assertSame(1, $page->reloads);
        $this->assertCount(1, self::shots($page));
        $reload = TestsSuite::$visualResults[0]['broken_images_reload'];
        $this->assertTrue($reload['reloaded']);
        $this->assertSame('Navigation timed out', $reload['error']);
        $this->assertSame(['https://shop.test/a.png'], TestsSuite::$visualResults[0]['broken_images']);
    }

    public function test_after_reload_callback_replaces_the_default_preparation(): void
    {
        $page = $this->makePage([['https://shop.test/a.png'], []], scroll: [0, 350]);
        $calls = 0;
        $page->visualCheckpoint('hdr', null, null, false, 'auto', [], null, [], false, null, null, function () use (&$calls, $page) {
            $calls++;
            $page->log[] = 'AFTER';
        });

        $this->assertSame(1, $calls);
        $reload = array_search('RELOAD', $page->log, true);
        $this->assertSame('AFTER', $page->log[$reload + 1]);
        $this->assertSame(0, count(array_filter($page->log, fn ($e) => $e === 'STABLE')), 'pas de stabilité par défaut en plus');
        // le défilement relevé avant la relance est rétabli après le préparatif
        $scroll = self::indexes($page, fn ($e) => str_contains($e, 'window.scrollTo(0, 350)'));
        $this->assertCount(1, $scroll);
        $this->assertGreaterThan($reload + 1, $scroll[0]);
    }

    /** Scénario (sans préparatif d'après relance) : pas de relance sans demande explicite. */
    public function test_scenario_capture_does_not_reload_unless_asked(): void
    {
        $page = $this->makePage([['https://shop.test/a.png']]);
        $page->visualCheckpoint('hdr', null, null, false);

        $this->assertSame(0, $page->reloads);
        $this->assertSame(0, $page->blockerCalls);
        $this->assertSame(['https://shop.test/a.png'], TestsSuite::$visualResults[0]['broken_images']);
        $this->assertSame(CommonPage::RELOAD_NOT_REQUESTED, TestsSuite::$visualResults[0]['broken_images_reload']['skipped']);
        $this->assertStringContainsString(CommonPage::RELOAD_NOT_REQUESTED, Expect::$latestWarning);
    }

    /** Suite visuelle (préparatif fourni) : relance par défaut. */
    public function test_suite_capture_reloads_by_default(): void
    {
        $page = $this->makePage([['https://shop.test/a.png'], []]);
        $page->visualCheckpoint('hdr', null, null, false, 'auto', [], null, [], false, null, null, function () {});

        $this->assertSame(1, $page->reloads);
        $this->assertSame([], TestsSuite::$visualResults[0]['broken_images']);
    }

    /** Une image restée cassée après une relance ne fait plus recharger les checkpoints suivants. */
    public function test_permanently_broken_image_is_reloaded_for_only_once_per_run(): void
    {
        $url = 'https://shop.test/img/footer-icon.png';
        $first = $this->makePage([[$url]]);
        $first->visualCheckpoint('header', null, null, false, 'auto', [], null, [], false, null, true);
        $second = $this->makePage([[$url]]);
        $second->visualCheckpoint('footer', null, null, false, 'auto', [], null, [], false, null, true);

        $this->assertSame(1, $first->reloads + $second->reloads);
        $this->assertSame([$url], TestsSuite::$persistentBrokenImages);
        $this->assertSame(CommonPage::RELOAD_ALREADY_BROKEN, TestsSuite::$visualResults[1]['broken_images_reload']['skipped']);
        $this->assertSame([$url], TestsSuite::$visualResults[1]['broken_images']);

        // une nouvelle image cassée, elle, fait encore recharger
        $third = $this->makePage([[$url, 'https://shop.test/img/logo.png']]);
        $third->visualCheckpoint('home', null, null, false, 'auto', [], null, [], false, null, true);
        $this->assertSame(1, $third->reloads);
    }

    /** Relance ratée (délai, préparatif) : rien ne prouve l'erreur permanente, rien n'est retenu. */
    public function test_failed_reload_does_not_mark_images_as_permanently_broken(): void
    {
        $url = 'https://shop.test/img/logo.png';
        $page = $this->makePage([[$url]], null, new \RuntimeException('Navigation timed out'));
        $page->visualCheckpoint('hdr', null, null, false, 'auto', [], null, [], false, null, true);

        $this->assertSame(1, $page->reloads);
        $this->assertSame([], TestsSuite::$persistentBrokenImages);

        $next = $this->makePage([[$url]]);
        $next->visualCheckpoint('footer', null, null, false, 'auto', [], null, [], false, null, true);
        $this->assertSame(1, $next->reloads, 'le checkpoint suivant retente');
    }

    public function test_persistent_broken_images_are_cleared_when_a_suite_runs(): void
    {
        TestsSuite::$persistentBrokenImages = ['https://shop.test/a.png'];
        $suite = new class (loadGlobals: false, getBrowser: false) extends TestsSuite {
        };
        $suite->it('rien', function () {});
        $suite->run();

        $this->assertSame([], TestsSuite::$persistentBrokenImages);
    }

    public function test_a_failing_after_reload_preparation_still_captures(): void
    {
        $page = $this->makePage([['https://shop.test/a.png'], []]);
        $page->visualCheckpoint('hdr', null, null, false, 'auto', [], null, [], false, null, null, function () {
            throw new \RuntimeException('waitFor introuvable');
        });

        $this->assertCount(1, self::shots($page));
        $this->assertSame('waitFor introuvable', TestsSuite::$visualResults[0]['broken_images_reload']['error']);
    }

    /** L'avertissement des images de la 1re passe (abandonnée) ne reste pas sur le test. */
    public function test_first_pass_warning_is_dropped_before_the_second_pass(): void
    {
        Expect::setWarning('Avertissement d\'avant');
        $page = $this->makePage([['https://shop.test/a.png'], []]);
        $page->waits = [['timedOut' => true, 'pending' => 1, 'pendingSources' => ['slow.png']], []];
        $page->visualCheckpoint('hdr', null, null, false, 'auto', [], null, [], false, null, true);

        $this->assertSame(1, $page->reloads);
        $this->assertSame('Avertissement d\'avant', Expect::$latestWarning);
    }

    /** Règle de relance : adresse http(s) atteinte autrement que par un formulaire. */
    public function test_reload_rule_skips_form_submissions_and_non_http_pages(): void
    {
        $this->assertNull(CommonPage::reloadBlockerFor(['url' => 'https://shop.test/panier?action=show', 'transitionType' => 'typed']));
        $this->assertNull(CommonPage::reloadBlockerFor(['url' => 'http://shop.test/', 'transitionType' => 'link']));
        $this->assertNull(CommonPage::reloadBlockerFor(['url' => 'https://shop.test/', 'transitionType' => 'reload']));
        $this->assertSame(CommonPage::RELOAD_BLOCKED_FORM, CommonPage::reloadBlockerFor(['url' => 'https://shop.test/commande', 'transitionType' => 'form_submit']));
        $this->assertSame(CommonPage::RELOAD_BLOCKED_URL, CommonPage::reloadBlockerFor(['url' => 'chrome-error://chromewebdata/', 'transitionType' => 'typed']));
        $this->assertSame(CommonPage::RELOAD_BLOCKED_URL, CommonPage::reloadBlockerFor(['url' => 'about:blank']));
        $this->assertSame(CommonPage::RELOAD_BLOCKED_URL, CommonPage::reloadBlockerFor([]));
    }

    public function test_broken_list_parsing_is_bounded_and_defensive(): void
    {
        $this->assertSame([], CommonPage::brokenImagesList(null));
        $this->assertSame([], CommonPage::brokenImagesList('pas du json'));
        $this->assertSame([], CommonPage::brokenImagesList([1280, 720]));
        $this->assertSame(['a', 'b'], CommonPage::brokenImagesList(json_encode(['a', '', ['x'], 'b', 'a'])));

        $many = array_map(fn ($i) => "https://shop.test/{$i}.png", range(1, 30));
        $this->assertCount(CommonPage::MAX_BROKEN_IMAGES, CommonPage::brokenImagesList(json_encode($many)));
    }

    public function test_detection_failure_never_blocks_the_capture(): void
    {
        $page = new class ('en', '8.1.0', []) extends CommonPage {
            public function getPage()
            {
                return new class {
                    public function evaluate(string $js)
                    {
                        throw new \RuntimeException('Execution context was destroyed');
                    }
                };
            }
        };

        $this->assertSame([], $page->brokenVisualImages('viewport', null));
    }

    /** Page non stabilisée : avertissement ajouté à l'existant, sans l'écraser ni le doubler. */
    public function test_unstable_warning_is_appended_not_overwritten(): void
    {
        $suite = new class (loadGlobals: false, getBrowser: false) extends VisualTestsSuite {
            protected function importVisualPage(): void {}
            public function prepare(object $page): void { $this->prepareCapture($page, VisualTestsSuite::normalize(['name' => 'a']), false); }
        };
        $page = new class {
            public function waitForStable(): bool { return false; }
        };
        Expect::setWarning('Autre');
        $suite->prepare($page);
        $suite->prepare($page);

        $this->assertSame('Autre '.VisualTestsSuite::UNSTABLE_WARNING, Expect::$latestWarning);
    }

    public function test_checkpoint_option_is_normalized(): void
    {
        $this->assertNull(VisualTestsSuite::normalize(['name' => 'a'])['reloadOnBrokenImages']);
        $this->assertFalse(VisualTestsSuite::normalize(['name' => 'a', 'reloadOnBrokenImages' => false])['reloadOnBrokenImages']);
        $this->assertFalse(VisualTestsSuite::normalize(['name' => 'a', 'reloadOnBrokenImages' => '0'])['reloadOnBrokenImages']);
        $this->assertTrue(VisualTestsSuite::normalize(['name' => 'a', 'reloadOnBrokenImages' => 1])['reloadOnBrokenImages']);
        $this->assertNull(VisualTestsSuite::normalize(['name' => 'a', 'reloadOnBrokenImages' => 'x'])['reloadOnBrokenImages']);
    }

    /**
     * La suite passe l'option du checkpoint et, pour l'après-relance, son propre
     * préparatif : stabilité et waitFor (le défilement d'avant la relance est
     * rétabli par visualCheckpoint()).
     */
    /**
     * Back-office : pas de relance automatique. Les pages d'admin ne sont pas
     * identiques d'un chargement à l'autre (ordre du gestionnaire de modules
     * en 9.2 sur un conteneur neuf) : la capture rechargée s'écartait de la
     * référence. Relance seulement avec `reloadOnBrokenImages => true`.
     */
    public function test_back_office_suite_reloads_only_when_asked(): void
    {
        $suite = new class (loadGlobals: false, getBrowser: false) extends VisualTestsSuite {
            protected string $area = 'bo';
            protected function importVisualPage(): void {}
            public function capture(object $page, array $cp): void { $this->captureCheckpoint($page, VisualTestsSuite::normalize($cp), 'bo', false); }
        };
        $page = new class {
            public array $args = [];
            public function waitForStable(): bool { return true; }
            public function scrollToTop(): void {}
            public function visualCheckpoint(...$args): void { $this->args = $args; }
        };

        $suite->capture($page, ['name' => 'modules', 'menu' => '#subtab-AdminModulesSf']);
        $this->assertNull($page->args[10]);
        $this->assertNull($page->args[11], 'sans préparatif : visualCheckpoint() ne recharge pas (rechargement non demandé)');

        $suite->capture($page, ['name' => 'modules', 'menu' => '#subtab-AdminModulesSf', 'reloadOnBrokenImages' => true]);
        $this->assertTrue($page->args[10]);
        $this->assertInstanceOf(\Closure::class, $page->args[11]);
    }

    public function test_suite_passes_the_option_and_its_own_preparation_after_reload(): void
    {
        $page = new class {
            public array $log = [];
            public array $args = [];
            public function goToUrl(string $url): void { $this->log[] = 'goto'; }
            public function waitForStable(): bool { $this->log[] = 'stable'; return true; }
            public function waitVisible(string $s): void { $this->log[] = 'waitFor '.$s; }
            public function scrollBelow(string $s): void { $this->log[] = 'scrollBelow '.$s; }
            public function scrollToTop(): void { $this->log[] = 'top'; }
            public function visualCheckpoint(...$args): void
            {
                $this->args = $args;
                $this->log[] = 'capture';
                ($args[11])();
            }
        };
        $suite = new class (loadGlobals: false, getBrowser: false) extends VisualTestsSuite {
            public ?object $fakePage = null;
            protected array $checkpoints = [['name' => 'home', 'path' => '', 'waitFor' => '#main', 'scrollBelow' => '#header', 'reloadOnBrokenImages' => false]];
            protected function importVisualPage(): void { $this->pages['frontOfficePage'] = $this->fakePage; }
        };
        $suite->fakePage = $page;
        $suite->setGlobals([
            'PS_VERSION' => '8.1.0', 'LOCALE' => 'fr', 'PREFIX_LOCALE' => false,
            'FO' => ['URL' => 'https://shop.test', 'EMAIL' => '', 'PASSWD' => ''],
            'BO' => ['URL' => '', 'EMAIL' => '', 'PASSWD' => ''],
        ]);
        $suite->init();
        foreach ($suite->tests as $t) {
            ($t['steps'])->call($suite);
        }

        $this->assertFalse($page->args[10]);
        $this->assertInstanceOf(\Closure::class, $page->args[11]);
        $this->assertSame(
            ['goto', 'stable', 'waitFor #main', 'scrollBelow #header', 'capture', 'stable', 'waitFor #main'],
            $page->log,
            'après la relance : pas de défilement imposé, visualCheckpoint() rétablit celui d\'avant'
        );
    }
}
