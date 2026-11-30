<?php

namespace PrestaFlow\Tests\Browser;

use HeadlessChromium\BrowserFactory;
use PHPUnit\Framework\TestCase;
use PrestaFlow\Library\Visual\PageScripts;

/**
 * Script d'attente des images (PageScripts::WAIT_FOR_IMAGES) dans un vrai
 * Chrome, contre un serveur PHP local : images lentes, 404, lazy, data-src,
 * fond CSS.
 */
final class WaitForImagesBrowserTest extends TestCase
{
    private static $server = null;
    private static ?string $root = null;
    private static int $port = 0;
    private static $browser = null;

    public static function setUpBeforeClass(): void
    {
        self::$root = sys_get_temp_dir().'/pf-wait-images-'.getmypid();
        @mkdir(self::$root);
        file_put_contents(self::$root.'/index.php', <<<'PHP'
            <?php
            $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
            parse_str((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY), $q);
            if (str_ends_with($path, '.png')) {
                if ($path === '/missing.png') {
                    http_response_code(404);
                    return;
                }
                usleep(((int) ($q['delay'] ?? 0)) * 1000);
                $img = imagecreatetruecolor(120, 56);
                imagefill($img, 0, 0, imagecolorallocate($img, 200, 30, 30));
                header('Content-Type: image/png');
                header('Cache-Control: no-store');
                imagepng($img);
                return;
            }
            header('Content-Type: text/html; charset=utf-8');
            $page = $path === '/' ? 'logo' : trim($path, '/');
            echo '<!doctype html><meta charset="utf-8"><style>body{margin:0}</style><body>';
            if ($page === 'logo') {
                echo '<header><img id="logo" alt="La Cité des Nuages" src="/logo.png?delay=1200"></header>';
            } elseif ($page === 'broken') {
                echo '<img id="broken" alt="manquante" src="/missing.png"><img alt="ok" src="/ok.png">';
            } elseif ($page === 'slow') {
                echo '<img id="slow" alt="lente" src="/slow.png?delay=4000">';
            } elseif ($page === 'lazy') {
                echo '<div style="height:3000px">haut</div>'
                    .'<img id="native" loading="lazy" alt="lazy" src="/native.png?delay=200">'
                    .'<div style="height:3000px"></div>'
                    .'<img id="datasrc" class="lazy" alt="data-src" data-src="/datasrc.png?delay=200">'
                    .'<div id="bg" style="height:60px;background:url(/bg.png?delay=300)"></div>'
                    .'<script>new IntersectionObserver(function(es, o){es.forEach(function(e){if(e.isIntersecting){e.target.src=e.target.dataset.src;o.unobserve(e.target);}});})'
                    .'.observe(document.getElementById("datasrc"));</script>';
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
        @unlink(self::$root.'/index.php');
        @rmdir(self::$root);
    }

    private function page(string $path)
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
        $page = self::$browser->createPage();
        // DOMContentLoaded, comme goToUrl() : les images sont encore en route
        $page->navigate('http://127.0.0.1:'.self::$port.$path)->waitForNavigation(\HeadlessChromium\Page::DOM_CONTENT_LOADED);

        return $page;
    }

    /** @return array<string, mixed> */
    private function wait($page, int $timeoutMs, string $zone = 'viewport', ?string $selector = null): array
    {
        $json = $page->evaluate(sprintf('(%s)(%d, %s, %s)', PageScripts::WAIT_FOR_IMAGES, $timeoutMs, json_encode($zone), json_encode($selector)))
            ->getReturnValue($timeoutMs + 5000);
        $this->assertIsString($json);

        return json_decode($json, true);
    }

    public function test_slow_logo_is_awaited_before_the_capture(): void
    {
        $page = $this->page('/');
        $this->assertSame(0, $page->evaluate('document.getElementById("logo").naturalWidth')->getReturnValue(), 'logo encore en chargement');

        $report = $this->wait($page, 5000);

        $this->assertFalse($report['timedOut'], json_encode($report));
        $this->assertSame(0, $report['pending']);
        $this->assertSame(120, $page->evaluate('document.getElementById("logo").naturalWidth')->getReturnValue());
        $this->assertGreaterThan(56 - 1, $page->evaluate('document.querySelector("header").offsetHeight')->getReturnValue(), 'en-tête à sa hauteur, plus le texte alternatif');
    }

    public function test_broken_image_does_not_wait_for_the_timeout(): void
    {
        $page = $this->page('/broken');
        usleep(300000);

        $report = $this->wait($page, 5000);

        $this->assertFalse($report['timedOut'], json_encode($report));
        $this->assertSame(1, $report['failed']);
        $this->assertSame(['missing.png'], $report['failedSources']);
        $this->assertLessThan(2000, $report['waitedMs'], 'une 404 ne bloque pas jusqu\'au délai');
    }

    public function test_timeout_resolves_with_the_pending_images(): void
    {
        $page = $this->page('/slow');
        $started = microtime(true);

        $report = $this->wait($page, 800);

        $this->assertTrue($report['timedOut'], json_encode($report));
        $this->assertSame(1, $report['pending']);
        $this->assertSame(['slow.png'], $report['pendingSources']);
        $this->assertLessThan(2.5, microtime(true) - $started, 'résolu à l\'échéance, sans exception');
    }

    public function test_full_page_loads_lazy_data_src_and_css_backgrounds_then_restores_scroll(): void
    {
        $page = $this->page('/lazy');

        $report = $this->wait($page, 5000, 'full');

        $this->assertFalse($report['timedOut'], json_encode($report));
        $this->assertTrue($report['scrolled']);
        $this->assertSame(1, $report['backgrounds']);
        $state = $page->evaluate('[document.getElementById("native").naturalWidth, document.getElementById("datasrc").naturalWidth, window.scrollY]')->getReturnValue();
        $this->assertSame([120, 120, 0], $state, json_encode($report).json_encode($page->evaluate('[document.visibilityState, document.getElementById("datasrc").getAttribute("src")]')->getReturnValue()));
    }

    public function test_viewport_zone_ignores_images_below_the_fold(): void
    {
        $page = $this->page('/lazy');

        $report = $this->wait($page, 3000);

        $this->assertFalse($report['timedOut'], json_encode($report));
        $this->assertFalse($report['scrolled']);
        $this->assertSame(0, $report['images']);
    }
}
