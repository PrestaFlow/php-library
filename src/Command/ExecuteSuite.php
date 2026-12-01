<?php

namespace PrestaFlow\Library\Command;

use Error;
use Throwable;
use PrestaFlow\Library\Utils\Env;
use PrestaFlow\Library\Utils\Output;
use PrestaFlow\Library\Utils\OutputStates;
use PrestaFlow\Library\Reports\JUnitReport;
use PrestaFlow\Library\Reports\TestRunSummary;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\ProgressIndicator;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'run',
    description: 'Execute test suite',
    hidden: false,
    aliases: ['run-test']
)]
class ExecuteSuite extends Command implements OutputStates
{
    protected $io;
    protected $output;
    protected $sections = [
        'title' => null,
        'progressIndicator' => null,
        'progressBar' => null,
    ];
    protected $json = [];

    protected $debugModeDetected = null;

    protected $draftMode = null;
    protected $groups = ['all'];
    protected $debugMode = false;

    protected $file = 'prestaflow/results.json';

    protected array $aggregatedSuites = [];

    /** Run en JSON avec --file : results.json doit être écrit, même si le processus meurt. */
    protected bool $writesResultsFile = false;

    protected bool $resultsFileWritten = false;

    /** Classe de la suite en cours d'exécution, null entre deux suites. */
    protected ?string $runningSuite = null;

    use Output;

    protected function configure(): void
    {
        $this
            ->addOption('output', 'o', InputOption::VALUE_OPTIONAL, 'Output format (full, compact, json)', self::OUTPUT_FULL)
            ->addOption('stats', 's', InputOption::VALUE_NONE, 'Show stats')
            ->addOption('file', 'f', InputOption::VALUE_NONE, 'Output to file')
            ->addOption('junit', null, InputOption::VALUE_OPTIONAL, 'Write a JUnit XML report (default path: prestaflow/junit.xml)', false)
            ->addOption('visual-report', null, InputOption::VALUE_OPTIONAL, 'Écrit un rapport de régression visuelle (HTML)', false)
            ->addOption('visual-report-tz', null, InputOption::VALUE_REQUIRED, 'Fuseau horaire du stamp du rapport visuel (ex. Europe/Brussels). Défaut : env PRESTAFLOW_TZ ou UTC.')
            ->addOption('draft', 'd', InputOption::VALUE_NEGATABLE, 'Draft mode')
            ->addOption('suites', null, InputOption::VALUE_REQUIRED, 'Comma-separated sub-folders of the suites path to run (e.g. BackOffice,FrontOffice/Checkout). Overrides env PRESTAFLOW_SUITES.')
            ->addArgument('folder', InputArgument::OPTIONAL, 'The folder name', 'tests')
            ->addOption(
                'group',
                'g',
                InputOption::VALUE_OPTIONAL | InputOption::VALUE_IS_ARRAY,
                'Execute tests on specific group ?',
                ['all']
            )
        ;
    }

    protected function defineOutputMode(InputInterface $input)
    {
        $optionValue = strtolower($input->getOption('output'));
        if (false === $optionValue) {
            // in this case, the option was not passed when running the command
            $this->outputMode = self::OUTPUT_FULL;
        } elseif (null === $optionValue) {
            // in this case, the option was passed when running the command
            // but no value was given to it
            $this->outputMode = self::OUTPUT_FULL;
        } else {
            // in this case, the option was passed when running the command and
            // some specific value was given to it
            $this->outputMode = self::OUTPUT_FULL;
            if (self::OUTPUT_COMPACT === $optionValue) {
                $this->outputMode = self::OUTPUT_COMPACT;
            } elseif (self::OUTPUT_JSON === $optionValue) {
                $this->outputMode = self::OUTPUT_JSON;
            }
        }
    }

    protected function isDebugMode(): bool
    {
        return $this->debugMode;
    }

    public function initSections($output)
    {
        if (self::OUTPUT_JSON !== $this->getOutputMode()) {
            $this->sections['title'] = $output->section();
            $this->sections['title']->setMaxHeight(2);

            $this->outputTitle();
        }

        $this->sections['progressBar'] = $output->section();
        $this->sections['progressBar']->setMaxHeight(1);

        $this->sections['progressIndicator'] = new ProgressIndicator($this->sections['progressBar'], 'verbose', 100, ['⠏', '⠛', '⠹', '⢸', '⣰', '⣤', '⣆', '⡇']);
        $this->sections['progressIndicator']->start('Processing...');
    }

    protected function outputTitle()
    {
        $this->sections['title']->write('');
        $this->sections['title']->write(sprintf('<fg=bright-cyan>%s</>' . PHP_EOL, '𝗣𝗿𝗲𝘀𝘁𝗮𝗙𝗹𝗼𝘄 | v' . \PrestaFlow\Library\Traits\AppVersion::APP_VERSION));
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->beginRun();
        // Avant writeResultsOnShutdown(), qui termine par exit() : les fonctions
        // d'arrêt enregistrées après elle ne s'exécuteraient pas.
        register_shutdown_function([$this, 'releaseBrowser']);
        $this->closeBrowserOnSignals();
        $this->handleDir(dirname($this->file));
        $this->cli = true;
        $this->output = $output;

        $this->defineOutputMode($input);

        $this->initSections($output);

        $start_time = hrtime(true);

        $this->draftMode = $input->getOption('draft') ?? null;

        $this->groups = $input->getOption('group') ?? ['all'];

        $summary = new TestRunSummary();
        $report = new JUnitReport();

        $this->writesResultsFile = (bool) $input->getOption('file') && self::OUTPUT_JSON === $this->getOutputMode();
        if ($this->writesResultsFile) {
            // Une suite qui appelle exit ou provoque une erreur fatale tue le
            // processus avant la fin de la boucle : on écrit quand même les
            // résultats obtenus, avec la suite interrompue marquée en échec.
            register_shutdown_function([$this, 'writeResultsOnShutdown']);
        }

        $junitOption = $input->getOption('junit');
        $junitPath = ($junitOption === false) ? null : ($junitOption ?: 'prestaflow/junit.xml');

        try {
            // --suites wins over PRESTAFLOW_SUITES (set by the GitHub Action).
            $suitesFilter = $this->parseSuitesFilter(
                $input->getOption('suites') ?? Env::get('PRESTAFLOW_SUITES')
            );
            $testSuites = $this->resolveSuitePaths((string) $input->getArgument('folder'), $suitesFilter);
        } catch (Error $e) {
            $this->sections['progressIndicator']->finish('Finished');
            $this->sections['progressBar']->clear();
            throw $e;
        }

        if (!count($testSuites)) {
            $this->sections['progressIndicator']->finish('Finished');
            $this->sections['progressBar']->clear();

            $this->failOnEmptyFilteredRun($suitesFilter, (string) $input->getArgument('folder'));
            $this->success('Tests folder is empty', newLine: true);
            return Command::SUCCESS;
        };

        $nbSuites = 0;
        foreach ($testSuites as $suitePath) {
            $this->sections['progressIndicator']->advance();

            if (!str_ends_with($suitePath, '.php')) {
                continue;
            }

            $namespace = $this->namespaceOf((string) file_get_contents($suitePath));

            $pathSplits = explode('/', $suitePath);

            $className = $namespace . '\\' . str_replace('.php', '', $pathSplits[count($pathSplits) - 1]);

            $continue = true;
            try {
                $suite = new $className();
            } catch (Error $e) {
                $continue = false;
            }

            if (!$continue) {
                continue;
            }

            try {
                if ($this->isExecutable($suite)) {
                    $nbSuites++;
                    // Suite en cours : si le processus meurt (exit, erreur fatale),
                    // l'arrêt écrit quand même les résultats déjà obtenus.
                    $this->runningSuite = $className;
                    // Create a new section
                    $sectionId = ($this->cli ? 'cli-' : '') . sha1(str_replace('\\', '-', $className));
                    if (!array_key_exists($sectionId, $this->outputSections)) {
                        if (self::OUTPUT_JSON !== $this->getOutputMode()) {
                            $this->outputSections[$sectionId] = $this->output->section();
                        } else {
                            $this->outputSections[$sectionId] = [];
                        }
                    }
                    // -End

                    $this->outputNewLine(section: $sectionId);

                    $this->debugMode = $suite->isDebugMode();

                    if ($this->isDebugMode()) {
                        $this->debug('Locale: ' . $suite->getLocale(), section: $sectionId);
                    }

                    $this->outputSections[$sectionId] = $suite->run(
                        cli: true,
                        output: $this->output,
                        mode: $this->outputMode,
                        section: $sectionId,
                        sectionOutput: $this->outputSections[$sectionId]
                    );

                    foreach ($suite->warnings as $warning) {
                        if (!empty($warning)) {
                            match ($warning) {
                                'debug-mode' => $this->debugModeDetected = true,
                                default => $this->warning($warning, newLine: true, section: $sectionId)
                            };
                        }
                    }

                    $summary->add($suite->getStats());
                    $report->addSuite($suite->results(false));

                    if (self::OUTPUT_JSON === $this->getOutputMode()) {
                        if ($input->getOption('file')) {
                            $this->aggregatedSuites[] = $suite->results(false);
                        } else {
                            $this->output->writeLn(json_encode($suite->results(false), JSON_PRETTY_PRINT));
                        }
                    }
                }
            } catch (Throwable $e) {
                // Une suite qui plante (init(), classe absente, exception hors
                // test) échoue seule : les autres suites tournent et leurs
                // résultats sont écrits.
                if ($this->runningSuite === null) {
                    // Plantée avant d'être comptée (isExecutable()) : elle compte,
                    // sinon un run fait seulement de suites plantées passerait pour vide.
                    $nbSuites++;
                }
                $errored = $this->erroredSuiteResult($className, $e);
                $summary->add($errored['stats']);
                $report->addSuite($errored);
                if (self::OUTPUT_JSON === $this->getOutputMode()) {
                    if ($input->getOption('file')) {
                        $this->aggregatedSuites[] = $errored;
                    } else {
                        $this->output->writeLn(json_encode($errored, JSON_PRETTY_PRINT));
                    }
                }
                $this->reportSuiteError($className, $e);
            } finally {
                $this->runningSuite = null;
            }
        }

        $this->sections['progressIndicator']->finish('Finished');
        $this->sections['progressBar']->clear();

        if ($this->writesResultsFile) {
            $this->writeResultsFile();
            $this->success('Results saved to ' . $this->file, newLine: true, force: true);
        }

        if (!$nbSuites) {
            $this->failOnEmptyFilteredRun($suitesFilter, (string) $input->getArgument('folder'));
            $this->success('Tests folder is empty', newLine: true);
            return Command::SUCCESS;
        };

        $end_time = hrtime(true);
        $time = round(($end_time - $start_time) / 1e+6);

        if ($this->debugModeDetected) {
            $this->cli(baseLine: '', bold: true, titleColor: 'yellow', title: 'WARNING', secondaryColor: 'white', message: 'debug-mode', newLine: true, section: 'warnings');
        }

        $message = sprintf('%ss', $this->formatSeconds($time));
        $this->cli(baseLine: '', bold: false, titleColor: 'gray', title: 'Duration:', secondaryColor: 'white', message: $message, newLine: true, section: 'duration');

        if ($junitPath !== null) {
            $this->filePutContents($junitPath, $report->render());
            $this->success('JUnit report saved to ' . $junitPath, newLine: true, force: true);
        }

        $visualOption = $input->getOption('visual-report');
        $visualPath = ($visualOption === false) ? null : ($visualOption ?: 'reports/visual/index.html');
        if ($visualPath !== null) {
            // Fuseau du stamp : option CLI > env PRESTAFLOW_TZ > UTC. Fallback UTC
            // si l'identifiant est invalide (ne casse jamais la génération du rapport).
            $tzName = $input->getOption('visual-report-tz')
                ?: Env::get('PRESTAFLOW_TZ', 'UTC');
            try {
                $tz = new \DateTimeZone($tzName);
            } catch (\Exception $e) {
                $tz = new \DateTimeZone('UTC');
            }

            $visualReport = new \PrestaFlow\Library\Reports\VisualReport();
            // Stamp partagé HTML/JSON (une seule lecture de l'horloge).
            $generatedAt = new \DateTimeImmutable('now', $tz);
            $this->filePutContents($visualPath, $visualReport->renderHtml(\PrestaFlow\Library\Tests\TestsSuite::$visualResults, $generatedAt));
            $this->filePutContents(dirname($visualPath) . '/visual-results.json', $visualReport->renderJson(\PrestaFlow\Library\Tests\TestsSuite::$visualResults, $generatedAt));
            $this->success('Rapport visuel écrit dans ' . $visualPath, newLine: true, force: true);
        }

        $this->releaseBrowser();

        return $summary->hasFailures() ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * Namespace déclaré dans le source d'un fichier PHP, '' s'il n'en a pas
     * (index.php de protection, script sans namespace) : jamais d'avertissement.
     */
    public function namespaceOf(string $source): string
    {
        if (preg_match('/^\s*namespace\s+([^;\s{]+)\s*[;{]/m', $source, $matches) !== 1) {
            return '';
        }

        return $matches[1];
    }

    /**
     * Résultat d'une suite qui n'a pas pu tourner : même forme que
     * TestsSuite::results(false), un test en échec qui porte le message.
     */
    public function erroredSuiteResult(string $className, Throwable|string $error): array
    {
        $message = $error instanceof Throwable
            ? sprintf('%s: %s', get_class($error), $error->getMessage())
            : $error;

        return [
            'suite' => $className,
            'title' => $className,
            'stats' => [
                'passes' => 0,
                'failures' => 1,
                'skips' => 0,
                'skippeds' => 0,
                'todos' => 0,
                'assertions' => 0,
                'time' => 0,
            ],
            'tests' => [[
                'title' => 'Suite could not run',
                'state' => 'fail',
                'time' => 0,
                'expect' => ['fail' => [$message]],
            ]],
            'warnings' => [],
            'screens' => [],
        ];
    }

    protected function reportSuiteError(string $className, Throwable $error): void
    {
        $message = sprintf('%s could not run: %s: %s', $className, get_class($error), $error->getMessage());

        if (self::OUTPUT_JSON === $this->getOutputMode()) {
            // La sortie standard porte le JSON : l'erreur va sur la sortie d'erreur.
            if ($this->output instanceof \Symfony\Component\Console\Output\ConsoleOutputInterface) {
                $this->output->getErrorOutput()->writeln('ERROR ' . $message);
            }

            return;
        }

        $this->cli(baseLine: '', bold: true, titleColor: 'red', title: 'ERROR', secondaryColor: 'white', message: $message, newLine: true, section: 'errors');
    }

    protected function writeResultsFile(): void
    {
        $this->filePutContents(
            $this->file,
            json_encode(['suites' => $this->aggregatedSuites], JSON_PRETTY_PRINT)
        );
        $this->resultsFileWritten = true;
    }

    /**
     * Arrêt du processus pendant une suite (exit, erreur fatale) : écrit les
     * résultats obtenus, la suite interrompue en échec, et sort en erreur.
     */
    public function writeResultsOnShutdown(): void
    {
        if (!$this->writesResultsFile || $this->resultsFileWritten || $this->runningSuite === null) {
            return;
        }

        $fatal = error_get_last();
        $reason = ($fatal !== null && in_array($fatal['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true))
            ? sprintf('Fatal error: %s in %s:%d', $fatal['message'], $fatal['file'], $fatal['line'])
            : 'The process stopped during this suite (exit called, or a fatal error).';

        $this->aggregatedSuites[] = $this->erroredSuiteResult($this->runningSuite, $reason);
        $this->writeResultsFile();
        fwrite(STDERR, sprintf("ERROR %s could not run: %s\n", $this->runningSuite, $reason));

        // Un exit() sans code dans une suite sortirait en succès : le run a échoué.
        exit(1);
    }

    /** Scope des fichiers navigateur de ce run, posé par beginRun(). */
    private ?string $runScope = null;

    /**
     * Give this run a browser of its own.
     *
     * The run ends by closing its browser (releaseBrowser()), so it must never
     * pick up one another PrestaFlow process is driving, nor let that process
     * find and close its own. Scoping the socket file to this run does both.
     */
    public function beginRun(): void
    {
        $this->runScope = 'run-' . getmypid() . '-' . bin2hex(random_bytes(4));
        \PrestaFlow\Library\Tests\TestsSuite::scopeBrowserFilesTo($this->runScope);

        // Un run tué net (kill -9, machine en veille…) n'a pu fermer ses Chrome :
        // le suivant les retrouve par leur registre, dont le propriétaire est mort.
        try {
            \PrestaFlow\Library\Support\LaunchedBrowsers::reapStale();
        } catch (\Throwable $e) {
        }
    }

    /**
     * Ctrl-C, ou arrêt demandé par l'app ou une CI (SIGTERM, SIGHUP) : sans
     * gestionnaire, PHP meurt sans exécuter ses fonctions d'arrêt et le Chrome
     * keepAlive du run reste ouvert. exit() les déclenche (releaseBrowser(),
     * puis écriture des résultats obtenus).
     */
    public function closeBrowserOnSignals(): void
    {
        if (!function_exists('pcntl_signal') || !function_exists('pcntl_async_signals')) {
            return;
        }

        pcntl_async_signals(true);
        foreach ([SIGINT, SIGTERM, SIGHUP] as $signal) {
            pcntl_signal($signal, static function (int $signal): void {
                exit(128 + $signal);
            });
        }
    }

    /**
     * Close the browser this run launched and forget its socket file.
     */
    public function releaseBrowser(): void
    {
        // Appelée aussi à l'arrêt du processus : le scope courant peut alors être
        // celui d'un autre appelant, on revient à celui de ce run.
        if ($this->runScope !== null) {
            \PrestaFlow\Library\Tests\TestsSuite::scopeBrowserFilesTo($this->runScope);
        }

        try {
            \PrestaFlow\Library\Tests\TestsSuite::getBrowser(force: false)?->close();
        } catch (\Throwable $e) {
        }
        // Et tous les autres Chrome lancés pendant ce run (remplacés, ratés).
        try {
            \PrestaFlow\Library\Support\LaunchedBrowsers::killAll();
        } catch (\Throwable $e) {
        }
        @unlink(\PrestaFlow\Library\Tests\TestsSuite::getFilePath('.browser'));
        @unlink(\PrestaFlow\Library\Tests\TestsSuite::getFilePath('.browser-options'));
    }

    protected function handleDir($path)
    {
        if (is_dir($path)) {
            $this->emptyDir($path);
        }

        mkdir($path, 0777, true);
    }

    protected function emptyDir($path)
    {
        $dir = new \DirectoryIterator($path);

        // Iterate through the subdirectories / files of the provided directory
        foreach ($dir as $dir_info) {

            // Exclude the . (current directory) and .. (parent directory) paths
            // from the directory iteration
            if (! $dir_info->isDot()) {

                // Get the full currently iterated path
                $iterated_path = $dir_info->getPathname();

                // If the currently iterated path is a directory
                if ($dir_info->isDir()) {

                    // which is not empty (in which case scandir returns an array of not 2 (. and ..) elements)
                    if (count(scandir($iterated_path)) !== 2) {

                        // Call the function recursively
                        $this->emptyDir($iterated_path);
                    } else {

                        // if the currently iterated path is an empty directory, remove it
                        rmdir($iterated_path);
                    }
                } elseif ($dir_info->isFile()) {

                    // If the currently iterated path describes a file, we need to
                    // delete that file
                    unlink($iterated_path);
                }
            } // loop which opens if the currently iterated directory is neither . nor ..

        } // end of iteration through directories / files of provided path

        // After iterating through the subpaths of the provided path, remove the
        // concerned path
        rmdir($path);
    }

    protected function filePutContents($fullPath, $contents, $flags = 0)
    {
        $parts = explode('/', $fullPath);
        array_pop($parts);
        $dir = implode('/', $parts);

        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        file_put_contents($fullPath, $contents, $flags);
    }

    protected function isExecutable($suite)
    {
        // Check if the suite is an instance of TestsSuite
        if (
            !is_subclass_of($suite, 'PrestaFlow\Library\Tests\TestsSuite')
            || get_class($suite) === 'PrestaFlow\Library\Tests\TestsSuite'
        ) {
            return false;
        }

        // Drafts
        $matchDraft = false;
        if ($this->draftMode !== null) {
            if ($this->draftMode && $suite->isDraft()) {
                $matchDraft = true;
            } elseif (!$this->draftMode && !$suite->isDraft()) {
                $matchDraft = true;
            }
        } else {
            $matchDraft = true;
        }

        // Groups
        $matchGroups = true;
        if (!in_array('all', $this->groups)) {
            if (count($this->groups)) {
                $matchGroups = false;
                if (is_array($suite->getGroups())) {
                    foreach ($suite->getGroups() as $group) {
                        if (in_array($group, $this->groups)) {
                            $matchGroups = true;
                        }
                    }
                } else {
                    if (in_array($suite->getGroups(), $this->groups)) {
                        $matchGroups = true;
                    }
                }
            }
        }

        return $matchDraft && $matchGroups;
    }

    /**
     * Candidate paths for the runner's argument, most specific first.
     *
     * The capitalised variant is a FALLBACK, not an unconditional transform.
     * The argument defaults to 'tests' while the directory on disk is 'Tests',
     * which is why a ucfirst() was there in the first place — but applying it
     * to every argument rewrote 'src/Tests/...' into 'Src/Tests/...', so
     * targeting a path that does not start with a capital only ever worked on
     * case-insensitive filesystems. It failed on Linux, and therefore in CI.
     *
     * @return array<int, string>
     */
    public function candidatePaths(string $argument): array
    {
        $capitalised = ucfirst($argument);

        return $capitalised === $argument ? [$argument] : [$argument, $capitalised];
    }

    /**
     * Resolve the runner's argument to the list of suite files to execute.
     *
     * Accepts a directory, scanned recursively, or a single .php suite file —
     * passing one file is the natural way to target a single suite, and used to
     * fail with a message about a missing folder.
     *
     * @return array<int, string>
     *
     * @throws Error when the argument matches neither a directory nor a suite file
     */
    public function resolveSuitePaths(string $argument, array $subFolders = []): array
    {
        foreach ($this->candidatePaths($argument) as $path) {
            if (is_dir($path)) {
                return $subFolders === []
                    ? $this->getTestsSuites($path)
                    : $this->getTestsSuitesIn($path, $subFolders);
            }

            if (is_file($path)) {
                if ($subFolders !== []) {
                    throw new Error(sprintf(
                        '[%s] is a single suite file: a suites filter (%s) needs a folder',
                        $path,
                        implode(', ', $subFolders)
                    ));
                }

                if (!str_ends_with($path, '.php')) {
                    throw new Error(sprintf('[%s] is not a PHP suite file', $path));
                }

                return [$path];
            }
        }

        throw new Error(sprintf('The suites path [%s] doesn\'t seem to exist', $argument));
    }

    /**
     * Parse a suites filter (--suites or PRESTAFLOW_SUITES): comma-separated
     * sub-folders of the suites path, nested ones allowed (FrontOffice/Checkout).
     * Names are trimmed, empty ones dropped, duplicates removed.
     *
     * @return array<int, string> an empty array means "no filter"
     *
     * @throws Error on an absolute path or a `..` segment: the filter may only
     *               narrow the suites path, never leave it
     */
    public function parseSuitesFilter(?string $raw): array
    {
        $names = [];
        foreach (explode(',', (string) $raw) as $name) {
            $name = trim(str_replace('\\', '/', $name));
            if ($name === '') {
                continue;
            }

            if (str_starts_with($name, '/') || preg_match('#^[A-Za-z]:#', $name)) {
                throw new Error(sprintf('Suites filter [%s]: absolute paths are not allowed, name a sub-folder of the suites path', $name));
            }

            $segments = array_values(array_filter(explode('/', $name), fn ($segment) => $segment !== '' && $segment !== '.'));
            if (in_array('..', $segments, true)) {
                throw new Error(sprintf('Suites filter [%s]: ".." is not allowed, name a sub-folder of the suites path', $name));
            }
            if ($segments === []) {
                continue;
            }

            $names[] = implode('/', $segments);
        }

        return array_values(array_unique($names));
    }

    /**
     * A run narrowed by --suites / PRESTAFLOW_SUITES that ends up with no suite
     * is a mistake in the filter, not an empty project: fail it rather than
     * report a green run of zero tests. Unfiltered, an empty folder still passes.
     *
     * @throws Error when $suitesFilter is not empty
     */
    protected function failOnEmptyFilteredRun(array $suitesFilter, string $root): void
    {
        if ($suitesFilter !== []) {
            throw new Error(sprintf(
                'Suites filter [%s] selected no suite under [%s]',
                implode(', ', $suitesFilter),
                $root
            ));
        }
    }

    /**
     * Suites of the given sub-folders of $root (the union, without duplicates).
     *
     * @return array<int, string>
     *
     * @throws Error when a name matches no folder, so that a filter typo never
     *               turns into a green run of zero tests
     */
    public function getTestsSuitesIn(string $root, array $subFolders): array
    {
        $missing = array_values(array_filter($subFolders, fn ($name) => !is_dir($root . '/' . $name)));
        if ($missing !== []) {
            $available = array_values(array_filter(
                scandir($root) ?: [],
                fn ($entry) => $entry !== '.' && $entry !== '..' && is_dir($root . '/' . $entry)
            ));
            sort($available);

            throw new Error(sprintf(
                'Suites filter: no folder [%s] under [%s]. Available sub-folders: %s',
                implode(', ', $missing),
                $root,
                $available === [] ? '(none)' : implode(', ', $available)
            ));
        }

        $testSuites = [];
        foreach ($subFolders as $name) {
            foreach ($this->getTestsSuites($root . '/' . $name) as $suitePath) {
                $testSuites[] = $suitePath;
            }
        }

        return array_values(array_unique($testSuites));
    }

    public function getTestsSuites($folderPath)
    {
        $testSuites = [];
        $folderFiles = scandir($folderPath);
        if (is_array($folderFiles)) {
            foreach ($folderFiles as $folderFile) {
                if ($folderFile != '.' && $folderFile != '..') {
                    if (is_dir($folderPath . '/' . $folderFile)) {
                        foreach ($this->getTestsSuites($folderPath . '/' . $folderFile) as $childFolderFile) {
                            $testSuites[] = $childFolderFile;
                        }
                    } elseif (str_ends_with($folderFile, '.php')) {
                        // Only PHP files can be suites. execute() skipped the
                        // others further down anyway; filtering here keeps this
                        // method's contract honest for its callers.
                        $testSuites[] = $folderPath . '/' . $folderFile;
                    }
                }
            }
        }
        return $testSuites;
    }
}
