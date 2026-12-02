<?php

namespace PrestaFlow\Tests\Browser\BrokenImagesFixtures {

    use PrestaFlow\Library\Pages\CommonPage;

    /** Page de la lib branchée sur un onglet Chrome réel. */
    class Page extends CommonPage
    {
        public static $chromePage = null;

        public function getPage()
        {
            return self::$chromePage;
        }

        public function blocker(): ?string
        {
            return $this->visualReloadBlocker();
        }
    }
}

namespace PrestaFlow\Tests\Browser {

    use HeadlessChromium\BrowserFactory;
    use PHPUnit\Framework\TestCase;
    use PrestaFlow\Library\Expects\Expect;
    use PrestaFlow\Library\Pages\CommonPage;
    use PrestaFlow\Library\Tests\TestsSuite;
    use PrestaFlow\Library\Visual\PageScripts;
    use PrestaFlow\Tests\Browser\BrokenImagesFixtures\Page;

    /**
     * Images cassées avant une capture visuelle, dans un vrai Chrome contre un
     * serveur PHP local : détection (PageScripts::BROKEN_IMAGES), relance unique
     * de la page (image qui échoue une fois puis répond, image toujours en
     * erreur), et pas de relance d'une page issue d'un formulaire POST.
     */
    final class BrokenImagesReloadBrowserTest extends TestCase
    {
        private static $server = null;
        private static ?string $root = null;
        private static int $port = 0;
        private static $browser = null;
        private string $cwd;
        private string $tmpDir;

        public static function setUpBeforeClass(): void
        {
            self::$root = sys_get_temp_dir().'/pf-broken-images-'.getmypid();
            @mkdir(self::$root.'/hits', 0777, true);
            file_put_contents(self::$root.'/index.php', <<<'PHP'
                <?php
                $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
                parse_str((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY), $q);
                $key = preg_replace('/[^a-z0-9]/', '', (string) ($q['k'] ?? 'x'));
                // compteur de requêtes par chemin et clé
                $counter = __DIR__.'/hits/'.trim(str_replace('/', '_', $path), '_').'-'.$key;
                $hits = (int) @file_get_contents($counter) + 1;
                file_put_contents($counter, (string) $hits);
                $png = function () {
                    $img = imagecreatetruecolor(120, 56);
                    imagefill($img, 0, 0, imagecolorallocate($img, 30, 120, 200));
                    header('Content-Type: image/png');
                    header('Cache-Control: no-store');
                    imagepng($img);
                };
                if ($path === '/flaky.png') {
                    if ($hits === 1) {
                        http_response_code(503);
                        return;
                    }
                    $png();
                    return;
                }
                if ($path === '/always.png' || $path === '/hidden.png' || $path === '/lazy.png') {
                    http_response_code(503);
                    return;
                }
                if ($path === '/ok.png') {
                    $png();
                    return;
                }
                if ($path === '/icon.svg') {
                    header('Content-Type: image/svg+xml');
                    echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="10" height="10" fill="red"/></svg>';
                    return;
                }
                header('Content-Type: text/html; charset=utf-8');
                header('Cache-Control: no-store');
                echo '<!doctype html><meta charset="utf-8"><style>body{margin:0}img{display:block}</style><body>';
                if ($path === '/flaky') {
                    echo '<header><img id="logo" alt="Logo de la boutique" src="/flaky.png?k='.$key.'"><img alt="ok" src="/ok.png"></header>';
                } elseif ($path === '/always') {
                    echo '<header><img id="logo" alt="Logo de la boutique" src="/always.png?k='.$key.'"><img alt="ok" src="/ok.png"></header>';
                } elseif ($path === '/mixed') {
                    echo '<img id="visible" alt="cassée" src="/always.png?k=mixed">'
                        .'<img alt="ok" src="/ok.png">'
                        .'<img alt="sans source" src="">'
                        .'<img alt="sans attribut">'
                        .'<img alt="masquée" style="display:none" src="/hidden.png">'
                        .'<img alt="svg" src="/icon.svg" style="width:20px">'
                        .'<div style="height:3000px"></div>'
                        .'<img alt="lazy" loading="lazy" src="/lazy.png">';
                } elseif ($path === '/form') {
                    echo '<form method="post" action="/posted?k='.$key.'"><input name="a" value="1"><button>Envoyer</button></form>';
                } elseif ($path === '/posted') {
                    echo '<p>Message envoyé</p><img alt="cassée" src="/always.png?k='.$key.'">';
                }
                PHP);
            self::$port = random_int(20000, 40000);
            self::$server = proc_open([PHP_BINARY, '-S', '127.0.0.1:'.self::$port, self::$root.'/index.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
            usleep(300000);
        }

        public static function tearDownAfterClass(): void
        {
            try {
                self::$browser?->close();
            } catch (\Throwable) {
            }
            if (self::$server !== null) {
                proc_terminate(self::$server);
            }
            array_map('unlink', glob(self::$root.'/hits/*') ?: []);
            @rmdir(self::$root.'/hits');
            @unlink(self::$root.'/index.php');
            @rmdir(self::$root);
        }

        protected function setUp(): void
        {
            $this->cwd = getcwd();
            $this->tmpDir = sys_get_temp_dir().'/pfvis_broken_browser_'.getmypid().'_'.uniqid();
            @mkdir($this->tmpDir, 0777, true);
            chdir($this->tmpDir);
            TestsSuite::$visualResults = [];
            Expect::setWarning('');
        }

        protected function tearDown(): void
        {
            chdir($this->cwd);
            TestsSuite::$visualResults = [];
            Expect::setWarning('');
        }

        private function url(string $path): string
        {
            return 'http://127.0.0.1:'.self::$port.$path;
        }

        private static function hits(string $file): int
        {
            return (int) @file_get_contents(self::$root.'/hits/'.$file);
        }

        private function open(string $path): Page
        {
            if (self::$browser === null) {
                try {
                    self::$browser = (new BrowserFactory())->createBrowser(['headless' => true, 'windowSize' => [1280, 800], 'noSandbox' => true]);
                } catch (\Throwable $e) {
                    if (getenv('CI') === false || getenv('CI') === '') {
                        $this->markTestSkipped('Chrome indisponible : '.$e->getMessage());
                    }
                    $this->fail('Chrome indisponible en CI : '.$e->getMessage());
                }
            }
            $chrome = self::$browser->createPage();
            $chrome->navigate($this->url($path))->waitForNavigation(\HeadlessChromium\Page::DOM_CONTENT_LOADED);
            Page::$chromePage = $chrome;

            $page = new Page('en', '8.1.0', []);
            $page->setMajorVersion('9');
            $page->setLocale('fr');

            return $page;
        }

        public function test_detection_keeps_only_visible_failed_images_of_the_zone(): void
        {
            $page = $this->open('/mixed');
            $page->waitForVisualImages('viewport', null, 3000);

            $this->assertSame([$this->url('/always.png?k=mixed')], $page->brokenVisualImages('viewport', null));

            $script = sprintf('(%s)(%s, %s, %d)', PageScripts::BROKEN_IMAGES, json_encode('viewport'), 'null', 0);
            $this->assertSame('[]', Page::$chromePage->evaluate($script)->getReturnValue(5000), 'borne MAX respectée');
        }

        public function test_image_failing_once_is_reloaded_and_captured_intact(): void
        {
            $key = 'f'.bin2hex(random_bytes(4));
            $page = $this->open('/flaky?k='.$key);

            $page->visualCheckpoint('hdr', 'header', null, true);

            $this->assertSame(2, self::hits('flaky-'.$key), 'page rechargée une fois');
            $this->assertSame(2, self::hits('flaky.png-'.$key));
            $this->assertSame(120, Page::$chromePage->evaluate('document.getElementById("logo").naturalWidth')->getReturnValue());

            $result = TestsSuite::$visualResults[0];
            $this->assertSame('baseline', $result['status']);
            $this->assertSame([], $result['broken_images']);
            $this->assertTrue($result['broken_images_reload']['reloaded']);
            $this->assertNull($result['broken_images_reload']['error']);
            $this->assertSame([$this->url('/flaky.png?k='.$key)], $result['broken_images_reload']['first']);
            $this->assertSame('', Expect::$latestWarning);
            [$width, $height] = getimagesize($result['actual']);
            $this->assertGreaterThanOrEqual(56, $height, 'logo à sa taille dans la capture');
        }

        public function test_image_always_failing_is_reported_after_a_single_reload(): void
        {
            $key = 'a'.bin2hex(random_bytes(4));
            $page = $this->open('/always?k='.$key);

            $page->visualCheckpoint('hdr', null, null, false);

            $this->assertSame(2, self::hits('always-'.$key), 'une seule relance');
            $result = TestsSuite::$visualResults[0];
            $this->assertSame('baseline', $result['status']);
            $this->assertSame([$this->url('/always.png?k='.$key)], $result['broken_images']);
            $this->assertTrue($result['broken_images_reload']['reloaded']);
            $this->assertStringStartsWith(CommonPage::IMAGES_WARNING_PREFIX.' : 1 en erreur après rechargement (always.png)', Expect::$latestWarning);
        }

        public function test_page_reached_by_a_post_form_is_not_reloaded(): void
        {
            $key = 'p'.bin2hex(random_bytes(4));
            $page = $this->open('/form?k='.$key);
            $this->assertNull($page->blocker(), 'page atteinte par son adresse : rechargeable');

            $chrome = Page::$chromePage;
            $chrome->evaluate('document.forms[0].submit()');
            $chrome->waitForReload(\HeadlessChromium\Page::DOM_CONTENT_LOADED, 10000);
            $this->assertSame(CommonPage::RELOAD_BLOCKED_FORM, $page->blocker());

            $page->visualCheckpoint('posted', null, null, false);

            $this->assertSame(1, self::hits('posted-'.$key), 'le POST n\'est pas rejoué');
            $result = TestsSuite::$visualResults[0];
            $this->assertSame([$this->url('/always.png?k='.$key)], $result['broken_images']);
            $this->assertFalse($result['broken_images_reload']['reloaded']);
            $this->assertSame(CommonPage::RELOAD_BLOCKED_FORM, $result['broken_images_reload']['skipped']);
        }
    }
}
