<?php

namespace PrestaFlow\Tests\Unit\Tests;

use PHPUnit\Framework\TestCase;
use PrestaFlow\Library\Tests\TestsSuite;

/**
 * .env.local and .env are both read: .env.local wins on a key both define,
 * .env still provides the others. Dotenv's default short-circuit read only
 * the first file found, so a .env.local hid the whole .env.
 */
final class DotenvFilesTest extends TestCase
{
    private string $dir;

    /** @var list<string> */
    private array $keys = ['PF_DOTENV_TEST_SHARED', 'PF_DOTENV_TEST_LOCAL_ONLY', 'PF_DOTENV_TEST_ENV_ONLY'];

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/pf-dotenv-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
        $this->forget();
    }

    protected function tearDown(): void
    {
        foreach (['.env', '.env.local'] as $file) {
            @unlink($this->dir.'/'.$file);
        }
        @rmdir($this->dir);
        $this->forget();
    }

    private function forget(): void
    {
        foreach ($this->keys as $key) {
            unset($_ENV[$key], $_SERVER[$key]);
            putenv($key);
        }
    }

    public function testBothFilesAreReadAndEnvLocalWins(): void
    {
        file_put_contents($this->dir.'/.env.local', "PF_DOTENV_TEST_SHARED=local\nPF_DOTENV_TEST_LOCAL_ONLY=yes\n");
        file_put_contents($this->dir.'/.env', "PF_DOTENV_TEST_SHARED=env\nPF_DOTENV_TEST_ENV_ONLY=yes\n");

        TestsSuite::loadDotenvFiles($this->dir);

        $this->assertSame('local', $_ENV['PF_DOTENV_TEST_SHARED']);
        $this->assertSame('yes', $_ENV['PF_DOTENV_TEST_LOCAL_ONLY']);
        $this->assertSame('yes', $_ENV['PF_DOTENV_TEST_ENV_ONLY'] ?? null, '.env must still be read when .env.local exists');
    }

    public function testAnExportedVariableWinsOverTheFiles(): void
    {
        $_ENV['PF_DOTENV_TEST_SHARED'] = 'shell';
        $_SERVER['PF_DOTENV_TEST_SHARED'] = 'shell';
        file_put_contents($this->dir.'/.env', "PF_DOTENV_TEST_SHARED=env\n");

        TestsSuite::loadDotenvFiles($this->dir);

        $this->assertSame('shell', $_ENV['PF_DOTENV_TEST_SHARED']);
    }

    public function testAMissingDirectoryOrFileIsNotAnError(): void
    {
        TestsSuite::loadDotenvFiles($this->dir.'/missing');
        TestsSuite::loadDotenvFiles($this->dir);

        $this->assertArrayNotHasKey('PF_DOTENV_TEST_SHARED', $_ENV);
    }
}
