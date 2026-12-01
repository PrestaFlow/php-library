<?php

namespace PrestaFlow\Library\Support;

use PrestaFlow\Library\Tests\TestsSuite;

/**
 * Registre des Chrome locaux lancés par ce processus, pour pouvoir tous les arrêter.
 *
 * Chrome est lancé en keepAlive : il survit à PHP. Le fichier `.browser` ne garde
 * que le DERNIER socket, si bien qu'un Chrome remplacé (reconnexion trop lente),
 * un lancement raté (handshake CDP échoué après le démarrage du processus) ou un
 * run interrompu avant releaseBrowser() restaient orphelins.
 *
 * Chaque lancement reçoit donc un profil (`--user-data-dir`) créé ici et noté,
 * avec le PID du processus PHP, dans un registre rangé à côté du fichier
 * `.browser` (même scope). Le profil identifie le Chrome sans ambiguïté : on
 * retrouve son processus principal par sa ligne de commande, sans dépendre de
 * chrome-php ni d'une connexion CDP encore vivante.
 *
 * - killAll() : ferme tout ce que ce scope a lancé (fin de run, resetBrowser()).
 * - reapStale() : ferme ce qu'ont laissé les runs dont le processus PHP est mort
 *   (kill -9 : aucun code PHP ne s'exécute alors), appelé au début d'un run.
 *
 * Sans `ps`/posix (Windows) : le profil est quand même dédié et supprimé, mais
 * l'arrêt du processus repose sur la fermeture CDP faite par l'appelant.
 */
final class LaunchedBrowsers
{
    private const REGISTRY = '.browser-profiles';

    private const PROFILE_PREFIX = 'prestaflow-chrome-';

    private const SIG_TERM = 15;

    private const SIG_KILL = 9;

    public static function registryPath(): string
    {
        return TestsSuite::getFilePath(self::REGISTRY);
    }

    /**
     * Crée un profil vide pour le prochain Chrome et le note au registre.
     */
    public static function newProfileDir(): string
    {
        $dir = rtrim(sys_get_temp_dir(), '/') . '/' . self::PROFILE_PREFIX . bin2hex(random_bytes(8));
        @mkdir($dir, 0700, true);

        @file_put_contents(self::registryPath(), getmypid() . "\t" . $dir . "\n", FILE_APPEND | LOCK_EX);

        return $dir;
    }

    /** @return list<string> profils notés dans le registre du scope courant */
    public static function recorded(): array
    {
        return array_values(array_map(
            static fn (array $e) => $e['dir'],
            self::read(self::registryPath())
        ));
    }

    /**
     * Arrête le Chrome d'un profil, supprime le profil et l'enlève du registre.
     */
    public static function kill(string $dir): void
    {
        self::stop($dir);
        self::rewrite(self::registryPath(), static fn (array $e) => $e['dir'] !== $dir);
    }

    /**
     * Arrête tous les Chrome lancés sous le scope courant.
     *
     * @return int nombre de profils traités
     */
    public static function killAll(): int
    {
        $path = self::registryPath();
        $entries = self::read($path);
        foreach ($entries as $e) {
            self::stop($e['dir']);
        }
        @unlink($path);

        return count($entries);
    }

    /**
     * Arrête les Chrome des registres (tous scopes) dont le processus PHP
     * propriétaire n'existe plus.
     *
     * @return int nombre de profils traités
     */
    public static function reapStale(): int
    {
        if (!function_exists('posix_kill')) {
            return 0;
        }

        return self::sweep(static fn (int $owner) => !self::ownerAlive($owner));
    }

    /**
     * Arrête tous les Chrome lancés par ce processus, quel que soit le scope
     * sous lequel ils l'ont été (fin d'une suite PHPUnit, par exemple).
     *
     * @return int nombre de profils traités
     */
    public static function killOwnedByThisProcess(): int
    {
        $self = getmypid();

        return self::sweep(static fn (int $owner) => $owner === $self);
    }

    /**
     * @param callable(int): bool $shouldStop reçoit le PID propriétaire d'une entrée
     */
    private static function sweep(callable $shouldStop): int
    {
        $dir = dirname(self::registryPath());
        $files = glob($dir . '/*' . self::REGISTRY) ?: [];
        $shared = $dir . '/' . self::REGISTRY;
        if (is_file($shared) && !in_array($shared, $files, true)) {
            $files[] = $shared;
        }

        $reaped = 0;
        foreach ($files as $file) {
            self::rewrite($file, static function (array $e) use (&$reaped, $shouldStop): bool {
                if (!$shouldStop($e['pid'])) {
                    return true;
                }
                self::stop($e['dir']);
                $reaped++;

                return false;
            });
        }

        return $reaped;
    }

    private static function ownerAlive(int $pid): bool
    {
        if ($pid <= 1) {
            return false;
        }
        if ($pid === getmypid()) {
            return true;
        }

        // EPERM : le processus existe mais appartient à un autre utilisateur.
        return @posix_kill($pid, 0) || posix_get_last_error() === 1;
    }

    private static function stop(string $dir): void
    {
        if (!str_contains($dir, self::PROFILE_PREFIX) && !str_contains($dir, 'prestaflow')) {
            return;
        }

        $pids = self::pidsFor($dir);
        if ($pids !== [] && function_exists('posix_kill')) {
            foreach ($pids as $pid) {
                @posix_kill($pid, self::SIG_TERM);
            }
            $pids = self::waitGone($pids, 2.0);
            foreach ($pids as $pid) {
                @posix_kill($pid, self::SIG_KILL);
            }
            self::waitGone($pids, 3.0);
        }

        self::removeDir($dir);
    }

    /**
     * PID des processus dont la ligne de commande porte exactement ce profil
     * (le processus principal comme ses helpers, qui reçoivent le même argument).
     *
     * @return list<int>
     */
    private static function pidsFor(string $dir): array
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return [];
        }

        $out = @shell_exec('ps -axww -o pid= -o args= 2>/dev/null');
        if (!is_string($out) || $out === '') {
            return [];
        }

        $needle = '--user-data-dir=' . $dir;
        $self = getmypid();
        $pids = [];
        foreach (explode("\n", $out) as $line) {
            if (!preg_match('/^\s*(\d+)\s+(.*)$/', $line, $m)) {
                continue;
            }
            $pid = (int) $m[1];
            if ($pid <= 1 || $pid === $self) {
                continue;
            }
            // Correspondance exacte de l'argument : suivi d'un espace ou de la fin.
            if (preg_match('/(^|\s)' . preg_quote($needle, '/') . '(\s|$)/', $m[2])) {
                $pids[] = $pid;
            }
        }

        return $pids;
    }

    /**
     * @param list<int> $pids
     *
     * @return list<int> ceux encore vivants après l'attente
     */
    private static function waitGone(array $pids, float $seconds): array
    {
        $deadline = microtime(true) + $seconds;
        do {
            // Un Chrome lancé par ce processus en est l'enfant : une fois arrêté il
            // reste zombie (et répond encore à posix_kill 0) tant qu'on ne l'a pas attendu.
            if (function_exists('pcntl_waitpid')) {
                foreach ($pids as $p) {
                    @pcntl_waitpid($p, $status, WNOHANG);
                }
            }
            $pids = array_values(array_filter($pids, static fn (int $p) => @posix_kill($p, 0)));
            if ($pids === []) {
                return [];
            }
            usleep(100000);
        } while (microtime(true) < $deadline);

        return $pids;
    }

    private static function removeDir(string $dir): void
    {
        if (!is_dir($dir) || is_link($dir)) {
            return;
        }

        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }

    /** @return list<array{pid:int, dir:string}> */
    private static function read(string $path): array
    {
        if (!is_file($path)) {
            return [];
        }

        $entries = [];
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $parts = explode("\t", $line, 2);
            if (count($parts) === 2 && $parts[1] !== '') {
                $entries[] = ['pid' => (int) $parts[0], 'dir' => $parts[1]];
            }
        }

        return $entries;
    }

    /**
     * @param callable(array{pid:int, dir:string}): bool $keep
     */
    private static function rewrite(string $path, callable $keep): void
    {
        $kept = array_filter(self::read($path), $keep);
        if ($kept === []) {
            @unlink($path);

            return;
        }

        @file_put_contents(
            $path,
            implode('', array_map(static fn (array $e) => $e['pid'] . "\t" . $e['dir'] . "\n", $kept)),
            LOCK_EX
        );
    }
}
