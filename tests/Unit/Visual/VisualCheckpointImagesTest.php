<?php

namespace PrestaFlow\Tests\Unit\Visual;

use PHPUnit\Framework\TestCase;
use PrestaFlow\Library\Expects\Expect;
use PrestaFlow\Library\Pages\CommonPage;
use PrestaFlow\Library\Tests\TestsSuite;
use PrestaFlow\Library\Tests\VisualTestsSuite;
use PrestaFlow\Library\Visual\PageScripts;

/**
 * Attente des images avant chaque capture visuelle (CommonPage::waitForVisualImages())
 * et lecture du viewport du tag auto (plus de `0x0` sur une lecture ratée).
 */
final class VisualCheckpointImagesTest extends TestCase
{
    private string $cwd;
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->cwd = getcwd();
        $this->tmpDir = sys_get_temp_dir().'/pfvis_images_'.getmypid().'_'.uniqid();
        @mkdir($this->tmpDir, 0777, true);
        chdir($this->tmpDir);

        TestsSuite::$visualResults = [];
        Expect::setWarning('');
        unset($_ENV['PRESTAFLOW_VISUAL_IMAGES_TIMEOUT']);
        putenv('PRESTAFLOW_VISUAL_IMAGES_TIMEOUT');
    }

    protected function tearDown(): void
    {
        chdir($this->cwd);
        TestsSuite::$visualResults = [];
        Expect::setWarning('');
        unset($_ENV['PRESTAFLOW_VISUAL_IMAGES_TIMEOUT']);
        putenv('PRESTAFLOW_VISUAL_IMAGES_TIMEOUT');
    }

    /**
     * Page factice : $answer(js) donne la valeur de chaque evaluate (une
     * exception y est levée par getReturnValue()). Journal : evaluate et
     * captures, dans l'ordre.
     */
    private function makePage(\Closure $answer): CommonPage
    {
        $page = new class ('en', '8.1.0', [], $answer) extends CommonPage {
            public array $log = [];
            public array $timeouts = [];

            public function __construct($locale, $version, $options, public \Closure $answer)
            {
                parent::__construct($locale, $version, $options);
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
                                if (str_contains($this->js, 'pendingSources')) {
                                    $this->outer->timeouts[] = $timeout;
                                }
                                $value = ($this->outer->answer)($this->js);
                                if ($value instanceof \Throwable) {
                                    throw $value;
                                }

                                return $value;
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

    private static function isWait(string $js): bool
    {
        return str_contains($js, 'pendingSources');
    }

    private static function isViewport(string $js): bool
    {
        return str_contains($js, 'window.innerWidth, window.innerHeight');
    }

    /** Réponses par défaut : viewport 1280×720, images prêtes. */
    private static function answers(?string $wait = null, mixed $viewport = [1280, 720]): \Closure
    {
        $wait ??= json_encode(['timedOut' => false, 'waitedMs' => 120, 'images' => 4, 'pending' => 0, 'failed' => 0, 'fonts' => true]);

        return static function (string $js) use ($wait, $viewport) {
            if (self::isWait($js)) {
                return $wait;
            }
            if (self::isViewport($js)) {
                return $viewport;
            }
            if (str_contains($js, 'scrollY')) {
                return [0, 0];
            }

            return null;
        };
    }

    private function waitIndex(CommonPage $page): ?int
    {
        foreach ($page->log as $i => $entry) {
            if (self::isWait($entry)) {
                return $i;
            }
        }

        return null;
    }

    public function test_default_timeout_is_five_seconds_and_configurable(): void
    {
        $this->assertSame(5000, CommonPage::visualImagesTimeout());
        $this->assertSame(1500, CommonPage::visualImagesTimeout(1500));
        $this->assertSame(0, CommonPage::visualImagesTimeout(-3));
        $this->assertSame(CommonPage::MAX_VISUAL_IMAGES_TIMEOUT_MS, CommonPage::visualImagesTimeout(999999));

        $_ENV['PRESTAFLOW_VISUAL_IMAGES_TIMEOUT'] = '8000';
        $this->assertSame(8000, CommonPage::visualImagesTimeout());
        $this->assertSame(2000, CommonPage::visualImagesTimeout(2000), 'le paramètre du checkpoint prime sur l\'environnement');

        $_ENV['PRESTAFLOW_VISUAL_IMAGES_TIMEOUT'] = '0';
        $this->assertSame(0, CommonPage::visualImagesTimeout());

        $_ENV['PRESTAFLOW_VISUAL_IMAGES_TIMEOUT'] = 'abc';
        $this->assertSame(5000, CommonPage::visualImagesTimeout(), 'valeur non numérique : défaut');
    }

    public static function zones(): array
    {
        return [
            'viewport' => [null, false, "'viewport'"],
            'pleine page' => [null, true, "'full'"],
            'élément' => ['#header', true, "'element'"],
        ];
    }

    /** @dataProvider zones */
    public function test_images_are_awaited_right_before_each_capture(?string $selector, bool $fullPage, string $zone): void
    {
        $page = $this->makePage(self::answers());
        $page->visualCheckpoint('hdr', $selector, null, $fullPage);

        $wait = $this->waitIndex($page);
        $this->assertNotNull($wait, 'script d\'attente des images évalué');
        $this->assertStringContainsString('(5000, '.str_replace("'", '"', $zone), $page->log[$wait]);
        if ($selector !== null) {
            $this->assertStringContainsString('"#header"', $page->log[$wait]);
        }
        $shot = array_search('SCREENSHOT', $page->log, true);
        $this->assertGreaterThan($wait, $shot);

        // animations figées de nouveau après l'attente, avant la capture
        $settle = array_keys(array_filter($page->log, fn ($e) => $e === PageScripts::SETTLE_ANIMATIONS));
        $this->assertNotEmpty(array_filter($settle, fn ($i) => $i > $wait && $i < $shot));

        // le délai CDP couvre le délai du script, avec une marge
        $this->assertGreaterThan(5000, $page->timeouts[0]);
        $this->assertSame('', Expect::$latestWarning);
        $this->assertSame(4, TestsSuite::$visualResults[0]['images']['images']);
    }

    public function test_timeout_takes_the_capture_anyway_with_a_warning(): void
    {
        $wait = json_encode([
            'timedOut' => true, 'waitedMs' => 5003, 'images' => 9, 'pending' => 2,
            'pendingSources' => ['logo.png', 'truck.svg'], 'failed' => 1, 'failedSources' => ['missing.jpg'], 'fonts' => true,
        ]);
        $page = $this->makePage(self::answers($wait));
        $page->visualCheckpoint('hdr', null, null, true);

        $this->assertContains('SCREENSHOT', $page->log);
        $this->assertSame('baseline', TestsSuite::$visualResults[0]['status']);
        $this->assertSame(
            'Images non chargées après 5 s (2 en attente : logo.png, truck.svg), capture prise quand même.',
            Expect::$latestWarning
        );
        $this->assertSame(2, TestsSuite::$visualResults[0]['images']['pending']);
        $this->assertSame(1, TestsSuite::$visualResults[0]['images']['failed']);
    }

    public function test_script_failure_never_blocks_the_capture(): void
    {
        $answers = self::answers();
        $page = $this->makePage(static fn (string $js) => self::isWait($js) ? new \RuntimeException('Execution context was destroyed') : $answers($js));
        $page->visualCheckpoint('hdr', null, null, false);

        $this->assertContains('SCREENSHOT', $page->log);
        $this->assertStringStartsWith(CommonPage::IMAGES_WARNING_PREFIX, Expect::$latestWarning);
        $this->assertStringContainsString('Execution context was destroyed', Expect::$latestWarning);
    }

    public function test_zero_timeout_skips_the_wait(): void
    {
        $page = $this->makePage(self::answers());
        $page->visualCheckpoint('hdr', null, null, true, 'auto', [], null, [], false, 0);

        $this->assertNull($this->waitIndex($page));
        $this->assertContains('SCREENSHOT', $page->log);
        $this->assertNull(TestsSuite::$visualResults[0]['images']);
    }

    public function test_images_warning_is_appended_to_the_stability_warning(): void
    {
        Expect::setWarning(VisualTestsSuite::UNSTABLE_WARNING);
        CommonPage::addVisualWarning('Images non chargées après 5 s (1 en attente : a.png), capture prise quand même.');
        CommonPage::addVisualWarning('Images non chargées après 5 s (1 en attente : a.png), capture prise quand même.');

        $this->assertSame(
            VisualTestsSuite::UNSTABLE_WARNING.' Images non chargées après 5 s (1 en attente : a.png), capture prise quand même.',
            Expect::$latestWarning
        );
    }

    public function test_report_and_warning_formatting(): void
    {
        $neutral = CommonPage::imagesReport([1280, 720], 5000);
        $this->assertFalse($neutral['timedOut']);
        $this->assertNull(CommonPage::imagesWarning($neutral), 'valeur inexploitable : rien à signaler');

        $failedOnly = CommonPage::imagesReport(json_encode(['timedOut' => false, 'failed' => 3, 'failedSources' => ['a.jpg']]), 5000);
        $this->assertNull(CommonPage::imagesWarning($failedOnly), 'une 404 ne fait ni attendre ni avertir');

        $many = CommonPage::imagesReport(json_encode(['timedOut' => true, 'pending' => 7, 'pendingSources' => ['a.png', 'b.png', 'c.png', 'd.png'], 'fonts' => false]), 2500);
        $this->assertSame(
            'Images non chargées après 2,5 s (7 en attente : a.png, b.png, c.png… ; polices en attente), capture prise quand même.',
            CommonPage::imagesWarning($many)
        );

        $scriptError = CommonPage::imagesReport(json_encode(['error' => 'boom']), 5000);
        $this->assertStringContainsString('boom', (string) CommonPage::imagesWarning($scriptError));
    }

    public function test_checkpoint_images_timeout_is_normalized(): void
    {
        $this->assertNull(VisualTestsSuite::normalize(['name' => 'a'])['imagesTimeout']);
        $this->assertSame(8000, VisualTestsSuite::normalize(['name' => 'a', 'imagesTimeout' => '8000'])['imagesTimeout']);
        $this->assertSame(0, VisualTestsSuite::normalize(['name' => 'a', 'imagesTimeout' => -1])['imagesTimeout']);
        $this->assertNull(VisualTestsSuite::normalize(['name' => 'a', 'imagesTimeout' => 'x'])['imagesTimeout']);
    }

    /** Lecture du viewport ratée (page occupée) : nouvel essai, et le tag reste exact. */
    public function test_viewport_read_is_retried_instead_of_tagging_0x0(): void
    {
        $calls = 0;
        $answers = self::answers();
        $page = $this->makePage(static function (string $js) use (&$calls, $answers) {
            if (self::isViewport($js) && ++$calls === 1) {
                return new \RuntimeException('Execution context was destroyed');
            }

            return $answers($js);
        });
        $page->visualCheckpoint('hdr', null, null, false);

        $this->assertSame('auto-v9-1280x720-fr', TestsSuite::$visualResults[0]['tag']);
    }

    /** Viewport illisible ou à 0 : taille configurée du navigateur, jamais `0x0`. */
    public function test_unreadable_or_zero_viewport_falls_back_to_the_configured_window_size(): void
    {
        [$width, $height] = TestsSuite::browserOptions()['windowSize'];

        $page = $this->makePage(self::answers(null, [0, 0]));
        $page->visualCheckpoint('hdr', null, null, false);
        $this->assertSame("auto-v9-{$width}x{$height}-fr", TestsSuite::$visualResults[0]['tag']);

        TestsSuite::$visualResults = [];
        $answers = self::answers();
        $page = $this->makePage(static fn (string $js) => self::isViewport($js) ? new \RuntimeException('timeout') : $answers($js));
        $page->visualCheckpoint('hdr', null, null, false);
        $this->assertSame("auto-v9-{$width}x{$height}-fr", TestsSuite::$visualResults[0]['tag']);
    }
}
