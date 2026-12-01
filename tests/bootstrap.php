<?php

require __DIR__ . '/../vendor/autoload.php';

// Des tests ouvrent un vrai Chrome (keepAlive) sans passer par la fin d'un run :
// il survivrait à PHPUnit, et garderait ouverte la sortie du processus (un
// `phpunit | tail` ne rendrait jamais la main).
register_shutdown_function(static function (): void {
    try {
        \PrestaFlow\Library\Support\LaunchedBrowsers::killOwnedByThisProcess();
    } catch (\Throwable) {
    }
});
